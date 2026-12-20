<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Tests\App;

use FreezyBee\DataGridBundle\Attribute\AsDataGridType;
use FreezyBee\DataGridBundle\DataGridBuilder;
use FreezyBee\DataGridBundle\DataGridTypeInterface;
use FreezyBee\DataGridBundle\DataSource\ArrayDataSource;
use Symfony\Component\PropertyAccess\PropertyAccessor;

#[AsDataGridType('secret-grid', expose: false)]
class SecretGridType implements DataGridTypeInterface
{
    public function buildGrid(DataGridBuilder $builder): void
    {
        $builder->setDataSource(new ArrayDataSource(static fn () => [['a' => 'secret']], new PropertyAccessor()));
        $builder->addText('a', 'A');
    }
}
