<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Api;

use FreezyBee\DataGridBundle\DataGrid;
use FreezyBee\DataGridBundle\DataGridFactory;
use FreezyBee\DataGridBundle\Exception\InvalidDataGridRequestException;
use FreezyBee\DataGridBundle\Http\DataGridRequest;
use FreezyBee\DataGridBundle\Http\DataGridResponse;
use FreezyBee\DataGridBundle\Schema\DataGridSchema;

/**
 * Read-only access to the grids as data: which grids exist, what a grid offers and its rows as plain values.
 * It is meant for machine callers (e.g. tools of an MCP server), so unlike the HTTP endpoints of the rendered
 * grid it refuses a request it does not understand and says what the valid values are.
 *
 * It does not check, who is asking: the caller is responsible for access control.
 */
final readonly class DataGridApi
{
    private const array ARGUMENTS = ['name', 'f', 's', 'page', 'perPage', 'columns'];

    public function __construct(
        private DataGridFactory $dataGridFactory,
    ) {
    }

    /**
     * @return string[] names of the exposed grids (see AsDataGridType::$expose)
     */
    public function getNames(): array
    {
        return $this->dataGridFactory->getNames();
    }

    /**
     * @throws InvalidDataGridRequestException
     */
    public function getSchema(string $name): DataGridSchema
    {
        return $this->createGrid($name)->getSchema();
    }

    /**
     * @param array<array-key, mixed> $arguments f, s, page, perPage (see DataGridRequest::fromArray()) and columns;
     *                                           name is allowed and ignored, anything else is an error
     * @throws InvalidDataGridRequestException
     */
    public function getData(string $name, array $arguments = []): DataGridResponse
    {
        $unknown = array_diff(array_keys($arguments), self::ARGUMENTS);
        if ($unknown !== []) {
            throw new InvalidDataGridRequestException(sprintf(
                "Unknown parameter '%s'. Parameters: %s.",
                implode("', '", $unknown),
                implode(', ', self::ARGUMENTS),
            ));
        }

        $columns = $arguments['columns'] ?? null;
        $isList = is_array($columns) && array_all($columns, static fn (mixed $column) => is_string($column));
        if ($columns !== null && !$isList) {
            throw new InvalidDataGridRequestException('Parameter "columns" must be a list of column names');
        }

        $grid = $this->createGrid($name);
        $request = DataGridRequest::fromArray($arguments);
        $grid->validate($request);

        return $grid->getData($request, $columns === null ? null : array_values($columns));
    }

    private function createGrid(string $name): DataGrid
    {
        if (!$this->dataGridFactory->isExposed($name)) {
            throw new InvalidDataGridRequestException(sprintf(
                "Grid '%s' does not exist. Grids: %s.",
                $name,
                implode(', ', $this->getNames()),
            ));
        }

        return $this->dataGridFactory->create($name);
    }
}
