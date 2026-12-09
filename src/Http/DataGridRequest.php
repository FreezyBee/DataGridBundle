<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Http;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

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
        $query = $request->query->all();

        return new self(
            self::parseFilters($query['f'] ?? []),
            self::parseSort($query['s'] ?? null),
            self::parseInt($query['page'] ?? null, 'page'),
            self::parseInt($query['perPage'] ?? null, 'perPage'),
        );
    }

    /**
     * @return FilterRequest[]
     */
    private static function parseFilters(mixed $filters): array
    {
        if (!is_array($filters)) {
            throw new BadRequestHttpException('Query parameter "f" must be an array');
        }

        $result = [];
        foreach ($filters as $filter) {
            $name = is_array($filter) ? $filter['name'] ?? null : null;
            $value = is_array($filter) ? $filter['value'] ?? '' : null;

            if (!is_string($name) || !is_string($value)) {
                throw new BadRequestHttpException('Query parameter "f" must be a list of {name, value} strings');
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
            throw new BadRequestHttpException('Query parameter "s" must be {name: string, dir: "asc"|"desc"}');
        }

        return new DataGridSort($name, $dir);
    }

    private static function parseInt(mixed $value, string $name): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $int = is_string($value) ? filter_var($value, FILTER_VALIDATE_INT) : false;
        if ($int === false || $int < 0) {
            throw new BadRequestHttpException("Query parameter \"$name\" must be a non-negative integer");
        }

        return $int;
    }
}
