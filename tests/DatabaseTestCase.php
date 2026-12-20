<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Tests;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use FreezyBee\DataGridBundle\Tests\App\Entity\Item;
use FreezyBee\DataGridBundle\Tests\App\Entity\Label;
use FreezyBee\DataGridBundle\Tests\App\Entity\Stock;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Test with the in-memory SQLite database of the test application filled with items and their stock
 */
abstract class DatabaseTestCase extends KernelTestCase
{
    protected const string LABEL_UUID = '0b4e7c1a-5f1d-4c3e-9a57-2f6d8e9b1c00';

    protected EntityManagerInterface $entityManager;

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
        $entityManager->persist(new Label(self::LABEL_UUID, 'Sale'));
        $entityManager->flush();
        $entityManager->clear();
    }
}
