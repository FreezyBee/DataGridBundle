<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Tests\DataSource;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\PDO\MySQL\Driver as MySqlDriver;
use Doctrine\DBAL\Driver\PDO\PgSQL\Driver as PgSqlDriver;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\NoResultException;
use FreezyBee\DataGridBundle\Column\TextColumn;
use FreezyBee\DataGridBundle\DataSource\DoctrineDataSource;
use FreezyBee\DataGridBundle\Tests\App\Entity\Item;
use FreezyBee\DataGridBundle\Tests\App\Entity\Stock;
use FreezyBee\DataGridBundle\Tests\App\OfflineConnection;
use FreezyBee\DataGridBundle\Tests\DatabaseTestCase;
use PHPUnit\Framework\Attributes\TestWith;

class DoctrineDataSourceTest extends DatabaseTestCase
{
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
        $qb = $this->createOfflineEntityManager($driver)->createQueryBuilder()->select('i')->from(Item::class, 'i');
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

    /**
     * PostgreSQL rejects ORDER BY in an aggregate query without GROUP BY (SQLite of the other tests accepts it).
     * The paginator counts by its own query, which may keep ORDER BY in a subquery.
     */
    public function testCountIsNotSorted(): void
    {
        $entityManager = $this->createOfflineEntityManager(PgSqlDriver::class);
        // the query builder of a grid may come sorted
        $qb = $entityManager->createQueryBuilder()->select('i')->from(Item::class, 'i')->orderBy('i.name');
        $dataSource = new DoctrineDataSource($qb, false);
        $dataSource->applySort(new TextColumn('status', 'Status')->setSortable(), 'desc');

        foreach ([$dataSource->getTotalCount(...), $dataSource->getFilteredCount(...)] as $count) {
            try {
                $count();
            } catch (NoResultException) {
                // the offline connection returns no rows, the query is recorded anyway
            }
        }

        $connection = $entityManager->getConnection();
        self::assertInstanceOf(OfflineConnection::class, $connection);
        self::assertCount(2, $connection->queries);
        foreach ($connection->queries as $sql) {
            self::assertStringNotContainsString('ORDER BY', $sql);
        }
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
     * No database server is needed: the platform is resolved from the given server version, executed queries
     * are recorded by OfflineConnection
     *
     * @param class-string<Driver> $driver
     */
    private function createOfflineEntityManager(string $driver): EntityManager
    {
        $connection = DriverManager::getConnection([
            'driverClass' => $driver,
            'serverVersion' => '16.0',
            'wrapperClass' => OfflineConnection::class,
        ]);

        return new EntityManager($connection, $this->entityManager->getConfiguration());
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
