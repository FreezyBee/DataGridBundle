<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Utils;

use BackedEnum;
use DateTimeInterface;
use Stringable;

/**
 * Turns a column value into a JSON value.
 */
final class ContentNormalizer
{
    public static function supports(mixed $value): bool
    {
        if (is_array($value)) {
            return array_all($value, self::supports(...));
        }

        // a JSON value: no NAN and INF, strings in UTF-8
        if (is_float($value)) {
            return is_finite($value);
        }

        if (is_string($value)) {
            return mb_check_encoding($value, 'UTF-8');
        }

        return $value === null
            || is_scalar($value)
            || $value instanceof DateTimeInterface
            || $value instanceof BackedEnum
            || $value instanceof Stringable;
    }

    /**
     * @return scalar|mixed[]|null
     */
    public static function normalize(mixed $value): mixed
    {
        return match (true) {
            $value === null, is_scalar($value) => $value,
            is_array($value) => array_map(self::normalize(...), $value),
            $value instanceof DateTimeInterface => $value->format(DateTimeInterface::ATOM),
            $value instanceof BackedEnum => $value->value,
            $value instanceof Stringable => (string) $value,
            default => null,
        };
    }
}
