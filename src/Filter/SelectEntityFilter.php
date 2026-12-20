<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Filter;

use Closure;
use InvalidArgumentException;

/**
 * @author Jakub Janata <jakubjanata@gmail.com>
 */
final class SelectEntityFilter extends Filter
{
    private readonly string|Closure $label;

    private readonly ?Closure $filterCallback;

    /**
     * @param class-string $entityClassName
     * @param string|callable $labelOrCallback name of the label property, or a callback (entity) => label
     * @param callable|null $filterCallback (QueryBuilder) => void, narrows the offered entities
     * @param string|null $reference what the value of the filter is the id of, for the callers of the data API:
     *                               e.g. the name of the grid, which lists those entities. The short name of
     *                               the entity class by default.
     */
    public function __construct(
        private readonly string $entityClassName,
        string|callable $labelOrCallback,
        ?callable $filterCallback = null,
        private readonly ?string $reference = null,
    ) {
        // a plain string is a property, even when a function of that name exists (e.g. "date")
        if (is_string($labelOrCallback) && !str_contains($labelOrCallback, '::')) {
            $this->label = $labelOrCallback;
        } elseif (is_callable($labelOrCallback)) {
            $this->label = $labelOrCallback(...);
        } else {
            throw new InvalidArgumentException('The label of an entity filter must be a property name or a callable.');
        }
        $this->filterCallback = $filterCallback === null ? null : $filterCallback(...);
    }

    /**
     * @return class-string
     */
    public function getEntityClassName(): string
    {
        return $this->entityClassName;
    }

    /**
     * @return string|Closure name of the label property, or a callback (entity) => label
     */
    public function getLabelOrCallback(): string|Closure
    {
        return $this->label;
    }

    public function getFilterCallback(): ?Closure
    {
        return $this->filterCallback;
    }

    public function getReference(): string
    {
        if ($this->reference !== null) {
            return $this->reference;
        }

        $pos = strrpos($this->entityClassName, '\\');

        return $pos === false ? $this->entityClassName : substr($this->entityClassName, $pos + 1);
    }
}
