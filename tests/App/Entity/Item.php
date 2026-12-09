<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Tests\App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Item
{
    public function __construct(
        #[ORM\Id, ORM\Column]
        public int $id,
        #[ORM\Column]
        public string $name,
        #[ORM\Column]
        public int $price,
        #[ORM\Column]
        public string $status,
    ) {
    }
}
