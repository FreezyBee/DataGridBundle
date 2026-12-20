<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Tests\App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Entity with an identifier, which is neither an integer nor named "id"
 */
#[ORM\Entity]
class Label
{
    public function __construct(
        #[ORM\Id, ORM\Column(type: Types::GUID)]
        public string $uuid,
        #[ORM\Column]
        public string $name,
    ) {
    }
}
