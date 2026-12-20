<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle;

use DateMalformedStringException;
use FreezyBee\DataGridBundle\Column\Column;
use FreezyBee\DataGridBundle\DataSource\DataSourceInterface;
use FreezyBee\DataGridBundle\Exception\DataGridException;
use FreezyBee\DataGridBundle\Exception\InvalidDataGridRequestException;
use FreezyBee\DataGridBundle\Filter\DateRangeFilter;
use FreezyBee\DataGridBundle\Filter\FilterOptionsProvider;
use FreezyBee\DataGridBundle\Filter\NumberRangeFilter;
use FreezyBee\DataGridBundle\Filter\SelectBooleanFilter;
use FreezyBee\DataGridBundle\Filter\SelectEntityFilter;
use FreezyBee\DataGridBundle\Filter\SelectFilter;
use FreezyBee\DataGridBundle\Http\DataGridRequest;
use FreezyBee\DataGridBundle\Http\DataGridResponse;
use FreezyBee\DataGridBundle\Http\DataGridSort;
use FreezyBee\DataGridBundle\Http\DataGridSortDir;
use FreezyBee\DataGridBundle\Http\FilterRequest;
use FreezyBee\DataGridBundle\Schema\ColumnSchema;
use FreezyBee\DataGridBundle\Schema\DataGridSchema;
use FreezyBee\DataGridBundle\Schema\FilterSchema;
use FreezyBee\DataGridBundle\Utils\ContentNormalizer;

/**
 * @author Jakub Janata <jakubjanata@gmail.com>
 */
