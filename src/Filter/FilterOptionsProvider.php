<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Filter;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use FreezyBee\DataGridBundle\Utils\ContentNormalizer;
use LogicException;

/**
 * Options of the filters with a closed list of values, shared by the rendered grid and its schema.
 */
final readonly class FilterOptionsProvider
{
    /**
     * Doctrine is needed only by the entity filter
     */
    public function __construct(
        private ?EntityManagerInterface $entityManager = null,
    ) {
    }

    /**
     * All options of a filter. An entity filter loads them from the database, which is meant for the select
     * of the rendered grid; use hasOption() to check a value.
     *
     * @return list<array{value: string, label: string}>|null null for a filter without options
     */
    public function getOptions(?Filter $filter): ?array
    {
        if ($filter instanceof SelectEntityFilter) {
            return $this->getEntityOptions($filter);
        }

        if (!$filter instanceof SelectFilter) {
            return null;
        }

        $options = [];
        foreach ($filter->getOptions() as $label => $value) {
            $options[] = self::createOption($value, $label);
        }

        return $options;
    }

    /**
     * Whether the value is one of the options (true for a filter without options). An entity is looked up
     * by its id, the options are not loaded.
     */
    public function hasOption(Filter $filter, string $value): bool
    {
        if (!$filter instanceof SelectEntityFilter) {
            $options = $this->getOptions($filter);

            return $options === null || in_array($value, array_column($options, 'value'), true);
        }

        $idField = $this->getIdField($filter);
        $id = $this->parseId($filter, $idField, $value);
        if ($id === null) {
            return false;
        }

        // an existence check instead of a count: the callback may group the query; its order is not needed
        // (and PostgreSQL refuses to order by a column, which is not selected, in some queries)
        $qb = $this->createEntityQueryBuilder($filter, 'i')
            ->select("i.$idField")
            ->resetDQLPart('orderBy')
            ->andWhere("i.$idField = :datagridOptionId")
            ->setParameter('datagridOptionId', $id);

        return $qb->getQuery()->setMaxResults(1)->getScalarResult() !== [];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function getEntityOptions(SelectEntityFilter $filter): array
    {
        $labelOrCallback = $filter->getLabelOrCallback();
        $idField = $this->getIdField($filter);
        $options = [];

        if (is_string($labelOrCallback)) {
            // rows are read by position (id as the key, label as the first column), so the callback may replace
            // the select, e.g. by a distinct one
            $qb = $this->createEntityQueryBuilder($filter, "i.$labelOrCallback, i.$idField")
                ->indexBy('i', "i.$idField");

            foreach ($qb->getQuery()->getArrayResult() as $id => $row) {
                $options[] = self::createOption($id, is_array($row) ? array_first($row) : $row);
            }

            return $options;
        }

        $metadata = $this->getEntityManager()->getClassMetadata($filter->getEntityClassName());
        foreach ($this->createEntityQueryBuilder($filter, 'i')->getQuery()->getResult() as $row) {
            if ($row instanceof ($filter->getEntityClassName())) {
                $options[] = self::createOption($metadata->getIdentifierValues($row)[$idField], $labelOrCallback($row));
            }
        }

        return $options;
    }

    /**
     * The select is set before the callback of the filter is called, so the callback can replace it.
     */
    private function createEntityQueryBuilder(SelectEntityFilter $filter, string $select): QueryBuilder
    {
        $qb = $this->getEntityManager()->createQueryBuilder()
            ->select($select)
            ->from($filter->getEntityClassName(), 'i');

        $filter->getFilterCallback()?->__invoke($qb);

        return $qb;
    }

    private function getIdField(SelectEntityFilter $filter): string
    {
        $metadata = $this->getEntityManager()->getClassMetadata($filter->getEntityClassName());

        if ($metadata->isIdentifierComposite || $metadata->containsForeignIdentifier) {
            throw new LogicException(sprintf(
                'The entity filter needs an entity with one identifier field, which is not an association (%s).',
                $filter->getEntityClassName(),
            ));
        }

        return $metadata->getSingleIdentifierFieldName();
    }

    /**
     * The value as the id for the query, null when it cannot be an id of the entity: such a value would end
     * as a database error (number out of range, malformed uuid) instead of "not found".
     * Identifiers of other types than integers and uuids are passed as they are.
     */
    private function parseId(SelectEntityFilter $filter, string $idField, string $value): int|string|null
    {
        $type = $this->getEntityManager()->getClassMetadata($filter->getEntityClassName())->getTypeOfField($idField);

        $max = match ($type) {
            'smallint' => 32_767,
            'integer' => 2_147_483_647,
            'bigint' => PHP_INT_MAX,
            default => null,
        };

        if ($max !== null) {
            // the round trip refuses leading zeros and numbers over PHP_INT_MAX
            return ctype_digit($value) && (string) (int) $value === $value && (int) $value <= $max
                ? (int) $value
                : null;
        }

        if (in_array($type, ['guid', 'uuid'], true)) {
            return preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i', $value) === 1 ? $value : null;
        }

        return $value;
    }

    private function getEntityManager(): EntityManagerInterface
    {
        return $this->entityManager ?? throw new LogicException('The entity filter needs Doctrine ORM.');
    }

    /**
     * @return array{value: string, label: string}
     */
    private static function createOption(mixed $value, mixed $label): array
    {
        $value = ContentNormalizer::normalize($value);
        $label = ContentNormalizer::normalize($label);

        return [
            // the same values, which the filter gets from a typed request (see DataGridRequest)
            'value' => match (true) {
                is_bool($value) => $value ? '1' : '0',
                is_array($value) => '',
                default => (string) $value,
            },
            'label' => is_array($label) ? '' : (string) $label,
        ];
    }
}
