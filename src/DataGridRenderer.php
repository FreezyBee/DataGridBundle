<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle;

use FreezyBee\DataGridBundle\Export\DataGridExporterInterface;
use FreezyBee\DataGridBundle\Filter\DateRangeFilter;
use FreezyBee\DataGridBundle\Filter\Filter;
use FreezyBee\DataGridBundle\Filter\FilterOptionsProvider;
use FreezyBee\DataGridBundle\Filter\NumberRangeFilter;
use FreezyBee\DataGridBundle\Filter\SelectEntityFilter;
use FreezyBee\DataGridBundle\Filter\SelectFilter;
use FreezyBee\DataGridBundle\Http\DataGridRequest;
use FreezyBee\DataGridBundle\Http\DataGridResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Twig\Environment;
use Twig\Extension\RuntimeExtensionInterface;

/**
 * Everything, what turns a grid into HTML: the grid itself, its filters, the rendered cells of the HTTP
 * endpoint and the export. DataGrid itself knows only data, so the data API works without Twig.
 *
 * @author Jakub Janata <jakubjanata@gmail.com>
 */
final readonly class DataGridRenderer implements RuntimeExtensionInterface
{
    public function __construct(
        private Environment $engine,
        private DataGridExporterInterface $exporter,
        private FilterOptionsProvider $filterOptionsProvider,
    ) {
    }

    /**
     * HTML of the grid, its rows are loaded by the script from the data endpoint
     */
    public function render(DataGrid $grid): string
    {
        $config = $grid->getConfig();
        $sort = $grid->getDefaultSort();

        return $this->engine->render('@FreezyBeeDataGrid/grid.html.twig', [
            'name' => $grid->getName(),
            'columns' => $config->getRenderedColumns(),
            'actionColumn' => $config->getActionColumn(),
            'default' => [
                'perPage' => $config->getDefaultPerPage(),
                'maxPerPage' => $config->getMaxPerPage(),
                'sort' => $sort === null ? null : ['name' => $sort->name, 'dir' => $sort->dir->value],
            ],
            'allowExport' => $config->getAllowExport(),
        ]);
    }

    public function renderFilter(?Filter $filter, string $name): string
    {
        return match (true) {
            $filter instanceof SelectEntityFilter, $filter instanceof SelectFilter => $this->engine->render(
                '@FreezyBeeDataGrid/filter/select.html.twig',
                ['options' => $this->filterOptionsProvider->getOptions($filter) ?? [], 'name' => $name],
            ),
            $filter instanceof DateRangeFilter => $this->engine->render(
                '@FreezyBeeDataGrid/filter/date_range_picker.html.twig',
                ['name' => $name],
            ),
            $filter instanceof NumberRangeFilter => $this->engine->render(
                '@FreezyBeeDataGrid/filter/number_range_picker.html.twig',
                ['name' => $name],
            ),
            default => $this->engine->render('@FreezyBeeDataGrid/filter/text.html.twig', ['name' => $name]),
        };
    }

    /**
     * One page of rows as rendered HTML cells keyed by column name
     */
    public function getResult(DataGrid $grid, DataGridRequest $request): DataGridResponse
    {
        $config = $grid->getConfig();
        $actionColumn = $config->getActionColumn();
        $items = $grid->getItems($request);

        $result = [];
        foreach ($items->items as $item) {
            $row = [];
            foreach ($config->getRenderedColumns() as $column) {
                $row[$column->getName()] = $column->renderContent($item, $this->engine, ['export' => false]);
            }

            if ($actionColumn->hasActions()) {
                $row[$actionColumn->getName()] = $this->engine->render('@FreezyBeeDataGrid/action.html.twig', [
                    'item' => $item,
                    'actions' => $actionColumn->getActions(),
                ]);
            }

            $result[] = $row;
        }

        return new DataGridResponse($result, $items->count, $items->totalCount);
    }

    /**
     * All rows matching the request in the given format
     */
    public function export(DataGrid $grid, DataGridRequest $request, string $format): Response
    {
        $config = $grid->getConfig();
        if (!array_key_exists($format, $config->getAllowExport())) {
            throw new NotFoundHttpException("Grid '{$grid->getName()}' cannot be exported as '$format'.");
        }

        $customExportCallback = $config->getCustomExportCallback();

        $data = [];
        foreach ($grid->getItems($request, paginate: false)->items as $item) {
            if ($customExportCallback !== null) {
                $data[] = $customExportCallback($item);
                continue;
            }

            $row = [];
            foreach ($config->getColumns() as $column) {
                if ($column->isAllowExport($format)) {
                    $row[$column->getLabel()] = $column->renderContent($item, $this->engine, ['export' => $format]);
                }
            }
            $data[] = $row;
        }

        return $this->exporter->export($grid->getName(), $data, $format);
    }
}
