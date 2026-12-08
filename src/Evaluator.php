<?php

declare(strict_types=1);

namespace Melange;

use Closure;
use Fga;
use Fga\Access\AccessSet;
use Fga\Action\Action;
use Fga\Evaluation\Decision;
use Fga\Evaluation\Evaluation;
use Fga\Evaluation\EvaluationRequest;
use Fga\Evaluation\EvaluationsRequest;
use Fga\Evaluation\EvaluationsResult;
use Fga\Evaluation\EvaluationsSemantic;
use Fga\Expand\ExpandRequest;
use Fga\Options\RequestOptions;
use Fga\Resource\ResourceType;
use Fga\Search\ResourceSearchRequest;
use Fga\Search\ResourceSearchResult;
use Fga\Search\SubjectSearchRequest;
use Fga\Search\SubjectSearchResult;
use Fga\Subject\Subject;
use Fga\Trace\Trace;
use Fga\UsersetTree\UsersetTree;
use InvalidArgumentException;
use NoDiscard;
use Override;
use PDO;

use function array_fill;
use function count;
use function sprintf;

/**
 * A Melange evaluator backed by a PDO PostgreSQL connection.
 *
 * Use the same PDO instance as the application's current transaction to make
 * checks see uncommitted rows.
 *
 * @api
 */
