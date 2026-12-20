<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Tests\App;

use DateTime;
use FreezyBee\DataGridBundle\Attribute\AsDataGridType;
use FreezyBee\DataGridBundle\DataGridBuilder;
use FreezyBee\DataGridBundle\DataGridTypeInterface;
use FreezyBee\DataGridBundle\DataSource\ArrayDataSource;
use Symfony\Component\PropertyAccess\PropertyAccessor;

/**
 * @author Jakub Janata <jakubjanata@gmail.com>
 */
#[AsDataGridType(self::NAME)]
class BeeGridType implements DataGridTypeInterface
{
    public const string NAME = 'bee-grid';

    /**
     * @param DataGridBuilder $builder
     */
    public function buildGrid(DataGridBuilder $builder): void
    {
        $dataSource = new ArrayDataSource(
            static function () {
                return [
                    ['a' => 'name9', 'b' => new DateTime('2019-03-01'), 'c' => 1, 'd' => true],
                    ['a' => 'name2', 'b' => new DateTime('2019-02-01'), 'c' => 9, 'd' => true],
                    ['a' => 'name3', 'b' => new DateTime('2019-01-01'), 'c' => 0, 'd' => false],
                ];
            },
            new PropertyAccessor()
        );

        $builder->setDataSource($dataSource);

        $builder->addText('a', 'A')
            ->map(static fn (array $row) => $row['a'])
            ->setFilterable()
            ->setSortable()
            ->setAllowExport(['csv']);

        $builder->addDateTime('b', 'B', 'j.n.Y')
            ->map(static fn (array $row) => $row['b'])
            ->setDateRangeFilter()
            ->setSortable()
            ->setAllowExport(['csv']);

        $builder->addText('c', 'C')
            ->map(static fn (array $row) => $row['c'])
            ->setNumberRangeFilter()
            ->setSortable();

        $builder->addText('d', 'D')
            ->setAllowRender(false)
            ->setFilterable()
            ->setSortable()
            ->setAllowExport(['csv']);

        $builder->setAllowExport(['csv' => 'Export CSV']);
    }
}
