<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Tests\DataSource;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\PDO\MySQL\Driver as MySqlDriver;
use Doctrine\DBAL\Driver\PDO\PgSQL\Driver as PgSqlDriver;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use FreezyBee\DataGridBundle\Column\TextColumn;
use FreezyBee\DataGridBundle\DataSource\DoctrineDataSource;
use FreezyBee\DataGridBundle\Tests\App\Entity\Item;
use FreezyBee\DataGridBundle\Tests\App\Entity\Stock;
use FreezyBee\DataGridBundle\Tests\App\OfflineConnection;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class DoctrineDataSourceTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $this->entityManager = $entityManager;

        new SchemaTool($entityManager)->createSchema($entityManager->getMetadataFactory()->getAllMetadata());

        // ids are inserted out of order, so the database does not return them sorted by accident
        $items = [
            new Item(3, '50% off', 5, 'new'),
            new Item(1, '500 pieces', 10, 'new'),
            new Item(4, 'a_b', 15, 'old'),
            new Item(2, 'axb', 20, 'new'),
        ];
        foreach ($items as $index => $item) {
            $entityManager->persist($item);
            $entityManager->persist(new Stock($item, $index === 1 ? 3 : 7));
        }
        $entityManager->flush();
        $entityManager->clear();
    }

    public function testTextFilterEscapesWildcards(): void
    {
        $column = new TextColumn('name', 'Name')->setFilterable();

        self::assertSame([3], $this->getIds(static fn (DoctrineDataSource $s) => $s->applyFilter($column, '50%')));
        self::assertSame([4], $this->getIds(static fn (DoctrineDataSource $s) => $s->applyFilter($column, 'a_b')));
        self::assertSame([1, 3], $this->getIds(static fn (DoctrineDataSource $s) => $s->applyFilter($column, '50')));
        self::assertSame([], $this->getIds(static fn (DoctrineDataSource $s) => $s->applyFilter($column, '!')));
    }

    public function testTextFilterIgnoresCase(): void
    {
        $column = new TextColumn('name', 'Name')->setFilterable();

        self::assertSame([2], $this->getIds(static fn (DoctrineDataSource $s) => $s->applyFilter($column, 'AXB')));
        self::assertSame([3], $this->getIds(static fn (DoctrineDataSource $s) => $s->applyFilter($column, '50% OFF')));
    }

    /**
     * @param class-string<Driver> $driver
     */
    #[TestWith([PgSqlDriver::class, 'LOWER(UNACCENT(CAST(i0_.name AS text))) LIKE LOWER(UNACCENT(CAST(? AS text)))'])]
    #[TestWith([MySqlDriver::class, 'LOWER(CAST(i0_.name AS CHAR)) LIKE LOWER(CAST(? AS CHAR))'])]
    public function testTextFilterSql(string $driver, string $expected): void
    {
        // no database server is needed: the platform is resolved from the given server version
        $connection = DriverManager::getConnection([
            'driverClass' => $driver,
            'serverVersion' => '16.0',
            'wrapperClass' => OfflineConnection::class,
        ]);
        $entityManager = new EntityManager($connection, $this->entityManager->getConfiguration());

        $qb = $entityManager->createQueryBuilder()->select('i')->from(Item::class, 'i');
        new DoctrineDataSource($qb)->applyFilter(new TextColumn('name', 'Name')->setFilterable(), 'Šárka');

        $sql = $qb->getQuery()->getSQL();
        self::assertIsString($sql);
        self::assertStringContainsString("WHERE $expected ESCAPE '!'", $sql);
    }

    public function testTextFilterOnNumberColumn(): void
    {
        $column = new TextColumn('price', 'Price')->setFilterable();

        self::assertSame([1, 4], $this->getIds(static fn (DoctrineDataSource $s) => $s->applyFilter($column, '1')));
    }

    public function testNumberRangeFilter(): void
    {
        $column = new TextColumn('price', 'Price')->setNumberRangeFilter();

        $ids = $this->getIds(static fn (DoctrineDataSource $s) => $s->applyFilter($column, '10 - 15'));
        self::assertSame([1, 4], $ids);
        self::assertSame([2, 4], $this->getIds(static fn (DoctrineDataSource $s) => $s->applyFilter($column, '15')));
    }

    public function testPrimaryKeyIsTheLastSort(): void
    {
        // without any sort
        self::assertSame([1, 2, 3, 4], $this->getIds(static fn () => null));

        // rows with the same status keep a stable order
        $column = new TextColumn('status', 'Status')->setSortable();
        $ids = $this->getIds(static fn (DoctrineDataSource $s) => $s->applySort($column, 'desc'));
        self::assertSame([4, 1, 2, 3], $ids);

        // paging does not repeat or skip rows
        $ids = [];
        foreach ([0, 2] as $offset) {
            $ids = [...$ids, ...$this->getIds(static function (DoctrineDataSource $ds) use ($column, $offset): void {
                $ds->applySort($column, 'asc');
                $ds->applyLimitAndOffset(2, $offset);
            })];
        }
        self::assertSame([1, 2, 3, 4], $ids);
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function testPrimaryKeyIsAssociation(bool $usePaginator): void
    {
        $getIds = function (callable $configure) use ($usePaginator): array {
            $qb = $this->entityManager->createQueryBuilder()->select('s')->from(Stock::class, 's');
            $dataSource = new DoctrineDataSource($qb, $usePaginator);
            $dataSource->setPrimaryKey('item');
            self::assertSame(4, $dataSource->getTotalCount());
            $configure($dataSource);

            return array_map(static fn (Stock $stock) => $stock->item->id, $dataSource->getData());
        };

        self::assertSame([1, 2, 3, 4], $getIds(static fn () => null));

        // equal quantities, paged
        $quantity = new TextColumn('quantity', 'Quantity')->setSortable();
        $ids = [];
        foreach ([0, 2] as $offset) {
            $ids = [...$ids, ...$getIds(static function (DoctrineDataSource $s) use ($quantity, $offset): void {
                $s->applySort($quantity, 'desc');
                $s->applyLimitAndOffset(2, $offset);
            })];
        }
        self::assertSame([2, 3, 4, 1], $ids);

        // sort by a column of the joined primary key entity
        $name = new TextColumn('item', 'Item', 'item.name')->setSortable();
        $ids = $getIds(static function (DoctrineDataSource $s) use ($name): void {
            $s->applySort($name, 'asc');
            $s->applyLimitAndOffset(3, 0);
        });
        self::assertSame([3, 1, 4], $ids);
    }

    /**
     * @param callable(DoctrineDataSource): mixed $configure
     * @return int[]
     */
    private function getIds(callable $configure): array
    {
        $qb = $this->entityManager->createQueryBuilder()->select('i')->from(Item::class, 'i');
        $dataSource = new DoctrineDataSource($qb);
        $configure($dataSource);

        return array_map(static fn (Item $item) => $item->id, $dataSource->getData());
    }
}
