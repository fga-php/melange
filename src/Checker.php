<?php

declare(strict_types=1);

namespace Melange;

use Closure;
use Fga;
use Fga\Access\AccessSet;
use Fga\Check\CheckRequest;
use Fga\Check\ContextualTuple;
use Fga\ListResult\ListResult;
use Fga\ObjectRef\ObjectRef;
use Fga\Page\Page;
use Fga\Trace\Trace;
use Fga\UsersetTree\UsersetTree;
use InvalidArgumentException;
use Melange\Internal\Sql;
use NoDiscard;
use Override;
use PDO;

use function array_fill;
use function count;
use function sprintf;

/**
 * A Melange checker backed by a PDO PostgreSQL connection.
 *
 * Use the same PDO instance as the application's current transaction to make
 * checks see uncommitted rows.
 *
 * @api
 */
final readonly class Checker implements Fga\Checker, Fga\AccessFilter
{
    private Internal\QueryExecutor $queries;

    private Internal\ContextualTuples $contextualTuples;

    public function __construct(
        PDO $pdo,
        private Config\Config $config = new Config\Config(),
    ) {
        $this->queries = new Internal\QueryExecutor($pdo);
        $this->contextualTuples = new Internal\ContextualTuples($this->queries, $config->databaseSchema);
    }

    #[NoDiscard]
    #[Override]
    public function check(ObjectRef $subject, string $relation, ObjectRef $object, array $contextualTuples = []): bool
    {
        if ($contextualTuples === []) {
            return $this->checkWithoutContext($subject, $relation, $object);
        }

        return $this->withContextualTuples($contextualTuples, fn(): bool => $this->checkWithoutContext(
            $subject,
            $relation,
            $object,
        ));
    }

    #[NoDiscard]
    #[Override]
    public function checkBulk(array $requests, array $contextualTuples = []): array
    {
        if ($requests === []) {
            return [];
        }

        if ($contextualTuples === []) {
            return $this->checkBulkWithoutContext($requests);
        }

        return $this->withContextualTuples($contextualTuples, fn(): array => $this->checkBulkWithoutContext($requests));
    }

    #[Override]
    public function listObjects(
        ObjectRef $subject,
        string $relation,
        string $objectType,
        ?Page $page = null,
        array $contextualTuples = [],
    ): ListResult {
        if ($contextualTuples === []) {
            return $this->listObjectsWithoutContext($subject, $relation, $objectType, $page);
        }

        return $this->withContextualTuples($contextualTuples, fn(): ListResult => $this->listObjectsWithoutContext(
            $subject,
            $relation,
            $objectType,
            $page,
        ));
    }

    #[Override]
    public function listSubjects(
        ObjectRef $object,
        string $relation,
        string $subjectType,
        ?Page $page = null,
        array $contextualTuples = [],
    ): ListResult {
        if ($contextualTuples === []) {
            return $this->listSubjectsWithoutContext($object, $relation, $subjectType, $page);
        }

        return $this->withContextualTuples($contextualTuples, fn(): ListResult => $this->listSubjectsWithoutContext(
            $object,
            $relation,
            $subjectType,
            $page,
        ));
    }

    #[Override]
    public function explain(ObjectRef $subject, string $relation, ObjectRef $object, ?int $maxNodes = null): Trace
    {
        $row = $this->queries->fetchOne(
            sprintf('SELECT %s(?, ?, ?, ?, ?, ?)::text AS trace', Config\function_name(
                $this->config,
                'explain_permission',
            )),
            [$subject->type, $subject->id, $relation, $object->type, $object->id, $maxNodes],
            'explain_permission',
        );

        return Internal\decode_trace($row['trace'] ?? null, 'explain_permission');
    }

    #[Override]
    public function expand(
        ObjectRef $object,
        string $relation,
        ?string $subjectType = null,
        ?int $maxLeaf = null,
    ): UsersetTree {
        $row = $this->queries->fetchOne(
            sprintf('SELECT %s(?, ?, ?, ?, ?)::text AS tree', Config\function_name($this->config, 'expand_permission')),
            [$object->type, $object->id, $relation, $subjectType, $maxLeaf],
            'expand_permission',
        );

        return Internal\decode_userset_tree($row['tree'] ?? null, 'expand_permission');
    }

    #[Override]
    public function accessSet(ObjectRef $subject, string $relation, string $objectType): AccessSet
    {
        $function = Config\accessible_function($this->config, $objectType, $relation);

        if ($function !== null) {
            return new AccessSet(
                sprintf('SELECT object_id FROM %s(?, ?)', Sql\qualified_identifier(
                    $function,
                    $this->config->databaseSchema,
                )),
                [$subject->type, $subject->id],
            );
        }

        return new AccessSet(
            sprintf('SELECT object_id FROM %s(?, ?, ?, ?)', Config\function_name($this->config, 'accessible_objects')),
            [$subject->type, $subject->id, $relation, $objectType],
        );
    }

    private function checkWithoutContext(ObjectRef $subject, string $relation, ObjectRef $object): bool
    {
        $row = $this->queries->fetchOne(
            sprintf('SELECT %s(?, ?, ?, ?, ?) AS allowed', Config\function_name($this->config, 'check_permission')),
            [$subject->type, $subject->id, $relation, $object->type, $object->id],
            'check_permission',
        );

        return (int) ($row['allowed'] ?? 0) === 1;
    }

    /**
     * @param list<CheckRequest> $requests
     * @return array<int, bool>
     */
    private function checkBulkWithoutContext(array $requests): array
    {
        $subjectTypes = [];
        $subjectIds = [];
        $relations = [];
        $objectTypes = [];
        $objectIds = [];

        foreach ($requests as $index => $request) {
            if (!$request instanceof CheckRequest) {
                throw new InvalidArgumentException(sprintf('Bulk check request %d must be a CheckRequest.', $index));
            }

            $subjectTypes[] = $request->subject->type;
            $subjectIds[] = $request->subject->id;
            $relations[] = $request->relation;
            $objectTypes[] = $request->object->type;
            $objectIds[] = $request->object->id;
        }

        $rows = $this->queries->select(
            sprintf('SELECT idx, allowed FROM %s(?::text[], ?::text[], ?::text[], ?::text[], ?::text[]) ORDER BY idx', Config\function_name(
                $this->config,
                'check_permission_bulk',
            )),
            [
                Sql\postgres_array($subjectTypes),
                Sql\postgres_array($subjectIds),
                Sql\postgres_array($relations),
                Sql\postgres_array($objectTypes),
                Sql\postgres_array($objectIds),
            ],
            'check_permission_bulk',
        );

        $results = array_fill(0, count($requests), false);
        foreach ($rows as $row) {
            $index = (int) ($row['idx'] ?? 0) - 1;
            $results[$index] = (int) ($row['allowed'] ?? 0) === 1;
        }

        return $results;
    }

    private function listObjectsWithoutContext(
        ObjectRef $subject,
        string $relation,
        string $objectType,
        ?Page $page,
    ): ListResult {
        $rows = $this->queries->select(
            sprintf('SELECT object_id, next_cursor FROM %s(?, ?, ?, ?, ?, ?)', Config\function_name(
                $this->config,
                'list_accessible_objects',
            )),
            [$subject->type, $subject->id, $relation, $objectType, $page?->limit, $page?->after],
            'list_accessible_objects',
        );

        return Internal\list_result($rows, 'object_id');
    }

    private function listSubjectsWithoutContext(
        ObjectRef $object,
        string $relation,
        string $subjectType,
        ?Page $page,
    ): ListResult {
        $rows = $this->queries->select(
            sprintf('SELECT subject_id, next_cursor FROM %s(?, ?, ?, ?, ?, ?)', Config\function_name(
                $this->config,
                'list_accessible_subjects',
            )),
            [$object->type, $object->id, $relation, $subjectType, $page?->limit, $page?->after],
            'list_accessible_subjects',
        );

        return Internal\list_result($rows, 'subject_id');
    }

    /**
     * @template T
     * @param list<ContextualTuple> $tuples
     * @param Closure(): T $callback
     * @return T
     */
    private function withContextualTuples(array $tuples, Closure $callback): mixed
    {
        return $this->contextualTuples->run($tuples, $callback);
    }
}