final readonly class Evaluator implements
    Fga\Evaluator,
    Fga\SubjectSearcher,
    Fga\ResourceSearcher,
    Fga\Explainer,
    Fga\Expander,
    Fga\AccessFilter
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
    public function evaluate(EvaluationRequest $request): Decision
    {
        Internal\RequestGuard::assertOptions($request->options);
        Internal\RequestGuard::assertEvaluation($request->evaluation);

        $allowed = $request->options->contextualTuples === []
            ? $this->checkWithoutContext($request->evaluation)
            : $this->withContextualTuples(
                $request->options->contextualTuples,
                fn(): bool => $this->checkWithoutContext($request->evaluation),
            );

        return new Decision($allowed);
    }

    #[NoDiscard]
    #[Override]
    public function evaluateAll(EvaluationsRequest $request): EvaluationsResult
    {
        Internal\RequestGuard::assertOptions($request->options);
        Internal\RequestGuard::assertEvaluations($request->evaluations);

        if ($request->evaluations === []) {
            return new EvaluationsResult([]);
        }

        $allowed = $request->options->contextualTuples === []
            ? $this->checkBulkWithoutContext($request->evaluations)
            : $this->withContextualTuples(
                $request->options->contextualTuples,
                fn(): array => $this->checkBulkWithoutContext($request->evaluations),
            );

        $decisions = [];
        foreach ($allowed as $result) {
            $decisions[] = new Decision($result);

            if ($request->semantic === EvaluationsSemantic::DenyOnFirstDeny && !$result) {
                break;
            }

            if ($request->semantic === EvaluationsSemantic::PermitOnFirstPermit && $result) {
                break;
            }
        }

        return new EvaluationsResult($decisions);
    }

    #[Override]
    public function searchResources(ResourceSearchRequest $request): ResourceSearchResult
    {
        Internal\RequestGuard::assertOptions($request->options);
        Internal\RequestGuard::assertNoContext($request->context);
        Internal\RequestGuard::assertNoProperties([
            $request->subject->properties,
            $request->action->properties,
            $request->resource->properties,
        ]);

        $rows = $request->options->contextualTuples === []
            ? $this->listResourcesWithoutContext($request)
            : $this->withContextualTuples(
                $request->options->contextualTuples,
                fn(): array => $this->listResourcesWithoutContext($request),
            );

        return Internal\SearchResults::resources($rows, $request->resource->type);
    }

    #[Override]
    public function searchSubjects(SubjectSearchRequest $request): SubjectSearchResult
    {
        Internal\RequestGuard::assertOptions($request->options);
        Internal\RequestGuard::assertNoContext($request->context);
        Internal\RequestGuard::assertNoProperties([
            $request->subject->properties,
            $request->action->properties,
            $request->resource->properties,
        ]);

        $rows = $request->options->contextualTuples === []
            ? $this->listSubjectsWithoutContext($request)
            : $this->withContextualTuples(
                $request->options->contextualTuples,
                fn(): array => $this->listSubjectsWithoutContext($request),
            );

        return Internal\SearchResults::subjects($rows, $request->subject->type);
    }

    #[NoDiscard]
    #[Override]
    public function explain(EvaluationRequest $request, ?int $maxNodes = null): Trace
    {
        Internal\RequestGuard::assertOptionsWithoutContextualTuples($request->options);
        Internal\RequestGuard::assertEvaluation($request->evaluation);

        $evaluation = $request->evaluation;

        $row = $this->queries->fetchOne(
            sprintf('SELECT %s(?, ?, ?, ?, ?, ?)::text AS trace', Config\function_name(
                $this->config,
                'explain_permission',
            )),
            [
                $evaluation->subject->type,
                $evaluation->subject->id,
                $evaluation->action->name,
                $evaluation->resource->type,
                $evaluation->resource->id,
                $maxNodes,
            ],
            'explain_permission',
        );

        return Internal\decode_trace($row['trace'] ?? null, 'explain_permission');
    }

    #[NoDiscard]
    #[Override]
    public function expand(ExpandRequest $request): UsersetTree
    {
        Internal\RequestGuard::assertOptionsWithoutContextualTuples($request->options);

        $row = $this->queries->fetchOne(
            sprintf('SELECT %s(?, ?, ?, ?, ?)::text AS tree', Config\function_name($this->config, 'expand_permission')),
            [
                $request->resource->type,
                $request->resource->id,
                $request->action->name,
                $request->subjectType,
                $request->maxLeaf,
            ],
            'expand_permission',
        );

        return Internal\decode_userset_tree($row['tree'] ?? null, 'expand_permission');
    }

    #[Override]
    public function accessSet(
        Subject $subject,
        Action $action,
        ResourceType $resourceType,
        RequestOptions $options = new RequestOptions(),
    ): AccessSet {
        Internal\RequestGuard::assertOptionsWithoutContextualTuples($options);

        $function = Config\accessible_function($this->config, $resourceType->type, $action->name);

        if ($function !== null && $function !== '') {
            return Fga\Access\set(
                sprintf('SELECT object_id FROM %s(?, ?)', Internal\Sql\qualified_identifier(
                    $function,
                    $this->config->databaseSchema,
                )),
                [$subject->type, $subject->id],
            );
        }

        return Fga\Access\set(
            sprintf('SELECT object_id FROM %s(?, ?, ?, ?)', Config\function_name($this->config, 'accessible_objects')),
            [$subject->type, $subject->id, $action->name, $resourceType->type],
        );
    }

    private function checkWithoutContext(Evaluation $evaluation): bool
    {
        $row = $this->queries->fetchOne(
            sprintf('SELECT %s(?, ?, ?, ?, ?) AS allowed', Config\function_name($this->config, 'check_permission')),
            [
                $evaluation->subject->type,
                $evaluation->subject->id,
                $evaluation->action->name,
                $evaluation->resource->type,
                $evaluation->resource->id,
            ],
            'check_permission',
        );

        return (int) ($row['allowed'] ?? 0) === 1;
    }

    /**
     * @param list<Evaluation> $evaluations
     * @return list<bool>
     */
    private function checkBulkWithoutContext(array $evaluations): array
    {
        $subjectTypes = [];
        $subjectIds = [];
        $relations = [];
        $objectTypes = [];
        $objectIds = [];

        foreach ($evaluations as $index => $evaluation) {
            if (!$evaluation instanceof Evaluation) {
                throw new InvalidArgumentException(sprintf('Bulk evaluation %d must be an Evaluation.', $index));
            }

            $subjectTypes[] = $evaluation->subject->type;
            $subjectIds[] = $evaluation->subject->id;
            $relations[] = $evaluation->action->name;
            $objectTypes[] = $evaluation->resource->type;
            $objectIds[] = $evaluation->resource->id;
        }

        $rows = $this->queries->select(
            sprintf('SELECT idx, allowed FROM %s(?::text[], ?::text[], ?::text[], ?::text[], ?::text[]) ORDER BY idx', Config\function_name(
                $this->config,
                'check_permission_bulk',
            )),
            [
                Internal\Sql\postgres_array($subjectTypes),
                Internal\Sql\postgres_array($subjectIds),
                Internal\Sql\postgres_array($relations),
                Internal\Sql\postgres_array($objectTypes),
                Internal\Sql\postgres_array($objectIds),
            ],
            'check_permission_bulk',
        );

        $results = array_fill(0, count($evaluations), false);
        foreach ($rows as $row) {
            $index = (int) ($row['idx'] ?? 0) - 1;
            $results[$index] = (int) ($row['allowed'] ?? 0) === 1;
        }

        return $results;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function listResourcesWithoutContext(ResourceSearchRequest $request): array
    {
        return $this->queries->select(
            sprintf('SELECT object_id, next_cursor FROM %s(?, ?, ?, ?, ?, ?)', Config\function_name(
                $this->config,
                'list_accessible_objects',
            )),
            [
                $request->subject->type,
                $request->subject->id,
                $request->action->name,
                $request->resource->type,
                $request->page?->limit,
                $request->page?->cursor,
            ],
            'list_accessible_objects',
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function listSubjectsWithoutContext(SubjectSearchRequest $request): array
    {
        return $this->queries->select(
            sprintf('SELECT subject_id, next_cursor FROM %s(?, ?, ?, ?, ?, ?)', Config\function_name(
                $this->config,
                'list_accessible_subjects',
            )),
            [
                $request->resource->type,
                $request->resource->id,
                $request->action->name,
                $request->subject->type,
                $request->page?->limit,
                $request->page?->cursor,
            ],
            'list_accessible_subjects',
        );
    }

    /**
     * @template T
     * @param list<Fga\Options\ContextualTuple> $tuples
     * @param Closure(): T $callback
     * @return T
     */
    private function withContextualTuples(array $tuples, Closure $callback): mixed
    {
        return $this->contextualTuples->run($tuples, $callback);
    }
}
