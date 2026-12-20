<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Tests\App;

use Doctrine\DBAL\Cache\ArrayResult;
use Doctrine\DBAL\Cache\QueryCacheProfile;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Result;

/**
 * Connection for tests of generated SQL on platforms without a running database server:
 * quoting a string literal is the only thing, which makes Doctrine connect while it builds SQL.
 * Executed queries are recorded and return no rows.
 */
final class OfflineConnection extends Connection
{
    /** @var list<string> */
    public array $queries = [];

    public function executeQuery(
        string $sql,
        array $params = [],
        array $types = [],
        ?QueryCacheProfile $qcp = null,
    ): Result {
        $this->queries[] = $sql;

        return new Result(new ArrayResult([], []), $this);
    }

    public function quote(string $value): string
    {
        return "'" . str_replace("'", "''", $value) . "'";
    }
}
