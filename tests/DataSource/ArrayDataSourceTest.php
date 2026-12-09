<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Tests\DataSource;

use FreezyBee\DataGridBundle\Column\Column;
use FreezyBee\DataGridBundle\Column\TextColumn;
use FreezyBee\DataGridBundle\DataSource\ArrayDataSource;
use PHPUnit\Framework\TestCase;
use Symfony\Component\PropertyAccess\PropertyAccessor;

class ArrayDataSourceTest extends TestCase
{
    public function testSelectFilterMatchesNonStringValues(): void
    {
        // the filter value always comes from the query as a string
        $column = new TextColumn('status', 'Status')->setSelectFilter(['Active' => 1, 'Blocked' => 2]);
        self::assertSame(['a', 'c'], $this->filter($column, '1'));

        $column = new TextColumn('active', 'Active')->setSelectBooleanFilter();
        self::assertSame(['a', 'b'], $this->filter($column, '1'));
        self::assertSame(['c'], $this->filter($column, '0'));
    }

    /**
     * @return string[]
     */
    private function filter(Column $column, string $value): array
    {
        $dataSource = new ArrayDataSource(static fn () => [
            ['name' => 'a', 'status' => 1, 'active' => true],
            ['name' => 'b', 'status' => 2, 'active' => true],
            ['name' => 'c', 'status' => 1, 'active' => false],
        ], new PropertyAccessor());

        $dataSource->getTotalCount();
        $dataSource->applyFilter($column, $value);

        return array_column($dataSource->getData(), 'name');
    }
}
