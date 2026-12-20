<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Attribute;

use Attribute;

/**
 * @author Jakub Janata <jakubjanata@gmail.com>
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class AsDataGridType
{
    /**
     * @param string|null $description what the grid lists, shown to the callers of the data API (DataGridApi)
     * @param bool $expose false hides the grid from the data API
     */
    public function __construct(
        public string $name,
        public ?string $description = null,
        public bool $expose = true,
    ) {
    }
}
