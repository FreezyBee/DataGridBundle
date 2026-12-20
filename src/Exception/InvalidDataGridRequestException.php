<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Exception;

use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Request, which the grid cannot answer. The message says what is wrong and lists the valid values,
 * so it can be shown to the caller (a browser gets it as HTTP 400, an MCP client as a tool error).
 */
final class InvalidDataGridRequestException extends BadRequestHttpException
{
}
