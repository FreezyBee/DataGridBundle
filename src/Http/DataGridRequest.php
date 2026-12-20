<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Http;

use FreezyBee\DataGridBundle\Exception\InvalidDataGridRequestException;
use Symfony\Component\HttpFoundation\Request;

/**
 * Query format: ?f[0][name]=a&f[0][value]=foo&s[name]=a&s[dir]=asc&page=0&perPage=10
 */
final readonly class DataGridRequest
{
    /**
     * @param FilterRequest[] $f
     * @param int|null $page zero-based
     */
    public function __construct(
        public array $f = [],
        public ?DataGridSort $s = null,
        public ?int $page = null,
        public ?int $perPage = null,
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        return self::fromArray($request->query->all());
    }

    /**
     * The same structure as the query string, e.g. the arguments of an MCP tool
     *
     * @param array<array-key, mixed> $data
     * @throws InvalidDataGridRequestException
     */
    public static function fromArray(array $data): self
    {
        return new self(
            self::parseFilters($data['f'] ?? []),
            self::parseSort($data['s'] ?? null),
            self::parseInt($data['page'] ?? null, 'page'),
            self::parseInt($data['perPage'] ?? null, 'perPage'),
        );
    }

    /**
     * @return FilterRequest[]
     */
    private static function parseFilters(mixed $filters): array
    {
        if (!is_array($filters)) {
            throw new InvalidDataGridRequestException('Parameter "f" must be an array');
        }

        $result = [];
        foreach ($filters as $filter) {
            $name = is_array($filter) ? $filter['name'] ?? null : null;
            $value = is_array($filter) ? $filter['value'] ?? '' : null;
            // JSON callers send typed values: a boolean filter takes 1 and 0
            $value = match (true) {
                is_bool($value) => $value ? '1' : '0',
                is_int($value), is_float($value) => (string) $value,
                default => $value,
            };

            if (!is_string($name) || !is_string($value)) {
                throw new InvalidDataGridRequestException('Parameter "f" must be a list of {name, value} strings');
            }

            $result[] = new FilterRequest($name, $value);
        }

        return $result;
    }

    private static function parseSort(mixed $sort): ?DataGridSort
    {
        if ($sort === null) {
            return null;
        }

        $name = is_array($sort) ? $sort['name'] ?? null : null;
        $dir = is_array($sort) ? $sort['dir'] ?? DataGridSortDir::ASC->value : null;
        $dir = is_string($dir) ? DataGridSortDir::tryFrom($dir) : null;

        if (!is_string($name) || $dir === null) {
            throw new InvalidDataGridRequestException('Parameter "s" must be {name: string, dir: "asc"|"desc"}');
        }

        return new DataGridSort($name, $dir);
    }

    private static function parseInt(mixed $value, string $name): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $int = is_string($value) || is_int($value) ? filter_var($value, FILTER_VALIDATE_INT) : false;
        if ($int === false || $int < 0) {
            throw new InvalidDataGridRequestException("Parameter \"$name\" must be a non-negative integer");
        }

        return $int;
    }
}
