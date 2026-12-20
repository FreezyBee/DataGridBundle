<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Api;

use FreezyBee\DataGridBundle\Exception\InvalidDataGridRequestException;
use FreezyBee\DataGridBundle\Http\DataGridSortDir;

/**
 * Two ready-made tools over DataGridApi: grid_schema and grid_data.
 */
final readonly class DataGridTools
{
    public function __construct(
        private DataGridApi $api,
    ) {
    }

    /**
     * @return DataGridTool[]
     */
    public function all(): array
    {
        return [$this->schema(), $this->data()];
    }

    public function schema(): DataGridTool
    {
        return new DataGridTool(
            'grid_schema',
            'What a grid (a list view of the application) offers before reading it with grid_data: its columns '
            . '(name, label, sortable, value = whether grid_data returns the column), the filter of each column '
            . '(type, how to write its value and, for filters with options, the option values to use; a '
            . 'reference filter takes the id of what "reference" names), the default sort and the page size limits.',
            [
                'type' => 'object',
                'properties' => [
                    'name' => $this->getNameSchema('Grid to describe.'),
                ],
                'required' => ['name'],
                'additionalProperties' => false,
            ],
            function (array $arguments): array {
                $unknown = array_diff(array_keys($arguments), ['name']);
                if ($unknown !== []) {
                    throw new InvalidDataGridRequestException(
                        sprintf("Unknown parameter '%s'. Parameters: name.", implode("', '", $unknown))
                    );
                }

                return self::toArray($this->api->getSchema(self::getName($arguments)));
            },
        );
    }

    public function data(): DataGridTool
    {
        return new DataGridTool(
            'grid_data',
            'Rows of a grid (a list view of the application): one page of rows as column name => value (only '
            . 'the columns with value: true in grid_schema; filters and sort work for the other columns too), plus '
            . 'count (rows matching the filters) and totalCount (all rows of the grid). Call grid_schema first: it '
            . 'lists the columns, the filters and the sortable columns. A filter is named after its column. The '
            . 'value of a filter with options is the option value, the value of a reference filter is the id of '
            . 'the referenced record (read the ids from the grid, which lists those records). An unknown filter, '
            . 'option or sort column is an error, which lists the valid values.',
            [
                'type' => 'object',
                'properties' => [
                    'name' => $this->getNameSchema('Grid to read.'),
                    'f' => [
                        'type' => 'array',
                        'description' => 'Filters, all of them must match.',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'name' => ['type' => 'string', 'description' => 'Name of a filterable column.'],
                                'value' => [
                                    'type' => ['string', 'number', 'boolean'],
                                    'description' => 'See the filter in grid_schema.',
                                ],
                            ],
                            'required' => ['name', 'value'],
                            'additionalProperties' => false,
                        ],
                    ],
                    's' => [
                        'type' => 'object',
                        'description' => 'Sort, the default sort of the grid when omitted.',
                        'properties' => [
                            'name' => ['type' => 'string', 'description' => 'Name of a sortable column.'],
                            'dir' => [
                                'type' => 'string',
                                'enum' => array_column(DataGridSortDir::cases(), 'value'),
                                'default' => DataGridSortDir::ASC->value,
                            ],
                        ],
                        'required' => ['name'],
                        'additionalProperties' => false,
                    ],
                    'page' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Zero-based page, 0 by default.'],
                    'perPage' => [
                        'type' => 'integer',
                        'minimum' => 1,
                        'description' => 'Rows per page, limited by maxPerPage of the grid (see grid_schema).',
                    ],
                    'columns' => [
                        'type' => 'array',
                        'items' => ['type' => 'string'],
                        'minItems' => 1,
                        'uniqueItems' => true,
                        'description' => 'Names of the columns to return, in this order. All columns with a value '
                            . 'when omitted.',
                    ],
                ],
                'required' => ['name'],
                'additionalProperties' => false,
            ],
            fn (array $arguments): array => self::toArray($this->api->getData(self::getName($arguments), $arguments)),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function getNameSchema(string $description): array
    {
        $names = $this->api->getNames();

        // an empty enum is not a valid JSON Schema
        return ['type' => 'string', 'description' => $description] + ($names === [] ? [] : ['enum' => $names]);
    }

    /**
     * @param array<array-key, mixed> $arguments
     */
    private static function getName(array $arguments): string
    {
        $name = $arguments['name'] ?? null;
        if (!is_string($name)) {
            throw new InvalidDataGridRequestException('Parameter "name" (the grid) is required');
        }

        return $name;
    }

    /**
     * @return array<string, mixed>
     */
    private static function toArray(object $result): array
    {
        return json_decode(
            json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
    }
}
