<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Doctrine\Func;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\ORM\Query\AST\Functions\FunctionNode;
use Doctrine\ORM\Query\AST\Node;
use Doctrine\ORM\Query\Parser;
use Doctrine\ORM\Query\SqlWalker;
use Doctrine\ORM\Query\TokenType;

/**
 * DATAGRID_TEXT_SEARCH(expr) normalizes a column and a searched value for a case and accent insensitive LIKE:
 *
 * - PostgreSQL: LOWER(UNACCENT(CAST(expr AS text))), requires the "unaccent" extension
 * - MySQL / MariaDB: LOWER(CAST(expr AS CHAR)), accents are ignored by the default collations
 * - other platforms: LOWER(CAST(expr AS text))
 *
 * The cast is needed because PostgreSQL cannot compare a number with LIKE.
 *
 * @author Jakub Janata <jakubjanata@gmail.com>
 */
final class TextSearch extends FunctionNode
{
    public const string NAME = 'DATAGRID_TEXT_SEARCH';

    private Node $expression;

    public function getSql(SqlWalker $sqlWalker): string
    {
        $platform = $sqlWalker->getConnection()->getDatabasePlatform();
        $expression = $this->expression->dispatch($sqlWalker);

        return match (true) {
            $platform instanceof AbstractMySQLPlatform => "LOWER(CAST($expression AS CHAR))",
            $platform instanceof PostgreSQLPlatform => "LOWER(UNACCENT(CAST($expression AS text)))",
            default => "LOWER(CAST($expression AS text))",
        };
    }

    public function parse(Parser $parser): void
    {
        $parser->match(TokenType::T_IDENTIFIER);
        $parser->match(TokenType::T_OPEN_PARENTHESIS);
        $this->expression = $parser->ArithmeticExpression();
        $parser->match(TokenType::T_CLOSE_PARENTHESIS);
    }
}
