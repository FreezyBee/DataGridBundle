<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Tests\App;

use FreezyBee\DataGridBundle\Attribute\AsDataGridType;
use FreezyBee\DataGridBundle\DataGridBuilder;
use FreezyBee\DataGridBundle\DataGridTypeInterface;
use FreezyBee\DataGridBundle\DataSource\ArrayDataSource;
use Symfony\Component\PropertyAccess\PropertyAccessor;

/**
 * Grid as it was written before the data API: rendered, but with no mapped column
 */
#[AsDataGridType('unmapped-grid')]
class UnmappedGridType implements DataGridTypeInterface
{
    public function buildGrid(DataGridBuilder $builder): void
    {
        $builder->setDataSource(new ArrayDataSource(static fn () => [['a' => 'x']], new PropertyAccessor()));
        $builder->addText('a', 'A');
    }
}
