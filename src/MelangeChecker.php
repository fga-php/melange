<?php

declare(strict_types=1);

namespace Fga\Melange;

use Closure;
use Fga\Contracts\AccessFilter;
use Fga\Contracts\Checker;
use Fga\Data\AccessSet;
use Fga\Data\CheckRequest;
use Fga\Data\ContextualTuple;
use Fga\Data\ListResult;
use Fga\Data\ObjectRef;
use Fga\Data\Page;
use Fga\Data\Trace;
use Fga\Data\UsersetTree;
use Fga\Melange\Support\ContextualTuples;
use Fga\Melange\Support\Identifier;
use Fga\Melange\Support\JsonDecoder;
use Fga\Melange\Support\ListResultMapper;
use Fga\Melange\Support\PostgresArray;
use Fga\Melange\Support\QueryExecutor;
use InvalidArgumentException;
use PDO;

use function array_fill;
use function count;
use function sprintf;

/**
 * A Melange checker backed by a PDO PostgreSQL connection.
 *
 * Use the same PDO instance as the application's current transaction to make
 * checks see uncommitted rows.
 */
final readonly class MelangeChecker implements Checker, AccessFilter
{
    private QueryExecutor $queries;

    private ContextualTuples $contextualTuples;

    public function __construct(
        PDO $pdo,
        private MelangeConfig $config = new MelangeConfig(),
    ) {
        $this->queries = new QueryExecutor($pdo);
        $this->contextualTuples = new ContextualTuples($this->queries, $config->databaseSchema);
    }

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

    public function explain(ObjectRef $subject, string $relation, ObjectRef $object, ?int $maxNodes = null): Trace
    {
        $row = $this->queries->fetchOne(
            sprintf('SELECT %s(?, ?, ?, ?, ?, ?)::text AS trace', $this->config->function('explain_permission')),
            [$subject->type, $subject->id, $relation, $object->type, $object->id, $maxNodes],
            'explain_permission',
        );

        return Trace::fromArray(JsonDecoder::decode($row['trace'] ?? null, 'explain_permission'));
    }

    public function expand(
        ObjectRef $object,
        string $relation,
        ?string $subjectType = null,
        ?int $maxLeaf = null,
    ): UsersetTree {
        $row = $this->queries->fetchOne(
            sprintf('SELECT %s(?, ?, ?, ?, ?)::text AS tree', $this->config->function('expand_permission')),
            [$object->type, $object->id, $relation, $subjectType, $maxLeaf],
            'expand_permission',
        );

        return UsersetTree::fromArray(JsonDecoder::decode($row['tree'] ?? null, 'expand_permission'));
    }

    public function accessSet(ObjectRef $subject, string $relation, string $objectType): AccessSet
    {
        $function = $this->config->accessibleFunction($objectType, $relation);

        if ($function !== null) {
            return new AccessSet(
                sprintf('SELECT object_id FROM %s(?, ?)', Identifier::qualify(
                    $function,
                    $this->config->databaseSchema,
                )),
                [$subject->type, $subject->id],
            );
        }

        return new AccessSet(
            sprintf('SELECT object_id FROM %s(?, ?, ?, ?)', $this->config->function('accessible_objects')),
            [$subject->type, $subject->id, $relation, $objectType],
        );
    }

    private function checkWithoutContext(ObjectRef $subject, string $relation, ObjectRef $object): bool
    {
        $row = $this->queries->fetchOne(
            sprintf('SELECT %s(?, ?, ?, ?, ?) AS allowed', $this->config->function('check_permission')),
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
            sprintf(
                'SELECT idx, allowed FROM %s(?::text[], ?::text[], ?::text[], ?::text[], ?::text[]) ORDER BY idx',
                $this->config->function('check_permission_bulk'),
            ),
            [
                PostgresArray::literal($subjectTypes),
                PostgresArray::literal($subjectIds),
                PostgresArray::literal($relations),
                PostgresArray::literal($objectTypes),
                PostgresArray::literal($objectIds),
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
            sprintf(
                'SELECT object_id, next_cursor FROM %s(?, ?, ?, ?, ?, ?)',
                $this->config->function('list_accessible_objects'),
            ),
            [$subject->type, $subject->id, $relation, $objectType, $page?->limit, $page?->after],
            'list_accessible_objects',
        );

        return ListResultMapper::fromRows($rows, 'object_id');
    }

    private function listSubjectsWithoutContext(
        ObjectRef $object,
        string $relation,
        string $subjectType,
        ?Page $page,
    ): ListResult {
        $rows = $this->queries->select(
            sprintf(
                'SELECT subject_id, next_cursor FROM %s(?, ?, ?, ?, ?, ?)',
                $this->config->function('list_accessible_subjects'),
            ),
            [$object->type, $object->id, $relation, $subjectType, $page?->limit, $page?->after],
            'list_accessible_subjects',
        );

        return ListResultMapper::fromRows($rows, 'subject_id');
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
