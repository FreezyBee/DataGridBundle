<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle;

use FreezyBee\DataGridBundle\Filter\FilterOptionsProvider;
use Psr\Container\ContainerInterface;

/**
 * @author Jakub Janata <jakubjanata@gmail.com>
 */
final readonly class DataGridFactory
{
    /**
     * @param array<string, array{description: string|null, expose: bool}> $metadata by grid name
     */
    public function __construct(
        private ContainerInterface $typeLocator,
        private FilterOptionsProvider $filterOptionsProvider,
        private array $metadata = [],
    ) {
    }

    /**
     * @return string[] names of the grids exposed to the data API
     */
    public function getNames(): array
    {
        $names = array_keys(array_filter($this->metadata, static fn (array $grid) => $grid['expose']));
        sort($names);

        return $names;
    }

    public function isExposed(string $name): bool
    {
        return $this->metadata[$name]['expose'] ?? false;
    }

    public function getDescription(string $name): ?string
    {
        return $this->metadata[$name]['description'] ?? null;
    }

    /**
     * @param string $name grid name, or grid type class name
     * @return DataGrid
     */
    public function create(string $name): DataGrid
    {
        if (class_exists($name)) {
            $name = DataGridTypeNameResolver::resolve($name);
        }

        /** @var DataGridTypeInterface $gridType */
        $gridType = $this->typeLocator->get($name);

        $builder = new DataGridBuilder();
        $gridType->buildGrid($builder);
        $config = $builder->generateConfig();

        return new DataGrid(
            name: $name,
            dataSource: $config->getDataSource(),
            config: $config,
            filterOptionsProvider: $this->filterOptionsProvider,
            description: $this->getDescription($name),
        );
    }
}
