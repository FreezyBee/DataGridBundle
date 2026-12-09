<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Tests\App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Entity identified by an association (the primary key is a foreign key)
 */
#[ORM\Entity]
class Stock
{
    public function __construct(
        #[ORM\Id]
        #[ORM\OneToOne, ORM\JoinColumn(nullable: false)]
        public Item $item,
        #[ORM\Column]
        public int $quantity,
    ) {
    }
}
