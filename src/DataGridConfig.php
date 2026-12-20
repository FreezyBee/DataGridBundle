<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle;

use Closure;
use FreezyBee\DataGridBundle\Column\ActionColumn;
use FreezyBee\DataGridBundle\Column\Column;
use FreezyBee\DataGridBundle\DataSource\DataSourceInterface;

/**
 * @author Jakub Janata <jakubjanata@gmail.com>
 */
final readonly class DataGridConfig
{
    /**
     * @param Column[] $columns
     * @param array<string, string> $allowExport format => label
     */
    public function __construct(
        private DataSourceInterface $dataSource,
        private array $columns,
        private ActionColumn $actionColumn,
        private ?Closure $customExportCallback,
        private ?string $defaultSortColumnName,
        private ?string $defaultSortColumnDirection,
        private int $defaultPerPage,
        private int $maxPerPage,
        private array $allowExport,
    ) {
    }

    public function getDataSource(): DataSourceInterface
    {
        return $this->dataSource;
    }

    /**
     * @return Column[]
     */
    public function getColumns(): array
    {
        return $this->columns;
    }

    /**
     * @return Column[]
     */
    public function getRenderedColumns(): array
    {
        return array_filter($this->columns, static fn (Column $column) => $column->isAllowRender());
    }

    public function getActionColumn(): ActionColumn
    {
        return $this->actionColumn;
    }

    public function getCustomExportCallback(): ?Closure
    {
        return $this->customExportCallback;
    }

    public function getDefaultSortColumnName(): ?string
    {
        return $this->defaultSortColumnName;
    }

    public function getDefaultSortColumnDirection(): ?string
    {
        return $this->defaultSortColumnDirection;
    }

    public function getDefaultPerPage(): int
    {
        return $this->defaultPerPage;
    }

    public function getMaxPerPage(): int
    {
        return $this->maxPerPage;
    }

    /**
     * @return array<string, string>
     */
    public function getAllowExport(): array
    {
        return $this->allowExport;
    }
}
