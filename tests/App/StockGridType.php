<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Tests\App;

use Doctrine\ORM\EntityManagerInterface;
use FreezyBee\DataGridBundle\DataGridBuilder;
use FreezyBee\DataGridBundle\DataGridTypeInterface;
use FreezyBee\DataGridBundle\DataSource\DoctrineDataSource;
use FreezyBee\DataGridBundle\Tests\App\Entity\Item;
use FreezyBee\DataGridBundle\Tests\App\Entity\Stock;

/**
 * Without the attribute: named after the class, exposed, no description
 */
class StockGridType implements DataGridTypeInterface
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function buildGrid(DataGridBuilder $builder): void
    {
        $qb = $this->entityManager->createQueryBuilder()->select('s')->from(Stock::class, 's');
        $dataSource = new DoctrineDataSource($qb);
        $dataSource->setPrimaryKey('item');
        $builder->setDataSource($dataSource);

        // not sortable column as the default sort
        $builder->setDefaultSort('quantity', 'desc');

        $builder->addText('item', 'Item')
            ->setCustomRendererCallback(static fn (Stock $stock) => $stock->item->name)
            ->map(static fn (Stock $stock) => $stock->item->name)
            ->setSelectEntityFilter(Item::class, 'name', reference: ItemGridType::NAME);

        $builder->addText('quantity', 'Quantity')
            ->map(static fn (Stock $stock) => $stock->quantity);

        // without the reference: the short name of the entity class
        $builder->addText('other', 'Other item')
            ->setSelectEntityFilter(Item::class, 'name');
    }
}
