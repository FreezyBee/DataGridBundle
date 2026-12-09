<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Http;

enum DataGridSortDir: string
{
    case ASC = 'asc';
    case DESC = 'desc';
}
