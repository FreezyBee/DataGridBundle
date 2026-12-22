<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\DataSource;

use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use FreezyBee\DataGridBundle\Column\Column;
use FreezyBee\DataGridBundle\Doctrine\Func\TextSearch;
use FreezyBee\DataGridBundle\Filter\DateRangeFilter;
use FreezyBee\DataGridBundle\Filter\NumberRangeFilter;
use FreezyBee\DataGridBundle\Filter\SelectEntityFilter;
use FreezyBee\DataGridBundle\Filter\SelectFilter;
use FreezyBee\DataGridBundle\Utils\DataGridMagicHelper;
use FreezyBee\DataGridBundle\Utils\StringParserHelper;

/**
 * @author Jakub Janata <jakubjanata@gmail.com>
 */
class DoctrineDataSource implements DataSourceInterface
{
    /** @var QueryBuilder */
    private $queryBuilder;

    /** @var bool */
    private $usePaginator;

    /** @var string */
    private $rootAlias;

    /** @var string */
    private $primaryKey = 'id';

    /** @var int */
    private $paramCounter = 0;

    /**
     * @param QueryBuilder $queryBuilder
     * @param bool $usePaginator
     */
    public function __construct(QueryBuilder $queryBuilder, bool $usePaginator = true)
    {
        $this->queryBuilder = $queryBuilder;
        $this->usePaginator = $usePaginator;
        $this->rootAlias = $this->queryBuilder->getRootAliases()[0];
    }

    public function getPrimaryKey(): string
    {
        return $this->primaryKey;
    }

    public function setPrimaryKey(string $primaryKey): void
    {
        $this->primaryKey = $primaryKey;
    }

    /**
     * {@inheritdoc}
     */
    public function getTotalCount(): int
    {
        return $this->countRows();
    }

    /**
     * {@inheritdoc}
     */
    public function getFilteredCount(): int
    {
        if ($this->usePaginator) {
            return (new Paginator($this->queryBuilder))->count();
        }

        return $this->countRows();
    }

    /**
     * {@inheritdoc}
     */
    public function applySort(Column $column, string $direction): void
    {
        $customOrder = $column->getCustomSortCallback();
        if ($customOrder !== null) {
            $customOrder($this->queryBuilder, $direction);
        } else {
            foreach ($column->getSortColumnNames() as $sortColumnName) {
                $this->queryBuilder->addOrderBy($this->resolveColumnPath($sortColumnName), $direction);
            }
        }
    }

    /**
     * {@inheritdoc}
     */
    public function applyFilter(Column $column, $value): void
    {
        if ($column->getCustomFilterCallback() !== null) {
            $column->getCustomFilterCallback()($this->queryBuilder, $value);
        } elseif ($column->getFilter()) {
            $filter = $column->getFilter();
            if ($filter instanceof SelectEntityFilter || $filter instanceof SelectFilter) {
                $this->queryBuilder
                    ->andWhere("{$this->rootAlias}.{$column->getFilterColumnNames()[0]} = ?$this->paramCounter")
                    ->setParameter($this->paramCounter++, $value);
            } elseif ($filter instanceof DateRangeFilter) {
                [$from, $to] = StringParserHelper::parseStringToDateArray($value);
                $whereName = "{$this->rootAlias}.{$column->getFilterColumnNames()[0]}";

                $fromParam = $this->paramCounter++;
                $toParam = $this->paramCounter++;

                $this->queryBuilder
                    ->andWhere("$whereName >= ?$fromParam AND $whereName <= ?$toParam")
                    ->setParameter($fromParam, $from)
                    ->setParameter($toParam, $to);
            } elseif ($filter instanceof NumberRangeFilter) {
                [$from, $to] = StringParserHelper::parseStringToNumberArray($value);
                $whereName = $this->resolveColumnPath($column->getFilterColumnNames()[0]);

                $fromParam = $this->paramCounter++;
                $toParam = $this->paramCounter++;

                $this->queryBuilder
                    ->andWhere("$whereName >= ?$fromParam AND $whereName <= ?$toParam")
                    ->setParameter($fromParam, $from)
                    ->setParameter($toParam, $to);
            }
        } else {
            // case and accent insensitive, the same normalization is applied to the column and to the value
            $search = TextSearch::NAME;
            $whereQuery = [];
            foreach ($column->getFilterColumnNames() as $filterColumnName) {
                $columnPath = $this->resolveColumnPath($filterColumnName);
                $whereQuery[] = "$search($columnPath) LIKE $search(?$this->paramCounter) ESCAPE '!'";
            }

            $this->queryBuilder
                ->andWhere(implode(' OR ', $whereQuery))
                // % and _ typed by the user are plain characters, not wildcards
                ->setParameter($this->paramCounter++, '%' . self::escapeLike((string) $value) . '%');
        }
    }

    /**
     * {@inheritdoc}
     */
    public function applyLimitAndOffset(int $limit, int $offset): void
    {
        $this->queryBuilder
            ->setFirstResult($offset)
            ->setMaxResults($limit);
    }

    /**
     * {@inheritdoc}
     */
    public function getData(): array
    {
        $queryBuilder = $this->withPrimaryKeySort();

        if ($this->usePaginator) {
            return iterator_to_array(new Paginator($queryBuilder));
        }

        return $queryBuilder->getQuery()->getResult();
    }

    /**
     * The primary key is the last ORDER BY, so rows with equal values of the sorted column
     * (and grids without any sort) keep a stable order between pages.
     */
    private function withPrimaryKeySort(): QueryBuilder
    {
        $queryBuilder = clone $this->queryBuilder;
        $path = "$this->rootAlias.$this->primaryKey";
        $metadata = $queryBuilder->getEntityManager()->getClassMetadata($queryBuilder->getRootEntities()[0]);

        if ($metadata->hasAssociation($this->primaryKey)) {
            // Paginator cannot build its limit subquery with an association in ORDER BY
            $queryBuilder->addSelect("IDENTITY($path) AS HIDDEN datagrid_primary_key");
            $path = 'datagrid_primary_key';
        }

        return $queryBuilder->addOrderBy($path, 'ASC');
    }

    /**
     * Without ORDER BY (the sort of the grid, or one its query builder came with): PostgreSQL rejects it
     * in an aggregate query without GROUP BY
     */
    private function countRows(): int
    {
        return (int) (clone $this->queryBuilder)
            ->select("COUNT ($this->rootAlias.$this->primaryKey)")
            ->resetDQLPart('orderBy')
            ->getQuery()
            ->getSingleScalarResult();
    }

    private static function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }

    /**
     * @param string $columnPath
     * @return string
     */
    private function resolveColumnPath(string $columnPath): string
    {
        if (strpos($columnPath, '.') === false) {
            return "$this->rootAlias.{$columnPath}";
        }

        // add to join
        [$entity] = explode('.', $columnPath);
        DataGridMagicHelper::trySafelyApplyJoin($this->queryBuilder, "$this->rootAlias.$entity");

        return $columnPath;
    }
}
