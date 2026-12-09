FreezyBee/DataGridBundle
========================

[![Build Status](https://travis-ci.com/FreezyBee/DataGridBundle.svg?branch=master)](https://travis-ci.com/github/FreezyBee/DataGridBundle)
[![Coverage Status](https://coveralls.io/repos/github/FreezyBee/DataGridBundle/badge.svg?branch=master)](https://coveralls.io/github/FreezyBee/DataGridBundle)


Requirements
------------

FreezyBee/DataGridBundle requires PHP 8.5 or higher and Symfony 8.0 or higher

The grid needs no JavaScript library – the bundle ships a small dependency-free script, which the
grid template includes by itself. The markup uses [Bootstrap](https://getbootstrap.com) classes.

- [flatpickr](https://flatpickr.js.org) (optional, used only by the date range filter)
- PostgreSQL: the [unaccent](https://www.postgresql.org/docs/current/unaccent.html) extension
  (`CREATE EXTENSION IF NOT EXISTS unaccent`). The text filter ignores case and accents, on MySQL and
  MariaDB accents are handled by the default collations.


Installation
------------

```sh
composer require freezy-bee/datagrid-bundle
```

Register the bundle (if you don't use Symfony Flex) in `config/bundles.php`:

```php
return [
    // ...
    FreezyBee\DataGridBundle\FreezyBeeDataGridBundle::class => ['all' => true],
];
```

Install the bundle's assets (script and styles of the grid) into your public directory. Symfony
Flex applications do it automatically on `composer install` / `composer update` through the
`assets:install` auto-script, otherwise run:

```sh
php bin/console assets:install
```

Import the bundle's routes in `config/routes.yaml`:

```yaml
freezy_bee_data_grid:
    resource: '@FreezyBeeDataGridBundle/config/routes.php'
```


Usage
-----

Create a grid type by implementing `DataGridTypeInterface`:

```php
use FreezyBee\DataGridBundle\Attribute\AsDataGridType;
use FreezyBee\DataGridBundle\DataGridBuilder;
use FreezyBee\DataGridBundle\DataGridTypeInterface;
use FreezyBee\DataGridBundle\DataSource\DoctrineDataSource;

#[AsDataGridType('user-grid')]
class UserGridType implements DataGridTypeInterface
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function buildGrid(DataGridBuilder $builder): void
    {
        $qb = $this->entityManager->createQueryBuilder()
            ->select('u')
            ->from(User::class, 'u');

        $builder->setDataSource(new DoctrineDataSource($qb, 'u'));

        $builder->addText('name', 'Name')
            ->setFilterable()
            ->setSortable();

        $builder->addDateTime('createdAt', 'Created')
            ->setSortable();
    }
}
```

The `#[AsDataGridType]` attribute gives the grid a stable, URL-safe name used for the data and
export routes. It is optional – without it, the name is derived from the class name
(e.g. `UserGridType` becomes `user-grid-type`). The name must only contain letters, digits, `-` and
`_`, and must be unique across all registered grid types.

The grid type class is a regular autowired service, so you can inject any dependency (entity
manager, security, …) through the constructor.

Render the grid in a controller and template:

```php
public function list(DataGridFactory $dataGridFactory): Response
{
    return $this->render('user/list.html.twig', [
        'grid' => $dataGridFactory->create(UserGridType::class),
    ]);
}
```

```twig
{{ datagrid(grid) }}
```


HTTP API
--------

The rendered grid loads its data from the bundle's endpoints. You can call them directly as well.

```
# data
GET /datagrid/{name}?f[0][name]=name&f[0][value]=john&s[name]=createdAt&s[dir]=desc&page=0&perPage=10
{
    "result": [
        {"name": "John", "createdAt": "13.10.2026 14:30", "_actions": "<a href='/user/1'>Detail</a>"}
    ],
    "count": 1,      // filtered count
    "totalCount": 300
}

# export (the same f and s parameters, without paging)
GET /datagrid/{name}.{format}?f[0][name]=name&f[0][value]=john&s[name]=createdAt&s[dir]=desc
```

| Parameter                      | Description                                                                      |
|--------------------------------|----------------------------------------------------------------------------------|
| `f[i][name]`, `f[i][value]`    | Filter by column name. Unknown and not filterable columns are ignored. Ranges are strings: `1 - 10`, `01.02.2026 to 28.02.2026`. |
| `s[name]`, `s[dir]`            | Sort by a sortable column, `dir` is `asc` (default) or `desc`. Without `s` (or with an unknown column) the default sort of the grid applies. |
| `page`, `perPage`              | Zero-based page and page size. Defaults to the first page and the default page size of the grid. `perPage` is capped by `setMaxPerPage()` (100 by default). |

Rows in `result` are keyed by column name and contain cells rendered by Twig (HTML), the action
column is under the `_actions` key. A malformed query returns `400`.

After each load the grid element dispatches a bubbling `datagrid:load` event with the response in
`event.detail`.

The grid template includes `bundles/freezybeedatagrid/datagrid.js` and `datagrid.css` (through the
`asset()` function), the script starts all grids on page load. For a grid inserted into the page
later (e.g. by `innerHTML`, which does not run scripts) add the script to your layout and call
`FreezyBeeDataGrid.initAll()`.

Applications with a strict asset manifest (`framework.assets.json_manifest_path` together with
`strict_mode: true`) must add the bundle's files to the manifest, otherwise `asset()` throws.

The flatpickr locale follows the request locale, load the matching flatpickr `l10n` file to
translate the date picker.


Upgrade from DataTables based versions
--------------------------------------

- Remove jQuery and DataTables assets from your layout (unless you use them elsewhere).
- The grid script is no longer inline, run `assets:install` (see Installation). The bundle now
  requires `symfony/asset`.
- Routes changed: `datagrid_ajax` (`/datagrid/ajax/{name}`) is now `datagrid_data`
  (`/datagrid/{name}`) and `datagrid_export` moved from `/datagrid/export/{name}.{format}` to
  `/datagrid/{name}.{format}`. Both use the query format described above.
- `DataGrid::ajax()` was replaced by `DataGrid::getResult(DataGridRequest)`, `DataGrid::export()`
  takes a `DataGridRequest` instead of the HTTP request.
- The `datagrid_filter()` Twig function and the filter templates no longer get the column `index`,
  filter inputs are identified by their `name` attribute.
- DataTables specific translation keys were removed (`grid.search`, `grid.processing`,
  `grid.loadingRecords`, `grid.paginate.first`, `grid.paginate.last`, `grid.aria.*`),
  `grid.error` was added.
- When the grid has no default sort, the first sortable column is used. A grid without any
  sortable column is not sorted at all.
- Page size is limited to 100 rows, raise it with `$builder->setMaxPerPage()`.
- `DoctrineDataSource` adds the primary key (`setPrimaryKey()`, `id` by default) as the last
  `ORDER BY`, so paging is stable.
- `%` and `_` in a text filter are plain characters, no longer wildcards.
- The text filter ignores case and accents. On PostgreSQL it needs the `unaccent` extension
  (see Requirements). The DQL function `DATAGRID_TEXT` was replaced by `DATAGRID_TEXT_SEARCH`.
- Only rendered columns can be filtered and sorted (columns with `setAllowRender(false)` cannot).
- Column names must be unique within a grid and `_actions` is reserved, because rows are keyed
  by column name.


Translations
------------

All grid chrome (pagination, filter placeholders, the boolean column labels, …) is
translated through the `datagrid` domain (`translations/datagrid.*.yaml`). Czech (`cs`) and
English (`en`) are bundled.

To add another locale or override a message, drop a file for the same `datagrid` domain into your
own `translations/` directory, e.g. `translations/datagrid.de.yaml`:

```yaml
grid.error: 'Daten konnten nicht geladen werden'
grid.zeroRecords: 'Keine passenden Einträge gefunden'
```

You only need to provide the keys you want to override – Symfony merges your file with the
bundle's for the rest. See `translations/datagrid.en.yaml` in this repository for the full list of
keys.
