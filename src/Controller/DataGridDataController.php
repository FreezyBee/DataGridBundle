<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Controller;

use FreezyBee\DataGridBundle\DataGridFactory;
use FreezyBee\DataGridBundle\Http\DataGridRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * @author Jakub Janata <jakubjanata@gmail.com>
 */
final readonly class DataGridDataController
{
    public function __construct(
        private DataGridFactory $dataGridFactory
    ) {
    }

    public function __invoke(string $name, Request $request): JsonResponse
    {
        $response = $this->dataGridFactory->create($name)->getResult(DataGridRequest::fromRequest($request));

        return new JsonResponse($response)->setEncodingOptions(JSON_UNESCAPED_UNICODE);
    }
}
