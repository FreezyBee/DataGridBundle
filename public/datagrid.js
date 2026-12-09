(function () {
    if (window.FreezyBeeDataGrid) {
        // the script tag is rendered with every grid; while the page is loading,
        // grids are initialized together by the listeners of the first run
        if (document.readyState === 'complete') {
            window.FreezyBeeDataGrid.initAll();
        }
        return;
    }

    const PER_PAGE_OPTIONS = [10, 25, 50, 100];
    const DEBOUNCE_MS = 300;
    // not a DOM attribute: a copy of the markup (Turbo snapshot, cloneNode) has no listeners
    const initialized = new WeakSet();

    // the browser aborts running requests when the page is being left
    let leaving = false;
    window.addEventListener('pagehide', function () {
        leaving = true;
    });
    window.addEventListener('pageshow', function () {
        leaving = false;
    });

    function el(tag, props, children) {
        const node = Object.assign(document.createElement(tag), props || {});
        (children || []).forEach(function (child) {
            node.append(child);
        });
        return node;
    }

    function init(root) {
        if (initialized.has(root)) {
            return;
        }
        initialized.add(root);

        try {
            setup(root);
        } catch (error) {
            // allow another attempt, e.g. after the markup is completed
            initialized.delete(root);
            throw error;
        }
    }

    function setup(root) {
        const config = JSON.parse(root.dataset.config);
        const t = config.translations;
        const state = {page: 0, perPage: Math.max(config.perPage, 1), sort: config.sort};

        const tbody = root.querySelector('tbody');
        const info = root.querySelector('.js-datagrid-info');
        const pagination = root.querySelector('.js-datagrid-pagination');
        const headers = Array.from(root.querySelectorAll('thead th[data-name]'));
        const filters = Array.from(root.querySelectorAll('thead input[name], thead select[name]'));
        const exportLinks = Array.from(root.querySelectorAll('.js-datagrid-export'));

        let controller = null;
        let timeout = null;

        function buildQuery(withPaging) {
            const params = new URLSearchParams();
            let index = 0;
            filters.forEach(function (filter) {
                if (filter.value !== '') {
                    params.append('f[' + index + '][name]', filter.name);
                    params.append('f[' + index + '][value]', filter.value);
                    index++;
                }
            });
            if (state.sort) {
                params.append('s[name]', state.sort.name);
                params.append('s[dir]', state.sort.dir);
            }
            if (withPaging) {
                params.append('page', state.page);
                params.append('perPage', state.perPage);
            }
            return params.toString();
        }

        function renderMessage(message) {
            tbody.replaceChildren(el('tr', {}, [
                el('td', {colSpan: headers.length, className: 'text-center', textContent: message}),
            ]));
        }

        function renderRows(rows) {
            tbody.replaceChildren.apply(tbody, rows.map(function (row) {
                return el('tr', {}, headers.map(function (header) {
                    // cells are HTML rendered (and escaped) by Twig on the server
                    return el('td', {innerHTML: row[header.dataset.name] ?? ''});
                }));
            }));
        }

        function renderInfo(data) {
            if (data.count === 0) {
                info.textContent = t.infoEmpty;
            } else {
                const start = state.page * state.perPage;
                info.textContent = t.info
                    .replace('_START_', start + 1)
                    .replace('_END_', Math.min(start + state.perPage, data.count))
                    .replace('_TOTAL_', data.count);
            }
            if (data.count !== data.totalCount) {
                info.textContent += ' ' + t.infoFiltered.replace('_MAX_', data.totalCount);
            }
        }

        function pageItem(label, page, options) {
            const link = el('a', {className: 'page-link', href: '#', textContent: label});
            const item = el('li', {className: 'page-item'}, [link]);
            if (options.active) {
                item.classList.add('active');
                link.setAttribute('aria-current', 'page');
            }
            if (options.disabled) {
                item.classList.add('disabled');
                link.tabIndex = -1;
            }
            link.addEventListener('click', function (event) {
                event.preventDefault();
                if (!options.disabled && !options.active) {
                    state.page = page;
                    load();
                }
            });
            return item;
        }

        function renderPagination(count) {
            const pages = Math.max(Math.ceil(count / state.perPage), 1);
            const items = [pageItem(t.previous, state.page - 1, {disabled: state.page === 0})];

            let previous = -1;
            for (let page = 0; page < pages; page++) {
                // first, last and two pages around the current one
                if (page !== 0 && page !== pages - 1 && Math.abs(page - state.page) > 2) {
                    continue;
                }
                if (page - previous > 1) {
                    items.push(pageItem('…', 0, {disabled: true}));
                }
                items.push(pageItem(String(page + 1), page, {active: page === state.page}));
                previous = page;
            }

            items.push(pageItem(t.next, state.page + 1, {disabled: state.page >= pages - 1}));
            pagination.replaceChildren.apply(pagination, items);
        }

        function renderSort() {
            headers.forEach(function (header) {
                if (state.sort && header.dataset.name === state.sort.name) {
                    header.setAttribute('aria-sort', state.sort.dir === 'asc' ? 'ascending' : 'descending');
                } else {
                    header.removeAttribute('aria-sort');
                }
            });
        }

        function updateExportLinks() {
            exportLinks.forEach(function (link) {
                link.href = link.dataset.url + '?' + buildQuery(false);
            });
        }

        function load() {
            // every load reads the current filters, a pending debounced reload is not needed anymore
            clearTimeout(timeout);
            if (controller) {
                controller.abort();
            }
            const current = controller = new AbortController();

            renderSort();
            updateExportLinks();
            root.classList.add('is-loading');

            fetch(config.url + '?' + buildQuery(true), {
                signal: current.signal,
                headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
            }).then(function (response) {
                if (!response.ok) {
                    throw new Error('HTTP ' + response.status);
                }
                return response.json();
            }).then(function (data) {
                // replaced by a newer request
                if (current !== controller) {
                    return;
                }

                // the last page may disappear when data change on the server
                const lastPage = Math.max(Math.ceil(data.count / state.perPage) - 1, 0);
                if (data.result.length === 0 && lastPage < state.page) {
                    state.page = lastPage;
                    load();
                    return;
                }

                if (data.result.length === 0) {
                    renderMessage(data.totalCount === 0 ? t.emptyTable : t.zeroRecords);
                } else {
                    renderRows(data.result);
                }
                renderInfo(data);
                renderPagination(data.count);
                root.classList.remove('is-loading');
                root.dispatchEvent(new CustomEvent('datagrid:load', {bubbles: true, detail: data}));
            }, function (error) {
                // only failures of the request itself get here, not errors thrown while rendering;
                // a request aborted by a newer one or by leaving the page is not a failure
                if (current !== controller || error.name === 'AbortError' || leaving) {
                    return;
                }
                renderMessage(t.error);
                info.textContent = '';
                pagination.replaceChildren();
                root.classList.remove('is-loading');
                console.error(error);
            });
        }

        function reload() {
            state.page = 0;
            load();
        }

        // length menu
        const select = el('select', {className: 'form-select form-control d-inline-block w-auto'});
        PER_PAGE_OPTIONS.concat([state.perPage, config.maxPerPage])
            .filter(function (value, index, values) {
                return value <= config.maxPerPage && values.indexOf(value) === index;
            })
            .sort(function (a, b) {
                return a - b;
            })
            .forEach(function (value) {
                select.append(el('option', {value: value, textContent: value, selected: value === state.perPage}));
            });
        select.addEventListener('change', function () {
            state.perPage = Number(select.value);
            reload();
        });
        const lengthLabel = t.lengthMenu.split('_MENU_');
        root.querySelector('.js-datagrid-length')
            .replaceChildren(el('label', {className: 'mb-0'}, [lengthLabel[0], select, lengthLabel[1] || '']));

        // sorting
        headers.forEach(function (header) {
            if (header.dataset.orderable !== 'true') {
                return;
            }
            function toggle() {
                const same = state.sort && state.sort.name === header.dataset.name;
                state.sort = {name: header.dataset.name, dir: same && state.sort.dir === 'asc' ? 'desc' : 'asc'};
                reload();
            }
            header.addEventListener('click', toggle);
            header.addEventListener('keydown', function (event) {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    toggle();
                }
            });
        });

        // filters
        filters.forEach(function (filter) {
            // the export must not wait for the debounced reload
            filter.addEventListener('input', updateExportLinks);
            filter.addEventListener('change', updateExportLinks);

            if (filter.classList.contains('js-datagrid-flatpickr') && window.flatpickr) {
                const l10ns = window.flatpickr.l10ns;
                const locale = (config.locale || document.documentElement.lang).slice(0, 2);
                window.flatpickr(filter, {
                    mode: 'range',
                    dateFormat: 'd.m.Y',
                    // the server parses "from to to", so the separator must not follow the locale
                    locale: Object.assign({}, l10ns[locale] || l10ns.default, {
                        rangeSeparator: ' to ',
                    }),
                    onChange: function (selectedDates) {
                        // wait for the whole range, reload on clear
                        if (selectedDates.length !== 1) {
                            reload();
                        }
                    },
                });
            } else if (filter.classList.contains('js-datagrid-flatpickr')) {
                // without flatpickr the date is typed by hand, so wait until it is complete
                filter.addEventListener('change', reload);
            } else if (filter.tagName === 'SELECT') {
                filter.addEventListener('change', reload);
            } else {
                filter.addEventListener('input', function () {
                    clearTimeout(timeout);
                    timeout = setTimeout(reload, DEBOUNCE_MS);
                });
            }
        });

        load();
    }

    function initAll() {
        document.querySelectorAll('.js-datagrid').forEach(init);
    }

    window.FreezyBeeDataGrid = {init: init, initAll: initAll};

    if (document.readyState === 'complete') {
        initAll();
    } else {
        // a deferred script runs before DOMContentLoaded, a script inserted later may run after it
        document.addEventListener('DOMContentLoaded', initAll);
        window.addEventListener('load', initAll);
    }
})();