final readonly class DataGrid
{
    public function __construct(
        private string $name,
        private DataSourceInterface $dataSource,
        private DataGridConfig $config,
        private FilterOptionsProvider $filterOptionsProvider,
        private ?string $description = null,
    ) {
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getConfig(): DataGridConfig
    {
        return $this->config;
    }

    public function getDefaultSort(): ?DataGridSort
    {
        $sort = $this->resolveSort(null);

        return $sort === null ? null : new DataGridSort($sort[0]->getName(), $sort[1]);
    }

    /**
     * Items selected by the request: filtered, sorted and (unless turned off) limited to one page
     *
     * @throws InvalidDataGridRequestException
     */
    public function getItems(DataGridRequest $request, bool $paginate = true): DataGridItems
    {
        // must be the first call: data sources may load their data in it
        $totalCount = $this->dataSource->getTotalCount();

        $this->applySortAndFilters($request);

        if (!$paginate) {
            // everything is returned, no need to count it by another query
            $items = $this->dataSource->getData();

            return new DataGridItems($items, count($items), $totalCount);
        }

        $filteredCount = $this->dataSource->getFilteredCount();
        $this->applyPaging($request);

        return new DataGridItems($this->dataSource->getData(), $filteredCount, $totalCount);
    }

    /**
     * Rows as plain JSON values instead of rendered HTML cells, for the data API. A row contains only the
     * mapped columns (see Column::map()).
     *
     * @param string[]|null $columns names of the returned columns, all mapped columns by default
     * @throws InvalidDataGridRequestException
     */
    public function getData(DataGridRequest $request, ?array $columns = null): DataGridResponse
    {
        $mapped = array_filter($this->getColumnsByName(), static fn (Column $column) => $column->isMapped());
        if ($mapped === []) {
            throw new InvalidDataGridRequestException(sprintf(
                "Grid '%s' has no column with a value for the data API (no column is mapped by map()).",
                $this->name,
            ));
        }
        if ($columns === []) {
            throw new InvalidDataGridRequestException('Parameter "columns" must not be empty, leave it out for all');
        }

        $unknown = array_diff($columns ?? [], array_keys($mapped));
        if ($unknown !== []) {
            throw new InvalidDataGridRequestException(sprintf(
                "Grid '%s' has no value of column '%s'. Columns with a value: %s.",
                $this->name,
                implode("', '", $unknown),
                implode(', ', array_keys($mapped)),
            ));
        }
        if ($columns !== null && count(array_unique($columns)) !== count($columns)) {
            throw new InvalidDataGridRequestException('Parameter "columns" must not repeat a column');
        }
        // in the requested order
        $selected = $mapped;
        if ($columns !== null) {
            $selected = [];
            foreach ($columns as $name) {
                $selected[$name] = $mapped[$name];
            }
        }

        $items = $this->getItems($request);

        $result = [];
        foreach ($items->items as $item) {
            $row = [];
            foreach ($selected as $name => $column) {
                $value = $column->getContent($item);
                if (!ContentNormalizer::supports($value)) {
                    throw new DataGridException(sprintf(
                        'Callback given to map() of column "%s" of grid "%s" must return a JSON value, %s given.',
                        $name,
                        $this->name,
                        get_debug_type($value),
                    ));
                }
                $row[$name] = ContentNormalizer::normalize($value);
            }
            $result[] = $row;
        }

        return new DataGridResponse($result, $items->count, $items->totalCount);
    }

    public function getSchema(): DataGridSchema
    {
        $columns = [];
        foreach ($this->getColumnsByName() as $name => $column) {
            $columns[] = new ColumnSchema(
                $name,
                $column->getLabel(),
                $column->isMapped(),
                $this->isSortable($column),
                $this->getFilterSchema($column),
            );
        }

        return new DataGridSchema(
            $this->name,
            $this->description,
            $columns,
            $this->getDefaultSort(),
            $this->config->getDefaultPerPage(),
            $this->config->getMaxPerPage(),
        );
    }

    /**
     * The HTTP endpoints ignore what they do not know (unknown filter, not sortable column), which would look
     * like a valid answer to a caller, who made a typo. This check reports it with the valid values instead.
     *
     * @throws InvalidDataGridRequestException
     */
    public function validate(DataGridRequest $request): void
    {
        $columns = $this->getColumnsByName();

        $filterable = array_keys(array_filter($columns, static fn (Column $column) => $column->isFilterable()));
        foreach ($request->f as $filter) {
            if (!in_array($filter->name, $filterable, true)) {
                throw new InvalidDataGridRequestException(sprintf(
                    "Grid '%s' has no filter '%s'. Filters: %s.",
                    $this->name,
                    $filter->name,
                    $filterable === [] ? 'none' : implode(', ', $filterable),
                ));
            }

            $this->validateFilterValue($columns[$filter->name], $filter);
        }

        $sortable = array_keys(array_filter($columns, $this->isSortable(...)));
        if ($request->s !== null && !in_array($request->s->name, $sortable, true)) {
            throw new InvalidDataGridRequestException(sprintf(
                "Grid '%s' cannot be sorted by '%s'. Sortable columns: %s.",
                $this->name,
                $request->s->name,
                $sortable === [] ? 'none' : implode(', ', $sortable),
            ));
        }

        if ($request->perPage !== null && $request->perPage < 1) {
            throw new InvalidDataGridRequestException('Parameter "perPage" must be at least 1');
        }

        if ($request->perPage !== null && $request->perPage > $this->config->getMaxPerPage()) {
            throw new InvalidDataGridRequestException(sprintf(
                "Grid '%s' returns at most %d rows per page, use the page parameter to read the next rows.",
                $this->name,
                $this->config->getMaxPerPage(),
            ));
        }
    }

    private function applyPaging(DataGridRequest $request): void
    {
        $perPage = $request->perPage ?? $this->config->getDefaultPerPage();
        $perPage = min(max($perPage, 1), $this->config->getMaxPerPage());
        $page = $request->page ?? 0;
        if ($page > intdiv(PHP_INT_MAX, $perPage)) {
            throw new InvalidDataGridRequestException('Parameter "page" is out of range');
        }
        $this->dataSource->applyLimitAndOffset($perPage, $page * $perPage);
    }

    /**
     * The configured default sort column can be sorted by, even when it is not marked as sortable
     */
    private function isSortable(Column $column): bool
    {
        return $column->isSortable() || $column->getName() === $this->config->getDefaultSortColumnName();
    }

    private function validateFilterValue(Column $column, FilterRequest $filter): void
    {
        if ($filter->value === '') {
            throw new InvalidDataGridRequestException(sprintf(
                "The value of filter '%s' of grid '%s' is empty, leave the filter out not to use it.",
                $filter->name,
                $this->name,
            ));
        }

        // a custom callback gets the value as it is, the filter of the column is just its input in the grid
        $columnFilter = $column->getFilter();
        if ($column->getCustomFilterCallback() !== null || $columnFilter === null) {
            return;
        }

        if (!$this->filterOptionsProvider->hasOption($columnFilter, $filter->value)) {
            if ($columnFilter instanceof SelectEntityFilter) {
                throw new InvalidDataGridRequestException(sprintf(
                    "'%s' is not an existing id of '%s' (filter '%s' of grid '%s').",
                    $filter->value,
                    $columnFilter->getReference(),
                    $filter->name,
                    $this->name,
                ));
            }

            throw new InvalidDataGridRequestException(sprintf(
                "'%s' is not an option of filter '%s' of grid '%s'. Options: %s.",
                $filter->value,
                $filter->name,
                $this->name,
                implode(', ', array_column($this->filterOptionsProvider->getOptions($columnFilter) ?? [], 'value')),
            ));
        }

        $schema = $this->getFilterSchema($column);

        $valid = match ($schema?->type) {
            FilterSchema::TYPE_NUMBER_RANGE => preg_match('/^\d+(\s*-\s*\d+)?$/', trim($filter->value)) === 1,
            FilterSchema::TYPE_DATE_RANGE => self::isDateRange($filter->value),
            default => true,
        };

        if (!$valid) {
            throw new InvalidDataGridRequestException(sprintf(
                "'%s' is not a valid value of filter '%s' of grid '%s'. Format: %s.",
                $filter->value,
                $filter->name,
                $this->name,
                $schema->format ?? '',
            ));
        }
    }

    /**
     * One day or two days separated by " to " (or " do "), each an existing date written as d.m.Y
     */
    private static function isDateRange(string $value): bool
    {
        $days = preg_split('/ (?:to|do) /', trim($value));
        if ($days === false || count($days) > 2) {
            return false;
        }

        return array_all($days, static function (string $day): bool {
            return preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', $day, $m) === 1
                && checkdate((int) $m[2], (int) $m[1], (int) $m[3]);
        });
    }

    private function getFilterSchema(Column $column): ?FilterSchema
    {
        if (!$column->isFilterable()) {
            return null;
        }

        $filter = $column->getFilter();

        if ($column->getCustomFilterCallback() !== null && $filter === null) {
            return new FilterSchema(FilterSchema::TYPE_CUSTOM);
        }

        // options of an entity filter are not loaded: it would read the whole table
        if ($filter instanceof SelectEntityFilter) {
            $reference = $filter->getReference();

            return new FilterSchema(FilterSchema::TYPE_REFERENCE, format: "id of $reference", reference: $reference);
        }

        $options = $this->filterOptionsProvider->getOptions($filter) ?? [];

        return match (true) {
            $filter instanceof SelectBooleanFilter => new FilterSchema(FilterSchema::TYPE_BOOLEAN, $options),
            $filter instanceof SelectFilter => new FilterSchema(FilterSchema::TYPE_SELECT, $options),
            $filter instanceof DateRangeFilter => new FilterSchema(
                FilterSchema::TYPE_DATE_RANGE,
                format: '"d.m.Y to d.m.Y" (both days included), or one day "d.m.Y"',
            ),
            $filter instanceof NumberRangeFilter => new FilterSchema(
                FilterSchema::TYPE_NUMBER_RANGE,
                format: '"from - to" (integers, both included), or "from" alone for no upper limit',
            ),
            default => new FilterSchema(FilterSchema::TYPE_TEXT, format: 'contains, case and accent insensitive'),
        };
    }

    private function applySortAndFilters(DataGridRequest $request): void
    {
        $sort = $this->resolveSort($request->s);
        if ($sort !== null) {
            $this->dataSource->applySort($sort[0], $sort[1]->value);
        }

        $columns = $this->getColumnsByName();
        foreach ($request->f as $filter) {
            $column = $columns[$filter->name] ?? null;
            if ($filter->value === '' || $column === null || !$column->isFilterable()) {
                continue;
            }

            try {
                $this->dataSource->applyFilter($column, $filter->value);
            } catch (DateMalformedStringException $e) {
                throw new InvalidDataGridRequestException("Filter \"$filter->name\" has an invalid date", $e);
            }
        }
    }

    /**
     * Requested sort is used only for a sortable column, otherwise the grid default applies:
     * configured default sort -> first sortable column -> no sort.
     *
     * @return array{Column, DataGridSortDir}|null
     */
    private function resolveSort(?DataGridSort $requested): ?array
    {
        $columns = $this->getColumnsByName();

        if ($requested !== null) {
            $column = $columns[$requested->name] ?? null;
            if ($column !== null && $this->isSortable($column)) {
                return [$column, $requested->dir];
            }
        }

        $dir = DataGridSortDir::tryFrom(strtolower($this->config->getDefaultSortColumnDirection() ?? ''))
            ?? DataGridSortDir::DESC;

        $column = $columns[$this->config->getDefaultSortColumnName() ?? ''] ?? null;
        if ($column !== null) {
            return [$column, $dir];
        }

        foreach ($columns as $column) {
            if ($column->isSortable()) {
                return [$column, $dir];
            }
        }

        return null;
    }

    /**
     * Only rendered columns can be sorted and filtered, hidden columns must not be reachable from the query.
     *
     * @return array<string, Column>
     */
    private function getColumnsByName(): array
    {
        $columns = [];
        foreach ($this->config->getRenderedColumns() as $column) {
            $columns[$column->getName()] = $column;
        }

        return $columns;
    }
}
