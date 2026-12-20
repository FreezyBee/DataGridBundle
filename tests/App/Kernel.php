<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Tests\App;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use FreezyBee\DataGridBundle\Api\DataGridApi;
use FreezyBee\DataGridBundle\Api\DataGridTools;
use FreezyBee\DataGridBundle\DataGridRenderer;
use FreezyBee\DataGridBundle\FreezyBeeDataGridBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * @author Jakub Janata <jakubjanata@gmail.com>
 */
class Kernel extends \Symfony\Component\HttpKernel\Kernel
{
    use MicroKernelTrait;

    /**
     * {@inheritdoc}
     */
    public function registerBundles(): iterable
    {
        $bundles = [
            FrameworkBundle::class,
            TwigBundle::class,
            DoctrineBundle::class,
            FreezyBeeDataGridBundle::class,
        ];

        foreach ($bundles as $bundle) {
            yield new $bundle();
        }
    }

    /**
     * {@inheritdoc}
     */
    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import(__DIR__ . '/../../config/routes.php');
        $routes->add('index', '/')->controller([AppController::class, 'index']);
    }

    /**
     * {@inheritdoc}
     */
    protected function configureContainer(ContainerConfigurator $container): void
    {
        $services = $container->services();

        $services->set(AppController::class)
            ->public()
            ->autowire();

        $services->set(BeeGridType::class)
            ->autoconfigure();

        $gridTypes = [
            ItemGridType::class,
            StockGridType::class,
            SecretGridType::class,
            UnmappedGridType::class,
            CustomFilterGridType::class,
        ];
        foreach ($gridTypes as $gridType) {
            $services->set($gridType)
                ->autoconfigure()
                ->autowire();
        }

        $services->alias(ContainerInterface::class, 'test.service_container');

        // services of the bundle used only by tests would be removed from the container
        $services->alias('test.' . DataGridApi::class, DataGridApi::class)->public();
        $services->alias('test.' . DataGridTools::class, DataGridTools::class)->public();
        $services->alias('test.' . DataGridRenderer::class, DataGridRenderer::class)->public();

        $container->extension('framework', [
            'secret' => 'x',
            'test' => true,
        ]);

        $container->extension('twig', [
            'strict_variables' => true,
            'paths' => [__DIR__ . '/templates/'],
        ]);

        $container->extension('doctrine', [
            'dbal' => [
                'url' => 'sqlite:///:memory:',
            ],
            'orm' => [
                'mappings' => [
                    'Tests' => [
                        'type' => 'attribute',
                        'dir' => __DIR__ . '/Entity',
                        'prefix' => 'FreezyBee\\DataGridBundle\\Tests\\App\\Entity',
                    ],
                ],
            ],
        ]);
    }
}
