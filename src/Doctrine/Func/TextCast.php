<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Doctrine\Func;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\ORM\Query\AST\Functions\FunctionNode;
use Doctrine\ORM\Query\AST\Node;
use Doctrine\ORM\Query\Parser;
use Doctrine\ORM\Query\SqlWalker;
use Doctrine\ORM\Query\TokenType;

/**
 * DATAGRID_TEXT(expr) => CAST(expr AS text), v MySQL CAST(expr AS CHAR)
 *
 * PostgreSQL neumí `integer LIKE text`, proto je potřeba sloupec před LIKE přetypovat.
 *
 * @author Jakub Janata <jakubjanata@gmail.com>
 */
final class TextCast extends FunctionNode
{
    public const string NAME = 'DATAGRID_TEXT';

    private Node $expression;

    public function getSql(SqlWalker $sqlWalker): string
    {
        $type = $sqlWalker->getConnection()->getDatabasePlatform() instanceof AbstractMySQLPlatform ? 'CHAR' : 'text';

        return 'CAST(' . $this->expression->dispatch($sqlWalker) . " AS $type)";
    }

    public function parse(Parser $parser): void
    {
        $parser->match(TokenType::T_IDENTIFIER);
        $parser->match(TokenType::T_OPEN_PARENTHESIS);
        $this->expression = $parser->ArithmeticExpression();
        $parser->match(TokenType::T_CLOSE_PARENTHESIS);
    }
}
