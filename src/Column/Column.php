<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Column;

use Closure;
use FreezyBee\DataGridBundle\Filter\DateRangeFilter;
use FreezyBee\DataGridBundle\Filter\Filter;
use FreezyBee\DataGridBundle\Filter\NumberRangeFilter;
use FreezyBee\DataGridBundle\Filter\SelectBooleanFilter;
use FreezyBee\DataGridBundle\Filter\SelectEntityFilter;
use FreezyBee\DataGridBundle\Filter\SelectFilter;
use LogicException;
use Twig\Environment;

/**
 * @author Jakub Janata <jakubjanata@gmail.com>
 */
abstract class Column
{
    /** @var string */
    protected $name;

    /** @var string */
    protected $label;

    /** @var string */
    protected $contentColumnName;

    /** @var string[] */
    protected $filterColumnNames;

    /** @var string[] */
    protected $sortColumnNames;

    /** @var Filter|null */
    protected $filter;

    /** @var bool */
    protected $filterable = false;

    /** @var bool */
    protected $sortable = false;

    /** @var string|null */
    protected $customTemplate;

    /** @var string[] */
    protected $allowExport = [];

    /** @var bool */
    protected $allowRender = true;

    /** @var mixed[] */
    protected $templateParams = [];

    /**
     * @var callable|null
     * callable(mixed $value, array $params)
     */
    protected $customRendererCallback;

    protected ?Closure $contentCallback = null;

    /**
     * @var callable|null
     * callable(QueryBuilder $qb, mixed $value) | callable(mixed $item, mixed $value): bool
     */
    protected $customFilterCallback;

    /**
     * @var callable|null
     * callable(QueryBuilder $qb, string $direction)
     */
    protected $customSortCallback;

    /**
     * @param string $name
     * @param string $label
     * @param string|null $contentColumnName
     */
    public function __construct(string $name, string $label, ?string $contentColumnName = null)
    {
        $this->name = $name;
        $this->label = $label;
        $this->contentColumnName = $contentColumnName ?? $name;
        $this->filterColumnNames = [$this->contentColumnName];
        $this->sortColumnNames = [$this->contentColumnName];
    }

    /**
     * @return string
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * @return string
     */
    public function getLabel(): string
    {
        return $this->label;
    }

    /**
     * @return string
     */
    public function getContentColumnName(): string
    {
        return $this->contentColumnName;
    }

    /**
     * @return string[]
     */
    public function getFilterColumnNames(): array
    {
        return $this->filterColumnNames;
    }

    /**
     * @return string[]
     */
    public function getSortColumnNames(): array
    {
        return $this->sortColumnNames;
    }

    /**
     * @return Filter|null
     */
    public function getFilter(): ?Filter
    {
        return $this->filter;
    }

    /**
     * @param mixed[] $options
     * @return Column
     */
    public function setSelectFilter(array $options): self
    {
        $this->filter = new SelectFilter($options);
        return $this->setFilterable();
    }

    /**
     * @return Column
     */
    public function setSelectBooleanFilter(): self
    {
        $this->filter = new SelectBooleanFilter();
        return $this->setFilterable();
    }

    /**
     * @return Column
     */
    public function setDateRangeFilter(): self
    {
        $this->filter = new DateRangeFilter();
        return $this->setFilterable();
    }

    /**
     * @return Column
     */
    public function setNumberRangeFilter(): self
    {
        $this->filter = new NumberRangeFilter();
        return $this->setFilterable();
    }

    /**
     * @param class-string $entityClassName
     * @param string|callable $labelOrCallback name of the label property, or a callback (entity) => label
     * @param callable|null $filterCallback (QueryBuilder) => void, narrows the offered entities
     * @param string|null $reference what the value of the filter is the id of, for the callers of the data API:
     *                               e.g. the name of the grid, which lists those entities. The short name of
     *                               the entity class by default.
     */
    public function setSelectEntityFilter(
        string $entityClassName,
        string|callable $labelOrCallback,
        ?callable $filterCallback = null,
        ?string $reference = null,
    ): self {
        $this->filterColumnNames = [$this->name];
        $this->filter = new SelectEntityFilter($entityClassName, $labelOrCallback, $filterCallback, $reference);
        return $this->setFilterable();
    }

