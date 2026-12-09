<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Tests\App;

use Doctrine\DBAL\Connection;

/**
 * Connection for tests of generated SQL on platforms without a running database server:
 * quoting a string literal is the only thing, which makes Doctrine connect while it builds SQL.
 */
final class OfflineConnection extends Connection
{
    public function quote(string $value): string
    {
        return "'" . str_replace("'", "''", $value) . "'";
    }
}
