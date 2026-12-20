<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle;

/**
 * Items of a grid selected by a request, before they are turned into values or rendered cells
 */
final readonly class DataGridItems
{
    /**
     * @param mixed[] $items
     * @param int $count filtered count
     */
    public function __construct(
        public array $items,
        public int $count,
        public int $totalCount,
    ) {
    }
}
