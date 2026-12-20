<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Controller;

use FreezyBee\DataGridBundle\DataGridFactory;
use FreezyBee\DataGridBundle\DataGridRenderer;
use FreezyBee\DataGridBundle\Http\DataGridRequest;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * @author Jakub Janata <jakubjanata@gmail.com>
 */
final readonly class DataGridExportController
{
    public function __construct(
        private DataGridFactory $dataGridFactory,
        private DataGridRenderer $renderer,
    ) {
    }

    /**
     * @param string $name
     * @param string $format
     * @param Request $request
     * @return Response
     */
    public function __invoke(string $name, string $format, Request $request): Response
    {
        $grid = $this->dataGridFactory->create($name);

        return $this->renderer->export($grid, DataGridRequest::fromRequest($request), $format);
    }
}
