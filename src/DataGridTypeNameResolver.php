<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle;

use FreezyBee\DataGridBundle\Attribute\AsDataGridType;
use InvalidArgumentException;
use ReflectionClass;

/**
 * @author Jakub Janata <jakubjanata@gmail.com>
 */
final class DataGridTypeNameResolver
{
    /**
     * @param string $className
     * @return string
     */
    public static function resolve(string $className): string
    {
        if (!class_exists($className)) {
            throw new InvalidArgumentException(sprintf('Data grid type class "%s" does not exist.', $className));
        }

        $name = self::resolveAttribute($className)?->name;

        if ($name === null) {
            return self::defaultName($className);
        }

        if (preg_match('/^[a-zA-Z0-9_-]+$/', $name) !== 1) {
            throw new InvalidArgumentException(sprintf(
                'Invalid data grid name "%s" on "%s", only letters, digits, "-" and "_" are allowed.',
                $name,
                $className
            ));
        }

        return $name;
    }

    public static function resolveAttribute(string $className): ?AsDataGridType
    {
        if (!class_exists($className)) {
            throw new InvalidArgumentException(sprintf('Data grid type class "%s" does not exist.', $className));
        }

        $attributes = new ReflectionClass($className)->getAttributes(AsDataGridType::class);

        return ($attributes[0] ?? null)?->newInstance();
    }

    /**
     * @param string $className
     * @return string
     */
    private static function defaultName(string $className): string
    {
        $pos = strrpos($className, '\\');
        $shortName = $pos === false ? $className : substr($className, $pos + 1);

        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '-$0', $shortName));
    }
}
