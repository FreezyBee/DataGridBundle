<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Schema;

use FreezyBee\DataGridBundle\Http\DataGridSort;

final readonly class DataGridSchema
{
    /**
     * @param ColumnSchema[] $columns
     * @param DataGridSort|null $sort default sort
     */
    public function __construct(
        public string $name,
        public ?string $description,
        public array $columns,
        public ?DataGridSort $sort,
        public int $perPage,
        public int $maxPerPage,
    ) {
    }
}
