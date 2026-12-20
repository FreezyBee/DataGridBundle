<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Schema;

final readonly class ColumnSchema
{
    /**
     * @param bool $value whether the rows of the data API contain the column (see Column::map())
     * @param FilterSchema|null $filter filter of the column, its name is the name of the column
     */
    public function __construct(
        public string $name,
        public string $label,
        public bool $value,
        public bool $sortable,
        public ?FilterSchema $filter,
    ) {
    }
}
