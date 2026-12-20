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


Data API (MCP)
--------------

Every grid can also be read as data, e.g. by the tools of an MCP server. The bundle does not contain
an MCP server and depends on no MCP library, it provides the two things such a server needs:

- `FreezyBee\DataGridBundle\Api\DataGridApi` – names of the grids, the schema of a grid and its
  rows as plain values,
- `FreezyBee\DataGridBundle\Api\DataGridTools` – two ready-made read-only tools over it, each with
  a `name`, `description`, `inputSchema` (JSON Schema as an array) and `call(array $arguments): array`:
  - `grid_schema` – columns of a grid, the filter of each column (type, how to write the value, the
    options of select filters), the default sort and the page size limits,
  - `grid_data` – one page of rows (`result`, `count`, `totalCount`), arguments `name`, `f`, `s`,
    `page`, `perPage` (the same as the HTTP API) and `columns` to return only some columns, in the given order.

Wrap the tools by the tool class of your server:

```php
final readonly class GridDataTool implements McpTool
{
    public function __construct(private DataGridTools $tools)
    {
    }

    public function getName(): string
    {
        return $this->tools->data()->name;
    }

    public function getDescription(): string
    {
        return $this->tools->data()->description;
    }

    public function getInputSchema(): array
    {
        return $this->tools->data()->inputSchema;
    }

    public function call(array $arguments): array
    {
        try {
            return $this->tools->data()->call($arguments);
        } catch (InvalidDataGridRequestException $e) {
            // the message is written for the model: it says what is wrong and lists the valid values
            throw new McpToolException($e->getMessage(), previous: $e);
        }
    }
}
```

The result of a tool is a plain array. When your server encodes it to JSON, use
`JSON_PRESERVE_ZERO_FRACTION`, otherwise the float `10.0` is sent as the integer `10`.

Unlike the HTTP API, the data API is strict: an unknown parameter or filter, a value which is not
an option of a select filter, a malformed range, a column which is not sortable or a `perPage` out
of limits is an `InvalidDataGridRequestException`, not a silently ignored parameter.

**Values.** The data API returns only the columns you map. A rendered cell is HTML for people and
may hide or shorten a value, so nothing is read from it or guessed from the item:

```php
$builder->addText('name', 'Name')
    ->map(static fn (User $user) => $user->getName());

$builder->addText('price', 'Price')
    ->setCustomTemplate('grid/price.html.twig')
    ->map(static fn (Order $order) => $order->getPrice()->getAmount());
```

The callback returns a JSON value: numbers and booleans keep their type, dates become ISO 8601,
backed enums their value. A column without `map()` is still listed in the schema (with
`value: false`) and can be filtered and sorted by, it is just not a part of the rows.
Reading a grid with no mapped column is an error, which says so. A column with
`setAllowRender(false)` is hidden from the data API as well, even when it is mapped: it is not in
the schema, in the rows, and it cannot be filtered or sorted by.

The schema lists the options of select filters. Options of an entity filter are not listed, there
may be too many of them: its type is `reference` and the filter takes an id, which is checked to
exist. The schema says what the id refers to – the short name of the entity class by default, or
what you set, typically the name of the grid which lists those entities:

```php
$builder->addText('customer', 'Customer')
    ->setSelectEntityFilter(Customer::class, 'name', reference: 'customer-grid');
```

**Which grids.** All registered grids are exposed. Describe a grid for the callers, or hide it:

```php
#[AsDataGridType('user-grid', description: 'Users of the application with their roles.')]
#[AsDataGridType('audit-grid', expose: false)]
```

**Access control.** The data API does not check who is asking. A grid which narrows its data by
the signed-in user inside `buildGrid()` keeps doing so, but access to a grid as a whole is up to
your server (expose the tools only to the roles which may see every exposed grid, or hide the grid).


Upgrade from DataTables based versions
--------------------------------------

- Remove jQuery and DataTables assets from your layout (unless you use them elsewhere).
- The grid script is no longer inline, run `assets:install` (see Installation). The bundle now
  requires `symfony/asset`.
- Routes changed: `datagrid_ajax` (`/datagrid/ajax/{name}`) is now `datagrid_data`
  (`/datagrid/{name}`) and `datagrid_export` moved from `/datagrid/export/{name}.{format}` to
  `/datagrid/{name}.{format}`. Both use the query format described above.
- `DataGrid` no longer renders anything and does not depend on Twig: `DataGrid::ajax()`,
  `DataGrid::export()` and `DataGrid::render()` moved to the `DataGridRenderer` service
  (`getResult($grid, $request)`, `export($grid, $request, $format)`, `render($grid)`).
  `{{ datagrid(grid) }}` works as before.
- `DataGrid` and `DataGridExtension` have different constructor arguments (they are created by
  the bundle, it matters only when you create them yourself).
- `DataGridConfig` is `final readonly`, `getCustomExportCallback()` returns a `Closure`.
- The `options` variable of `filter/select.html.twig` is a list of `{value, label}` (it was a
  `label => value` map), so two options may have the same label.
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
- The export endpoint returns `404` for a format which the grid does not list in
  `setAllowExport()`. It used to export any format an exporter supports.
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
