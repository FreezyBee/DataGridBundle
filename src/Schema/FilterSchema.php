<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Schema;

final readonly class FilterSchema
{
    public const string TYPE_TEXT = 'text';
    public const string TYPE_SELECT = 'select';
    public const string TYPE_BOOLEAN = 'boolean';
    public const string TYPE_REFERENCE = 'reference';
    public const string TYPE_DATE_RANGE = 'dateRange';
    public const string TYPE_NUMBER_RANGE = 'numberRange';
    public const string TYPE_CUSTOM = 'custom';

    /**
     * @param array<int, array{value: string, label: string}>|null $options the only values the filter accepts
     * @param string|null $format how to write the value, when it is not a plain text
     * @param string|null $reference reference filter: what the value of the filter is the id of, e.g. "Customer"
     *                               (its options are not listed, there may be too many of them)
     */
    public function __construct(
        public string $type,
        public ?array $options = null,
        public ?string $format = null,
        public ?string $reference = null,
    ) {
    }
}
