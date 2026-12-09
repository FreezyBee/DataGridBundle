<?php

declare(strict_types=1);

use FreezyBee\DataGridBundle\Controller\DataGridDataController;
use FreezyBee\DataGridBundle\Controller\DataGridExportController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return static function (RoutingConfigurator $routes): void {
    $routes->add('datagrid_data', '/datagrid/data/{name}')
        ->controller(DataGridDataController::class)
        ->methods(['GET'])
        ->requirements(['name' => '[a-zA-Z0-9_-]+']);

    $routes->add('datagrid_export', '/datagrid/export/{name}.{format}')
        ->controller(DataGridExportController::class)
        ->methods(['GET'])
        ->requirements([
            'name' => '[a-zA-Z0-9_-]+',
            'format' => '[a-zA-Z0-9]+',
        ]);
};
