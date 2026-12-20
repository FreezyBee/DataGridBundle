<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Twig;

use FreezyBee\DataGridBundle\DataGridRenderer;
use Symfony\Component\PropertyAccess\Exception\UnexpectedTypeException;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * @author Jakub Janata <jakubjanata@gmail.com>
 */
final class DataGridExtension extends AbstractExtension
{
    public function __construct(
        private readonly PropertyAccessorInterface $propertyAccessor,
    ) {
    }

    /**
     * @return TwigFunction[]
     */
    public function getFunctions(): array
    {
        // the renderer needs Twig itself, so it is a runtime loaded on the first call
        return [
            new TwigFunction('datagrid', [DataGridRenderer::class, 'render'], ['is_safe' => ['html']]),
            new TwigFunction('datagrid_filter', [DataGridRenderer::class, 'renderFilter'], ['is_safe' => ['html']]),
            new TwigFunction('datagrid_accessor', $this->accessor(...), ['is_safe' => ['html']]),
        ];
    }

    public function accessor(mixed $item, string $propertyPath): mixed
    {
        try {
            if (is_array($item)) {
                $propertyPath = "[$propertyPath]";
            }
            return $this->propertyAccessor->getValue($item, $propertyPath);
        } catch (UnexpectedTypeException) {
            return null;
        }
    }
}