    /**
     * @param string|string[]|null $filterColumnName
     * @return Column
     */
    public function setFilterable($filterColumnName = null): self
    {
        if ($filterColumnName !== null) {
            $this->filterColumnNames = is_array($filterColumnName) ? $filterColumnName : [$filterColumnName];
        }
        $this->filterable = true;
        return $this;
    }

    /**
     * @return bool
     */
    public function isFilterable(): bool
    {
        return $this->filterable;
    }

    /**
     * @param string|string[]|null $sortColumnName
     * @return Column
     */
    public function setSortable($sortColumnName = null): self
    {
        if ($sortColumnName !== null) {
            $this->sortColumnNames = is_array($sortColumnName) ? $sortColumnName : [$sortColumnName];
        }
        $this->sortable = true;
        return $this;
    }

    /**
     * @return bool
     */
    public function isSortable(): bool
    {
        return $this->sortable;
    }

    /**
     * @return string|null
     */
    public function getCustomTemplate(): ?string
    {
        return $this->customTemplate;
    }

    /**
     * @param string $customTemplate
     * @param mixed[] $params
     * @return Column
     */
    public function setCustomTemplate(string $customTemplate, array $params = []): self
    {
        $this->customTemplate = $customTemplate;
        if ($params) {
            $this->templateParams = $params;
        }
        return $this;
    }

    /**
     * @param string $format
     * @return bool
     */
    public function isAllowExport(string $format): bool
    {
        return in_array($format, $this->allowExport, true);
    }

    /**
     * @param string[] $allowExport
     * @return Column
     */
    public function setAllowExport(array $allowExport = []): self
    {
        $this->allowExport = $allowExport;
        return $this;
    }

    /**
     * @return bool
     */
    public function isAllowRender(): bool
    {
        return $this->allowRender;
    }

    /**
     * @param bool $allowRender
     * @return Column
     */
    public function setAllowRender(bool $allowRender): self
    {
        $this->allowRender = $allowRender;
        return $this;
    }

    /**
     * @param callable $customRendererCallback
     * @return Column
     */
    public function setCustomRendererCallback(callable $customRendererCallback): self
    {
        $this->customRendererCallback = $customRendererCallback;
        return $this;
    }

    /**
     * Value of the column in the data API (DataGrid::getData()). Only mapped columns are returned by it:
     * the rendered cell is HTML for people, the data API never guesses a value from it or from the item.
     *
     * The callback should return a JSON value: scalar, null, array, date time, backed enum or Stringable.
     *
     * @param (Closure(mixed $item): mixed)|null $fn
     */
    public function map(?Closure $fn): self
    {
        $this->contentCallback = $fn;
        return $this;
    }

    public function isMapped(): bool
    {
        return $this->contentCallback !== null;
    }

    /**
     * Value of a mapped column (see map())
     */
    public function getContent(mixed $item): mixed
    {
        if ($this->contentCallback === null) {
            throw new LogicException("Column '$this->name' has no value for the data API, call map() on it.");
        }

        return ($this->contentCallback)($item);
    }

    /**
     * @param callable $customFilterCallback
     * @return Column
     */
    public function setCustomFilterCallback(callable $customFilterCallback): self
    {
        $this->customFilterCallback = $customFilterCallback;
        return $this->setFilterable();
    }

    /**
     * @return callable|null
     */
    public function getCustomFilterCallback(): ?callable
    {
        return $this->customFilterCallback;
    }

    /**
     * @return callable|null
     */
    public function getCustomSortCallback(): ?callable
    {
        return $this->customSortCallback;
    }

    /**
     * @param callable $customSortCallback
     * @return Column
     */
    public function setCustomSortCallback(callable $customSortCallback): self
    {
        $this->customSortCallback = $customSortCallback;
        return $this->setSortable();
    }

    /**
     * @return mixed[]
     */
    public function getTemplateParams(): array
    {
        return $this->templateParams;
    }

    /**
     * @param mixed[] $params
     */
    public function setTemplateParams(array $params): void
    {
        $this->templateParams = $params;
    }

    /**
     * @param mixed $row
     * @param Environment $engine
     * @param mixed[] $params
     * @return string|null
     */
    public function renderContent($row, Environment $engine, array $params = []): ?string
    {
        if ($this->customTemplate !== null) {
            return $engine->render($this->customTemplate, $params + $this->templateParams + ['item' => $row]);
        }

        if (is_callable($this->customRendererCallback)) {
            return call_user_func($this->customRendererCallback, $row, $params);
        }

        return null;
    }
}
