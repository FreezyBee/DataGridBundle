<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Tests\Api;

use FreezyBee\DataGridBundle\Api\DataGridApi;
use FreezyBee\DataGridBundle\Api\DataGridTools;
use FreezyBee\DataGridBundle\DataGridRenderer;
use FreezyBee\DataGridBundle\Exception\DataGridException;
use FreezyBee\DataGridBundle\Exception\InvalidDataGridRequestException;
use FreezyBee\DataGridBundle\Filter\SelectEntityFilter;
use FreezyBee\DataGridBundle\Tests\App\BeeGridType;
use FreezyBee\DataGridBundle\Tests\App\Entity\Item;
use FreezyBee\DataGridBundle\Tests\App\ItemGridType;
use FreezyBee\DataGridBundle\Tests\DatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class DataGridApiTest extends DatabaseTestCase
{
    private const string STOCK_GRID = 'stock-grid-type';
    private const array NAMES = [
        BeeGridType::NAME,
        ItemGridType::NAME,
        self::STOCK_GRID,
        'unmapped-grid',
        'unmapped-grid-with-filter',
    ];

    private DataGridApi $api;

    private DataGridTools $tools;

    protected function setUp(): void
    {
        parent::setUp();

        $api = self::getContainer()->get(DataGridApi::class);
        self::assertInstanceOf(DataGridApi::class, $api);
        $this->api = $api;

        $tools = self::getContainer()->get(DataGridTools::class);
        self::assertInstanceOf(DataGridTools::class, $tools);
        $this->tools = $tools;
    }

    public function testNames(): void
    {
        // secret-grid is not exposed
        self::assertSame(self::NAMES, $this->api->getNames());
    }

    public function testSchema(): void
    {
        $text = [
            'type' => 'text',
            'options' => null,
            'format' => 'contains, case and accent insensitive',
            'reference' => null,
        ];
        $range = [
            'type' => 'numberRange',
            'options' => null,
            'format' => '"from - to" (integers, both included), or "from" alone for no upper limit',
            'reference' => null,
        ];
        $select = [
            'type' => 'select',
            'options' => [['value' => 'new', 'label' => 'New'], ['value' => 'old', 'label' => 'Old']],
            'format' => null,
            'reference' => null,
        ];

        // the hidden column "secret" is not a part of the schema
        self::assertSame([
            'name' => 'item-grid',
            'description' => 'Items of the shop.',
            'columns' => [
                ['name' => 'name', 'label' => 'Name', 'value' => true, 'sortable' => true, 'filter' => $text],
                ['name' => 'price', 'label' => 'Price', 'value' => true, 'sortable' => true, 'filter' => $range],
                ['name' => 'status', 'label' => 'Status', 'value' => true, 'sortable' => false, 'filter' => $select],
                // rendered only: no value in the data API
                ['name' => 'badge', 'label' => 'Badge', 'value' => false, 'sortable' => false, 'filter' => null],
                ['name' => 'double', 'label' => 'Double price', 'value' => true, 'sortable' => false, 'filter' => null],
            ],
            'sort' => ['name' => 'name', 'dir' => 'asc'],
            'perPage' => 2,
            'maxPerPage' => 3,
        ], $this->tools->schema()->call(['name' => ItemGridType::NAME]));
    }

    public function testSchemaOfEntityFilterAndGridWithoutAttribute(): void
    {
        $schema = $this->api->getSchema(self::STOCK_GRID);

        self::assertNull($schema->description);

        // the default sort column is sortable for the data API, even when it is not marked so
        self::assertSame('quantity', $schema->sort?->name);
        self::assertTrue($schema->columns[1]->sortable);
        $sorted = $this->api->getData(self::STOCK_GRID, ['s' => ['name' => 'quantity', 'dir' => 'asc']]);
        self::assertSame(3, $sorted->result[0]['quantity']);

        // options of an entity filter are not listed, the schema says what the value is the id of
        self::assertSame(
            ['type' => 'reference', 'options' => null, 'format' => 'id of item-grid', 'reference' => 'item-grid'],
            (array) $schema->columns[0]->filter
        );
        // the short name of the entity class, when the grid does not say more
        self::assertSame('Item', $schema->columns[2]->filter?->reference);
    }

    public function testData(): void
    {
        self::assertSame([
            'result' => [
                // only mapped columns, with typed values
                ['name' => '50% off', 'price' => 5, 'status' => 'new', 'double' => 10],
                ['name' => '500 pieces', 'price' => 10, 'status' => 'new', 'double' => 20],
            ],
            'count' => 4,
            'totalCount' => 4,
        ], $this->tools->data()->call(['name' => ItemGridType::NAME]));
    }

    public function testDataWithArguments(): void
    {
        self::assertSame([
            'result' => [['name' => 'axb', 'double' => 40], ['name' => '500 pieces', 'double' => 20]],
            'count' => 3,
            'totalCount' => 4,
        ], $this->tools->data()->call([
            'name' => ItemGridType::NAME,
            'f' => [['name' => 'status', 'value' => 'new']],
            's' => ['name' => 'price', 'dir' => 'desc'],
            'page' => 0,
            'perPage' => 2,
            'columns' => ['name', 'double'],
        ]));

        $response = $this->api->getData(ItemGridType::NAME, ['page' => 1, 'perPage' => 3]);
        self::assertSame(
            [['name' => 'axb', 'price' => 20, 'status' => 'new', 'double' => 40]],
            $response->result
        );
    }

    public function testDataOfArraySource(): void
    {
        $response = $this->api->getData(BeeGridType::NAME, ['s' => ['name' => 'c'], 'perPage' => 1]);

        self::assertCount(1, $response->result);
        self::assertSame('name3', $response->result[0]['a']);
        self::assertSame(0, $response->result[0]['c']);
        // date time as ISO 8601
        self::assertStringStartsWith('2019-01-01T00:00:00', $response->result[0]['b']);
    }

    public function testColumnsAreReturnedInTheRequestedOrder(): void
    {
        $response = $this->api->getData(ItemGridType::NAME, ['columns' => ['price', 'name'], 'perPage' => 1]);

        self::assertSame([['price' => 5, 'name' => '50% off']], $response->result);
    }

    public function testFloatKeepsItsType(): void
    {
        $result = $this->tools->data()->call(['name' => 'unmapped-grid-with-filter', 'columns' => ['ten']]);

        self::assertSame([['ten' => 10.0]], $result['result']);
    }

    public function testDataWithEntityFilter(): void
    {
        $response = $this->api->getData(self::STOCK_GRID, ['f' => [['name' => 'item', 'value' => '4']]]);

        self::assertSame([['item' => 'a_b', 'quantity' => 7]], $response->result);
        self::assertSame(1, $response->count);
    }

    /**
     * @param mixed[] $arguments
     */
    #[DataProvider('getInvalidArguments')]
    public function testInvalidArguments(array $arguments, string $expectedMessage): void
    {
        $this->expectException(InvalidDataGridRequestException::class);
        $this->expectExceptionMessage($expectedMessage);

        $this->tools->data()->call($arguments);
    }

    /**
     * @return iterable<string, array{mixed[], string}>
     */
    public static function getInvalidArguments(): iterable
    {
        $name = ['name' => ItemGridType::NAME];

        yield 'missing grid' => [[], 'Parameter "name" (the grid) is required'];
        yield 'unknown grid' => [
            ['name' => 'x'],
            "Grid 'x' does not exist. Grids: bee-grid, item-grid, stock-grid-type, unmapped-grid, ",
        ];
        yield 'not exposed grid' => [['name' => 'secret-grid'], "Grid 'secret-grid' does not exist."];
        yield 'mapped, but hidden column' => [
            $name + ['columns' => ['secret']],
            "Grid 'item-grid' has no value of column 'secret'. Columns with a value: name, price, status, double.",
        ];
        yield 'repeated column' => [
            $name + ['columns' => ['name', 'price', 'name']],
            'Parameter "columns" must not repeat a column',
        ];
        yield 'unknown filter' => [
            $name + ['f' => [['name' => 'x', 'value' => '1']]],
            "Grid 'item-grid' has no filter 'x'. Filters: name, price, status.",
        ];
        yield 'filter of a hidden column' => [
            $name + ['f' => [['name' => 'secret', 'value' => '1']]],
            "Grid 'item-grid' has no filter 'secret'.",
        ];
        yield 'not an option' => [
            $name + ['f' => [['name' => 'status', 'value' => 'sold']]],
            "'sold' is not an option of filter 'status' of grid 'item-grid'. Options: new, old.",
        ];
        yield 'not sortable column' => [
            $name + ['s' => ['name' => 'status']],
            "Grid 'item-grid' cannot be sorted by 'status'. Sortable columns: name, price.",
        ];
        yield 'too many rows' => [$name + ['perPage' => 4], "Grid 'item-grid' returns at most 3 rows per page"];
        yield 'unknown column' => [
            $name + ['columns' => ['name', 'x']],
            "Grid 'item-grid' has no value of column 'x'. Columns with a value: name, price, status, double.",
        ];
        yield 'not mapped column' => [$name + ['columns' => ['badge']], "has no value of column 'badge'"];
        yield 'unknown parameter' => [
            $name + ['filter' => [], 'sort' => 'name'],
            "Unknown parameter 'filter', 'sort'. Parameters: name, f, s, page, perPage, columns.",
        ];
        yield 'malformed number range' => [
            $name + ['f' => [['name' => 'price', 'value' => '10..20']]],
            "'10..20' is not a valid value of filter 'price' of grid 'item-grid'. Format: \"from - to\"",
        ];
        yield 'empty filter value' => [
            $name + ['f' => [['name' => 'status', 'value' => '']]],
            "The value of filter 'status' of grid 'item-grid' is empty, leave the filter out not to use it.",
        ];
        yield 'filter without a value' => [$name + ['f' => [['name' => 'name']]], "The value of filter 'name'"];
        yield 'not existing date' => [
            ['name' => BeeGridType::NAME, 'f' => [['name' => 'b', 'value' => '31.02.2019']]],
            "'31.02.2019' is not a valid value of filter 'b'",
        ];
        yield 'date with spaces' => [
            ['name' => BeeGridType::NAME, 'f' => [['name' => 'b', 'value' => '1. 2. 2019']]],
            "'1. 2. 2019' is not a valid value of filter 'b'",
        ];
        yield 'no columns' => [$name + ['columns' => []], 'Parameter "columns" must not be empty'];
        yield 'grid without mapped columns' => [
            ['name' => 'unmapped-grid'],
            "Grid 'unmapped-grid' has no column with a value for the data API",
        ];
        yield 'not existing entity' => [
            ['name' => self::STOCK_GRID, 'f' => [['name' => 'item', 'value' => '99']]],
            "'99' is not an existing id of 'item-grid' (filter 'item' of grid 'stock-grid-type').",
        ];
        yield 'entity id of a wrong type' => [
            ['name' => self::STOCK_GRID, 'f' => [['name' => 'item', 'value' => 'abc']]],
            "'abc' is not an existing id of 'item-grid'",
        ];
        yield 'no rows per page' => [$name + ['perPage' => 0], 'Parameter "perPage" must be at least 1'];
        yield 'malformed date range' => [
            ['name' => BeeGridType::NAME, 'f' => [['name' => 'b', 'value' => '2019-01-01']]],
            "'2019-01-01' is not a valid value of filter 'b' of grid 'bee-grid'. Format: \"d.m.Y to d.m.Y\"",
        ];
        yield 'columns as string' => [$name + ['columns' => 'name'], 'Parameter "columns" must be a list'];
        yield 'malformed filter' => [$name + ['f' => [['value' => '1']]], 'Parameter "f" must be a list'];
        yield 'invalid sort direction' => [$name + ['s' => ['name' => 'name', 'dir' => 'up']], 'Parameter "s" must be'];
    }

    public function testTypedFilterValues(): void
    {
        // JSON callers send numbers and booleans, not only strings
        $response = $this->api->getData(ItemGridType::NAME, ['f' => [['name' => 'price', 'value' => 15]]]);
        self::assertSame(2, $response->count);

        $response = $this->api->getData(BeeGridType::NAME, [
            'f' => [['name' => 'b', 'value' => '1.2.2019 to 31.3.2019']],
            'columns' => ['a'],
        ]);
        self::assertSame([['a' => 'name9'], ['a' => 'name2']], $response->result);
    }

    public function testDateRangeSeparators(): void
    {
        foreach (['1.2.2019 to 31.3.2019', '01.02.2019 do 31.03.2019', '1.2.2019'] as $value) {
            $response = $this->api->getData(BeeGridType::NAME, ['f' => [['name' => 'b', 'value' => $value]]]);
            self::assertGreaterThan(0, $response->count, $value);
        }
    }

    public function testCustomFilterCallbackGetsAnyValue(): void
    {
        // the select of the column is only the input in the grid, the callback decides what a value means
        $response = $this->api->getData('unmapped-grid-with-filter', [
            'f' => [['name' => 'a', 'value' => 'anything']],
            'columns' => ['a'],
        ]);

        self::assertSame([['a' => 'x']], $response->result);
    }

    public function testFilterWithManyOptions(): void
    {
        // options of a select are given by the grid, so the schema lists all of them
        $filter = $this->api->getSchema('unmapped-grid-with-filter')->columns[2]->filter;
        self::assertCount(150, $filter->options ?? []);

        $filters = ['f' => [['name' => 'many', 'value' => '150']], 'columns' => ['a']];
        self::assertSame(1, $this->api->getData('unmapped-grid-with-filter', $filters)->count);

        $this->expectException(InvalidDataGridRequestException::class);
        $this->expectExceptionMessage("'999' is not an option of filter 'many'");
        $this->api->getData('unmapped-grid-with-filter', ['f' => [['name' => 'many', 'value' => '999']]]);
    }

    public function testRenderedEntityFilterListsAllOptions(): void
    {
        $renderer = self::getContainer()->get('test.' . DataGridRenderer::class);
        self::assertInstanceOf(DataGridRenderer::class, $renderer);

        $html = $renderer->renderFilter(new SelectEntityFilter(Item::class, 'name', null), 'item');

        self::assertSame(5, substr_count($html, '<option'));
        self::assertStringContainsString('<option value="4">a_b</option>', $html);
    }

    public function testMappedValueMustBeJson(): void
    {
        $this->expectException(DataGridException::class);
        $this->expectExceptionMessage('Callback given to map() of column "nan" of grid "unmapped-grid-with-filter"');

        $this->api->getData('unmapped-grid-with-filter', ['columns' => ['nan']]);
    }

    public function testSchemaToolRefusesUnknownParameter(): void
    {
        $this->expectException(InvalidDataGridRequestException::class);
        $this->expectExceptionMessage("Unknown parameter 'grid'. Parameters: name.");

        $this->tools->schema()->call(['grid' => ItemGridType::NAME]);
    }

    public function testTools(): void
    {
        self::assertSame(['grid_schema', 'grid_data'], array_column($this->tools->all(), 'name'));

        foreach ($this->tools->all() as $tool) {
            self::assertNotSame('', $tool->description);
            self::assertSame('object', $tool->inputSchema['type']);
            self::assertSame(['name'], $tool->inputSchema['required']);
            self::assertSame(self::NAMES, $tool->inputSchema['properties']['name']['enum']);
            self::assertJson((string) json_encode($tool->inputSchema));
        }

        $properties = $this->tools->data()->inputSchema['properties'];
        // typed values are accepted (see DataGridRequest), so the schema must not refuse them
        self::assertSame(
            ['string', 'number', 'boolean'],
            $properties['f']['items']['properties']['value']['type']
        );
        self::assertTrue($properties['columns']['uniqueItems']);

        self::assertSame(
            ['name', 'f', 's', 'page', 'perPage', 'columns'],
            array_keys($this->tools->data()->inputSchema['properties'])
        );
    }
}
