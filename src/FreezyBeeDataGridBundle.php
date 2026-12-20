<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle;

use FreezyBee\DataGridBundle\Api\DataGridApi;
use FreezyBee\DataGridBundle\Api\DataGridTools;
use FreezyBee\DataGridBundle\Controller\DataGridDataController;
use FreezyBee\DataGridBundle\Controller\DataGridExportController;
use FreezyBee\DataGridBundle\DependencyInjection\Compiler\GridTypePass;
use FreezyBee\DataGridBundle\Doctrine\Func\TextSearch;
use FreezyBee\DataGridBundle\Export\ChainExporter;
use FreezyBee\DataGridBundle\Export\DataGridExporterInterface;
use FreezyBee\DataGridBundle\Filter\FilterOptionsProvider;
use FreezyBee\DataGridBundle\Twig\DataGridExtension;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * @author Jakub Janata <jakubjanata@gmail.com>
 */
final class FreezyBeeDataGridBundle extends AbstractBundle
{
    /**
     * {@inheritdoc}
     */
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);
        $container->addCompilerPass(new GridTypePass());
    }

    public function prependExtension(ContainerConfigurator $configurator, ContainerBuilder $container): void
    {
        /** @var array<string, class-string> $bundles */
        $bundles = $container->getParameter('kernel.bundles');
        if (isset($bundles['DoctrineBundle'])) {
            $configurator->extension('doctrine', [
                'orm' => [
                    'dql' => [
                        'string_functions' => [
                            TextSearch::NAME => TextSearch::class,
                        ],
                    ],
                ],
            ], true);
        }
    }

    /**
     * @param mixed[] $config
     */
    public function loadExtension(array $config, ContainerConfigurator $configurator, ContainerBuilder $container): void
    {
        $services = $configurator->services()
            ->defaults()
                ->autowire()
                ->autoconfigure();

        $services->set(DataGridFactory::class);

        $services->set(DataGridRenderer::class);

        $services->load('FreezyBee\\DataGridBundle\\Export\\', __DIR__ . '/Export/*');

        $services->set(DataGridExtension::class);

        $services->set(FilterOptionsProvider::class);

        $services->set(DataGridApi::class);

        $services->set(DataGridTools::class);

        $services->set(DataGridDataController::class)
            ->public();

        $services->set(DataGridExportController::class)
            ->public();

        $services->alias(DataGridExporterInterface::class, ChainExporter::class);

        $container->registerForAutoconfiguration(DataGridTypeInterface::class)
            ->addTag('datagrid.type');

        $container->registerForAutoconfiguration(DataGridExporterInterface::class)
            ->addTag('datagrid.exporter');
    }
}
