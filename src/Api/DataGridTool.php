<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Api;

use Closure;
use FreezyBee\DataGridBundle\Exception\InvalidDataGridRequestException;

/**
 * Description of a read-only tool in the shape MCP servers work with. The bundle does not depend on any MCP
 * library: wrap this object by the tool class of your server.
 */
final readonly class DataGridTool
{
    /**
     * @param array<string, mixed> $inputSchema JSON Schema of the arguments
     * @param Closure(array<array-key, mixed>): array<string, mixed> $handler
     */
    public function __construct(
        public string $name,
        public string $description,
        public array $inputSchema,
        private Closure $handler,
    ) {
    }

    /**
     * @param array<array-key, mixed> $arguments
     * @return array<string, mixed> JSON serializable result
     * @throws InvalidDataGridRequestException the message is written for the caller (the model), show it to it
     */
    public function call(array $arguments): array
    {
        return ($this->handler)($arguments);
    }
}
