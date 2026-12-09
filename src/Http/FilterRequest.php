<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Http;

final readonly class FilterRequest
{
    public function __construct(
        public string $name,
        public string $value,
    ) {
    }
}
