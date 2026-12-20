<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Tests\App;

use FreezyBee\DataGridBundle\Attribute\AsDataGridType;
use FreezyBee\DataGridBundle\DataGridBuilder;
use FreezyBee\DataGridBundle\DataGridTypeInterface;
use FreezyBee\DataGridBundle\DataSource\ArrayDataSource;
use Symfony\Component\PropertyAccess\PropertyAccessor;

#[AsDataGridType('unmapped-grid-with-filter', expose: true)]
class CustomFilterGridType implements DataGridTypeInterface
{
    public function buildGrid(DataGridBuilder $builder): void
    {
        $rows = [['a' => 'x', 'many' => 150]];
        $builder->setDataSource(new ArrayDataSource(static fn () => $rows, new PropertyAccessor()));

        // select filter with a custom callback: the callback is used, the options are not checked
        $builder->addText('a', 'A')
            ->map(static fn (array $row) => $row['a'])
            ->setSelectFilter(['One' => 1])
            ->setCustomFilterCallback(static fn (array $row, string $value) => $value === 'anything');

        $builder->addText('nan', 'NaN')
            ->map(static fn () => NAN);

        $options = [];
        foreach (range(1, 150) as $number) {
            $options["Option $number"] = $number;
        }
        $builder->addText('many', 'Many options')
            ->setSelectFilter($options);

        $builder->addText('ten', 'Ten')
            ->map(static fn () => 10.0);
    }
}
