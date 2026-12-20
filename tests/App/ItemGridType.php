<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Tests\App;

use Doctrine\ORM\EntityManagerInterface;
use FreezyBee\DataGridBundle\Attribute\AsDataGridType;
use FreezyBee\DataGridBundle\DataGridBuilder;
use FreezyBee\DataGridBundle\DataGridTypeInterface;
use FreezyBee\DataGridBundle\DataSource\DoctrineDataSource;
use FreezyBee\DataGridBundle\Tests\App\Entity\Item;

#[AsDataGridType(self::NAME, description: 'Items of the shop.')]
class ItemGridType implements DataGridTypeInterface
{
    public const string NAME = 'item-grid';

    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function buildGrid(DataGridBuilder $builder): void
    {
        $qb = $this->entityManager->createQueryBuilder()->select('i')->from(Item::class, 'i');
        $builder->setDataSource(new DoctrineDataSource($qb));
        $builder->setDefaultSort('name', 'asc');
        $builder->setDefaultPerPage(2);
        $builder->setMaxPerPage(3);

        $builder->addText('name', 'Name')
            ->map(static fn (Item $item) => $item->name)
            ->setFilterable()
            ->setSortable();

        $builder->addText('price', 'Price')
            ->map(static fn (Item $item) => $item->price)
            ->setNumberRangeFilter()
            ->setSortable();

        $builder->addText('status', 'Status')
            ->map(static fn (Item $item) => $item->status)
            ->setSelectFilter(['New' => 'new', 'Old' => 'old']);

        // not mapped: the cell is rendered in the grid, but the data API does not return the column
        $builder->addText('badge', 'Badge')
            ->setCustomRendererCallback(static fn (Item $item) => "<b>$item->status</b> &amp; #$item->id");

        $builder->addText('double', 'Double price')
            ->setCustomRendererCallback(static fn (Item $item) => '<i>' . ($item->price * 2) . ' CZK</i>')
            ->map(static fn (Item $item) => $item->price * 2);

        // hidden: not a part of the data API, even when mapped
        $builder->addText('secret', 'Secret')
            ->setAllowRender(false)
            ->map(static fn (Item $item) => $item->id)
            ->setFilterable();
    }
}
