<?php

declare(strict_types=1);

namespace Melange;

use Closure;
use Fga;
use InvalidArgumentException;
use Melange;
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
 */
final readonly class Checker implements Fga\Checker, Fga\AccessFilter
{
    private QueryExecutor $queries;

    private ContextualTuples $contextualTuples;

    public function __construct(
        PDO $pdo,
        private Config $config = new Config(),
    ) {
        $this->queries = new QueryExecutor($pdo);
        $this->contextualTuples = new ContextualTuples($this->queries, $config->databaseSchema);
    }

    #[NoDiscard]
    #[Override]
    public function check(
        Fga\ObjectRef $subject,
        string $relation,
        Fga\ObjectRef $object,
        array $contextualTuples = [],
    ): bool {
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
        Fga\ObjectRef $subject,
        string $relation,
        string $objectType,
        ?Fga\Page $page = null,
        array $contextualTuples = [],
    ): Fga\ListResult {
        if ($contextualTuples === []) {
            return $this->listObjectsWithoutContext($subject, $relation, $objectType, $page);
        }

        return $this->withContextualTuples($contextualTuples, fn(): Fga\ListResult => $this->listObjectsWithoutContext(
            $subject,
            $relation,
            $objectType,
            $page,
        ));
    }

    #[Override]
    public function listSubjects(
        Fga\ObjectRef $object,
        string $relation,
        string $subjectType,
        ?Fga\Page $page = null,
        array $contextualTuples = [],
    ): Fga\ListResult {
        if ($contextualTuples === []) {
            return $this->listSubjectsWithoutContext($object, $relation, $subjectType, $page);
        }

        return $this->withContextualTuples($contextualTuples, fn(): Fga\ListResult => $this->listSubjectsWithoutContext(
            $object,
            $relation,
            $subjectType,
            $page,
        ));
    }

    #[Override]
    public function explain(
        Fga\ObjectRef $subject,
        string $relation,
        Fga\ObjectRef $object,
        ?int $maxNodes = null,
    ): Fga\Trace {
        $row = $this->queries->fetchOne(
            sprintf('SELECT %s(?, ?, ?, ?, ?, ?)::text AS trace', $this->config->function('explain_permission')),
            [$subject->type, $subject->id, $relation, $object->type, $object->id, $maxNodes],
            'explain_permission',
        );

        return Melange\decode_trace($row['trace'] ?? null, 'explain_permission');
    }

    #[Override]
    public function expand(
        Fga\ObjectRef $object,
        string $relation,
        ?string $subjectType = null,
        ?int $maxLeaf = null,
    ): Fga\UsersetTree {
        $row = $this->queries->fetchOne(
            sprintf('SELECT %s(?, ?, ?, ?, ?)::text AS tree', $this->config->function('expand_permission')),
            [$object->type, $object->id, $relation, $subjectType, $maxLeaf],
            'expand_permission',
        );

        return Melange\decode_userset_tree($row['tree'] ?? null, 'expand_permission');
    }

    #[Override]
    public function accessSet(Fga\ObjectRef $subject, string $relation, string $objectType): Fga\AccessSet
    {
        $function = $this->config->accessibleFunction($objectType, $relation);

        if ($function !== null) {
            return new Fga\AccessSet(
                sprintf('SELECT object_id FROM %s(?, ?)', Melange\qualified_identifier(
                    $function,
                    $this->config->databaseSchema,
                )),
                [$subject->type, $subject->id],
            );
        }

        return new Fga\AccessSet(
            sprintf('SELECT object_id FROM %s(?, ?, ?, ?)', $this->config->function('accessible_objects')),
            [$subject->type, $subject->id, $relation, $objectType],
        );
    }

    private function checkWithoutContext(Fga\ObjectRef $subject, string $relation, Fga\ObjectRef $object): bool
    {
        $row = $this->queries->fetchOne(
            sprintf('SELECT %s(?, ?, ?, ?, ?) AS allowed', $this->config->function('check_permission')),
            [$subject->type, $subject->id, $relation, $object->type, $object->id],
            'check_permission',
        );

        return (int) ($row['allowed'] ?? 0) === 1;
    }

    /**
     * @param list<Fga\CheckRequest> $requests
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
            if (!$request instanceof Fga\CheckRequest) {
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
                Melange\postgres_array($subjectTypes),
                Melange\postgres_array($subjectIds),
                Melange\postgres_array($relations),
                Melange\postgres_array($objectTypes),
                Melange\postgres_array($objectIds),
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
        Fga\ObjectRef $subject,
        string $relation,
        string $objectType,
        ?Fga\Page $page,
    ): Fga\ListResult {
        $rows = $this->queries->select(
            sprintf(
                'SELECT object_id, next_cursor FROM %s(?, ?, ?, ?, ?, ?)',
                $this->config->function('list_accessible_objects'),
            ),
            [$subject->type, $subject->id, $relation, $objectType, $page?->limit, $page?->after],
            'list_accessible_objects',
        );

        return Melange\list_result($rows, 'object_id');
    }

    private function listSubjectsWithoutContext(
        Fga\ObjectRef $object,
        string $relation,
        string $subjectType,
        ?Fga\Page $page,
    ): Fga\ListResult {
        $rows = $this->queries->select(
            sprintf(
                'SELECT subject_id, next_cursor FROM %s(?, ?, ?, ?, ?, ?)',
                $this->config->function('list_accessible_subjects'),
            ),
            [$object->type, $object->id, $relation, $subjectType, $page?->limit, $page?->after],
            'list_accessible_subjects',
        );

        return Melange\list_result($rows, 'subject_id');
    }

    /**
     * @template T
     * @param list<Fga\ContextualTuple> $tuples
     * @param Closure(): T $callback
     * @return T
     */
    private function withContextualTuples(array $tuples, Closure $callback): mixed
    {
        return $this->contextualTuples->run($tuples, $callback);
    }
}
