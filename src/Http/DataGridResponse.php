<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Http;

final readonly class DataGridResponse
{
    /**
     * @param array<int, array<string, mixed>> $result rows keyed by column name: rendered HTML cells, or plain values
     * @param int $count filtered count
     */
    public function __construct(
        public array $result,
        public int $count,
        public int $totalCount,
    ) {
    }
}
