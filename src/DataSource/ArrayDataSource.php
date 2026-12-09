<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\DataSource;

use BackedEnum;
use FreezyBee\DataGridBundle\Column\Column;
use FreezyBee\DataGridBundle\Filter\DateRangeFilter;
use FreezyBee\DataGridBundle\Filter\NumberRangeFilter;
use FreezyBee\DataGridBundle\Filter\SelectBooleanFilter;
use FreezyBee\DataGridBundle\Filter\SelectEntityFilter;
use FreezyBee\DataGridBundle\Filter\SelectFilter;
use FreezyBee\DataGridBundle\Utils\StringParserHelper;
use Symfony\Component\PropertyAccess\Exception\UnexpectedTypeException;
use Stringable;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\String\UnicodeString;

/**
 * @author Jakub Janata <jakubjanata@gmail.com>
 */
class ArrayDataSource implements DataSourceInterface
{
    /** @var mixed[] */
    private $data = [];

    /** @var callable */
    private $callback;

    /** @var PropertyAccessorInterface */
    private $propertyAccessor;

    public function __construct(callable $callback, PropertyAccessorInterface $propertyAccessor)
    {
        $this->callback = $callback;
        $this->propertyAccessor = $propertyAccessor;
    }

    /**
     * {@inheritdoc}
     */
    public function getTotalCount(): int
    {
        $this->data = call_user_func($this->callback);
        return count($this->data);
    }

    /**
     * {@inheritdoc}
     */
    public function applySort(Column $column, string $direction): void
    {
        foreach ($column->getSortColumnNames() as $propertyPath) {
            usort($this->data, function ($item1, $item2) use ($propertyPath, $direction): int {
                try {
                    $value1 = $this->accessValue($item1, $propertyPath);
                } catch (UnexpectedTypeException $e) {
                    $value1 = null;
                }

                try {
                    $value2 = $this->accessValue($item2, $propertyPath);
                } catch (UnexpectedTypeException $e) {
                    $value2 = null;
                }

                if (is_string($value1)) {
                    $value1 = mb_strtolower($value1);
                }

                if (is_string($value2)) {
                    $value2 = mb_strtolower($value2);
                }

                return ($direction === 'asc') ? $value1 <=> $value2 : $value2 <=> $value1;
            });
        }
    }

    /**
     * {@inheritdoc}
     */
    public function applyFilter(Column $column, $value): void
    {
        $filterCallback = $column->getCustomFilterCallback();
        if (is_callable($filterCallback)) {
            $this->data = array_filter($this->data, function ($item) use ($filterCallback, $value): bool {
                return $filterCallback($item, $value);
            });
            return;
        }

        $filter = $column->getFilter();
        if ($filter !== null) {
            switch (true) {
                case $filter instanceof SelectFilter:
                    $boolean = $filter instanceof SelectBooleanFilter;

                    $this->data = array_filter($this->data, function ($item) use ($column, $value, $boolean): bool {
                        try {
                            foreach ($column->getFilterColumnNames() as $filterColumnName) {
                                $itemValue = $this->accessValue($item, $filterColumnName);
                                if ($boolean ? $itemValue === (bool) $value : self::isSame($itemValue, $value)) {
                                    return true;
                                }
                            }
                        } catch (UnexpectedTypeException $e) {
                        }

                        return false;
                    });
                    return;
                case $filter instanceof SelectEntityFilter:
                    $propertyPath = "{$column->getFilterColumnNames()[0]}.id";

                    $this->data = array_filter($this->data, function ($item) use ($propertyPath, $value): bool {
                        try {
                            return self::isSame($this->accessValue($item, $propertyPath), $value);
                        } catch (UnexpectedTypeException $e) {
                            return false;
                        }
                    });
                    return;
                case $filter instanceof DateRangeFilter:
                    $propertyPath = $column->getContentColumnName();
                    [$from, $to] = StringParserHelper::parseStringToDateArray($value);

                    $this->data = array_filter($this->data, function ($item) use ($propertyPath, $from, $to): bool {
                        $existsValue = $this->accessValue($item, $propertyPath);
                        return ($existsValue >= $from && $existsValue <= $to);
                    });
                    return;
                case $filter instanceof NumberRangeFilter:
                    $propertyPath = $column->getContentColumnName();
                    [$from, $to] = StringParserHelper::parseStringToNumberArray($value);

                    $this->data = array_filter($this->data, function ($item) use ($propertyPath, $from, $to): bool {
                        $existsValue = $this->accessValue($item, $propertyPath);
                        return ($existsValue >= $from && $existsValue <= $to);
                    });
                    return;
            }
        }

        $propertyPath = $column->getContentColumnName();

        // case and accent insensitive, the same as the text filter of DoctrineDataSource
        $value = self::normalize((string) $value);

        $this->data = array_filter($this->data, function ($item) use ($propertyPath, $value): bool {
            $existsValue = self::normalize((string) $this->accessValue($item, $propertyPath));
            return str_contains($existsValue, $value);
        });
    }

    /**
     * {@inheritdoc}
     */
    public function getFilteredCount(): int
    {
        return count($this->data);
    }

    /**
     * {@inheritdoc}
     */
    public function applyLimitAndOffset(int $limit, int $offset): void
    {
        $this->data = array_slice($this->data, $offset, $limit);
    }

    /**
     * {@inheritdoc}
     */
    public function getData(): array
    {
        return $this->data;
    }

    private static function normalize(string $value): string
    {
        return new UnicodeString($value)->ascii()->lower()->toString();
    }

    /**
     * The filter value comes from the query as a string, the data may hold an int, enum, uuid...
     *
     * @param mixed $itemValue
     * @param mixed $value
     */
    private static function isSame($itemValue, $value): bool
    {
        if ($itemValue instanceof BackedEnum) {
            $itemValue = $itemValue->value;
        }

        return (is_scalar($itemValue) || $itemValue instanceof Stringable) && (string) $itemValue === (string) $value;
    }

    /**
     * @param mixed $item
     * @param string $propertyPath
     * @return mixed
     */
    public function accessValue($item, string $propertyPath)
    {
        if (is_array($item)) {
            $propertyPath = "[$propertyPath]";
        }
        return $this->propertyAccessor->getValue($item, $propertyPath);
    }
}
