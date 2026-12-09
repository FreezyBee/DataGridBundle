<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle;

use DateMalformedStringException;
use FreezyBee\DataGridBundle\Column\Column;
use FreezyBee\DataGridBundle\DataSource\DataSourceInterface;
use FreezyBee\DataGridBundle\Export\DataGridExporterInterface;
use FreezyBee\DataGridBundle\Http\DataGridRequest;
use FreezyBee\DataGridBundle\Http\DataGridResponse;
use FreezyBee\DataGridBundle\Http\DataGridSort;
use FreezyBee\DataGridBundle\Http\DataGridSortDir;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Twig\Environment;

/**
 * @author Jakub Janata <jakubjanata@gmail.com>
 */
class DataGrid
{
    /** @var Environment */
    private $engine;

    /** @var DataGridExporterInterface */
    private $exporter;

    /** @var DataSourceInterface */
    private $dataSource;

    /** @var DataGridConfig */
    private $config;

    /** @var string */
    private $name;

    /**
     * @param Environment $engine
     * @param DataGridExporterInterface $exporter
     * @param DataSourceInterface $dataSource
     * @param DataGridConfig $config
     * @param string $name
     */
    public function __construct(
        Environment $engine,
        DataGridExporterInterface $exporter,
        DataSourceInterface $dataSource,
        DataGridConfig $config,
        string $name
    ) {
        $this->engine = $engine;
        $this->exporter = $exporter;
        $this->dataSource = $dataSource;
        $this->config = $config;
        $this->name = $name;
    }

    public function getResult(DataGridRequest $request): DataGridResponse
    {
        $totalCount = $this->dataSource->getTotalCount();

        $this->applySortAndFilters($request);

        $filteredCount = $this->dataSource->getFilteredCount();

        $perPage = $request->perPage ?? $this->config->getDefaultPerPage();
        $perPage = min(max($perPage, 1), $this->config->getMaxPerPage());
        $page = $request->page ?? 0;
        if ($page > intdiv(PHP_INT_MAX, $perPage)) {
            throw new BadRequestHttpException('Query parameter "page" is out of range');
        }
        $this->dataSource->applyLimitAndOffset($perPage, $page * $perPage);

        $hasActions = $this->config->getActionColumn()->hasActions();

        $result = [];
        foreach ($this->dataSource->getData() as $item) {
            $row = [];
            foreach ($this->config->getRenderedColumns() as $column) {
                $row[$column->getName()] = $column->renderContent($item, $this->engine, ['export' => false]);
            }

            if ($hasActions) {
                $row[$this->config->getActionColumn()->getName()] = $this->engine->render(
                    '@FreezyBeeDataGrid/action.html.twig',
                    [
                        'item' => $item,
                        'actions' => $this->config->getActionColumn()->getActions(),
                    ]
                );
            }

            $result[] = $row;
        }

        return new DataGridResponse($result, $filteredCount, $totalCount);
    }

    public function export(DataGridRequest $request, string $format): Response
    {
        // data source loads its data in getTotalCount()
        $this->dataSource->getTotalCount();

        $this->applySortAndFilters($request);

        $customExportCallback = $this->config->getCustomExportCallback();

        $data = [];
        foreach ($this->dataSource->getData() as $item) {
            if ($customExportCallback !== null) {
                $data[] = $customExportCallback($item);
                continue;
            }

            $row = [];
            foreach ($this->config->getColumns() as $column) {
                if ($column->isAllowExport($format)) {
                    $row[$column->getLabel()] = $column->renderContent($item, $this->engine, ['export' => $format]);
                }
            }
            $data[] = $row;
        }

        return $this->exporter->export($this->name, $data, $format);
    }

    public function render(): string
    {
        $sort = $this->resolveSort(null);

        return $this->engine->render('@FreezyBeeDataGrid/grid.html.twig', [
            'name' => $this->name,
            'columns' => $this->config->getRenderedColumns(),
            'actionColumn' => $this->config->getActionColumn(),
            'default' => [
                'perPage' => $this->config->getDefaultPerPage(),
                'maxPerPage' => $this->config->getMaxPerPage(),
                'sort' => $sort === null ? null : ['name' => $sort[0]->getName(), 'dir' => $sort[1]->value],
            ],
            'allowExport' => $this->config->getAllowExport(),
        ]);
    }

    private function applySortAndFilters(DataGridRequest $request): void
    {
        $sort = $this->resolveSort($request->s);
        if ($sort !== null) {
            $this->dataSource->applySort($sort[0], $sort[1]->value);
        }

        $columns = $this->getColumnsByName();
        foreach ($request->f as $filter) {
            $column = $columns[$filter->name] ?? null;
            if ($filter->value === '' || $column === null || !$column->isFilterable()) {
                continue;
            }

            try {
                $this->dataSource->applyFilter($column, $filter->value);
            } catch (DateMalformedStringException $e) {
                throw new BadRequestHttpException("Filter \"$filter->name\" has an invalid date", $e);
            }
        }
    }

    /**
     * Requested sort is used only for a sortable column, otherwise the grid default applies:
     * configured default sort -> first sortable column -> no sort.
     *
     * @return array{Column, DataGridSortDir}|null
     */
    private function resolveSort(?DataGridSort $requested): ?array
    {
        $columns = $this->getColumnsByName();

        if ($requested !== null) {
            $column = $columns[$requested->name] ?? null;
            if ($column !== null && $column->isSortable()) {
                return [$column, $requested->dir];
            }
        }

        $dir = DataGridSortDir::tryFrom(strtolower($this->config->getDefaultSortColumnDirection() ?? ''))
            ?? DataGridSortDir::DESC;

        $column = $columns[$this->config->getDefaultSortColumnName() ?? ''] ?? null;
        if ($column !== null) {
            return [$column, $dir];
        }

        foreach ($columns as $column) {
            if ($column->isSortable()) {
                return [$column, $dir];
            }
        }

        return null;
    }

    /**
     * Only rendered columns can be sorted and filtered, hidden columns must not be reachable from the query.
     *
     * @return array<string, Column>
     */
    private function getColumnsByName(): array
    {
        $columns = [];
        foreach ($this->config->getRenderedColumns() as $column) {
            $columns[$column->getName()] = $column;
        }

        return $columns;
    }
}
