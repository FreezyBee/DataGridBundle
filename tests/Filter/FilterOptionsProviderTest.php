<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Tests\Filter;

use Doctrine\DBAL\Driver\PDO\PgSQL\Driver;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\QueryBuilder;
use FreezyBee\DataGridBundle\Filter\FilterOptionsProvider;
use FreezyBee\DataGridBundle\Filter\SelectEntityFilter;
use FreezyBee\DataGridBundle\Tests\App\Entity\Item;
use FreezyBee\DataGridBundle\Tests\App\Entity\Label;
use FreezyBee\DataGridBundle\Tests\App\Entity\Stock;
use FreezyBee\DataGridBundle\Tests\App\OfflineConnection;
use FreezyBee\DataGridBundle\Tests\DatabaseTestCase;
use LogicException;
use PHPUnit\Framework\Attributes\TestWith;

class FilterOptionsProviderTest extends DatabaseTestCase
{
    private FilterOptionsProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->provider = new FilterOptionsProvider($this->entityManager);
    }

    public function testHasOptionWithGroupedAndOrderedCallback(): void
    {
        $filter = new SelectEntityFilter(
            Item::class,
            'name',
            static fn (QueryBuilder $qb) => $qb->andWhere('i.status = :s')->setParameter('s', 'new')
                ->groupBy('i.id')
                ->orderBy('i.name'),
        );

        self::assertTrue($this->provider->hasOption($filter, '2'));
        // narrowed by the callback
        self::assertFalse($this->provider->hasOption($filter, '4'));
        self::assertFalse($this->provider->hasOption($filter, '99'));
    }

    public function testHasOptionQueryIsNotOrdered(): void
    {
        $connection = DriverManager::getConnection([
            'driverClass' => Driver::class,
            'serverVersion' => '16.0',
            'wrapperClass' => OfflineConnection::class,
        ]);
        self::assertInstanceOf(OfflineConnection::class, $connection);
        $entityManager = new EntityManager($connection, $this->entityManager->getConfiguration());

        $filter = new SelectEntityFilter(Item::class, 'name', static fn (QueryBuilder $qb) => $qb->orderBy('i.name'));
        new FilterOptionsProvider($entityManager)->hasOption($filter, '2');

        self::assertCount(1, $connection->queries);
        $sql = $connection->queries[0];
        self::assertStringNotContainsString('ORDER BY', $sql);
        self::assertStringNotContainsString('COUNT', $sql);
        self::assertStringContainsString('LIMIT 1', $sql);
    }

    #[TestWith(['abc'])]
    #[TestWith(['-1'])]
    #[TestWith(['1.5'])]
    #[TestWith(['01'])]
    #[TestWith(['2147483648'])]
    #[TestWith(['99999999999999999999999999'])]
    public function testValueWhichCannotBeAnIntegerIdIsNotQueried(string $value): void
    {
        $calls = 0;
        $filter = new SelectEntityFilter(Item::class, 'name', static function () use (&$calls): void {
            $calls++;
        });

        self::assertFalse($this->provider->hasOption($filter, $value));
        self::assertSame(0, $calls);
    }

    public function testIdentifierOfAnotherNameAndType(): void
    {
        $calls = 0;
        $filter = new SelectEntityFilter(Label::class, 'name', static function () use (&$calls): void {
            $calls++;
        });

        self::assertTrue($this->provider->hasOption($filter, self::LABEL_UUID));
        self::assertFalse($this->provider->hasOption($filter, '0b4e7c1a-5f1d-4c3e-9a57-2f6d8e9b1c01'));
        self::assertSame(2, $calls);

        // a malformed uuid is not sent to the database
        self::assertFalse($this->provider->hasOption($filter, 'not-a-uuid'));
        self::assertSame(2, $calls);

        self::assertSame([['value' => self::LABEL_UUID, 'label' => 'Sale']], $this->provider->getOptions($filter));

        $byCallback = new SelectEntityFilter(Label::class, static fn (Label $label) => "#$label->name");
        self::assertSame([['value' => self::LABEL_UUID, 'label' => '#Sale']], $this->provider->getOptions($byCallback));
    }

    public function testCallbackCanReplaceTheSelect(): void
    {
        $filter = new SelectEntityFilter(
            Item::class,
            'name',
            static fn (QueryBuilder $qb) => $qb->select('i.status, i.id')->andWhere('i.id = 4'),
        );

        self::assertSame([['value' => '4', 'label' => 'old']], $this->provider->getOptions($filter));
    }

    public function testOptionsLabelledByCallback(): void
    {
        $filter = new SelectEntityFilter(
            Item::class,
            static fn (Item $item) => strtoupper($item->name),
            static fn (QueryBuilder $qb) => $qb->orderBy('i.id'),
        );

        self::assertSame(
            [
                ['value' => '1', 'label' => '500 PIECES'],
                ['value' => '2', 'label' => 'AXB'],
                ['value' => '3', 'label' => '50% OFF'],
                ['value' => '4', 'label' => 'A_B'],
            ],
            $this->provider->getOptions($filter),
        );
    }

    public function testEntityWithAssociationAsIdentifierIsRefused(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The entity filter needs an entity with one identifier field');

        $this->provider->hasOption(new SelectEntityFilter(Stock::class, 'quantity'), '1');
    }
}
