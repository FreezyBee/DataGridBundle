<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Http;

final readonly class DataGridResponse
{
    /**
     * @param array<int, array<string, string|null>> $result rows keyed by column name, cells are rendered HTML
     * @param int $count filtered count
     */
    public function __construct(
        public array $result,
        public int $count,
        public int $totalCount,
    ) {
    }
}
