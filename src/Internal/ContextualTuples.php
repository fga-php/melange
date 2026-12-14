<?php

declare(strict_types=1);

namespace Melange\Internal;

use Closure;
use Fga;
use Fga\Exception\InvalidContextualTuple;
use Fga\Exception\MissingTuplesView;
use Fga\Exception\UnsupportedOperation;
use Fga\Options\ContextualTuple;
use Melange;

use function implode;
use function sprintf;
use function str_contains;

/**
 * Manage the temporary melange_tuples view used for contextual tuples.
 *
 * @internal
 */
final class ContextualTuples
{
    private bool $active = false;

    public function __construct(
        private readonly QueryExecutor $queries,
        private readonly string $databaseSchema,
    ) {}

    /**
     * @template T
     * @param list<ContextualTuple> $tuples
     * @param Closure(): T $callback
     * @return T
     */
    public function run(array $tuples, Closure $callback): mixed
    {
        if ($this->active) {
            throw UnsupportedOperation::create('Contextual tuples', 'nested contextual tuple calls are not supported.');
        }

        $this->validate($tuples);

        try {
            $this->createView($tuples);

            return $callback();
        } finally {
            $this->dropView();
        }
    }

    /**
     * @param list<ContextualTuple> $tuples
     */
    private function validate(array $tuples): void
    {
        foreach ($tuples as $index => $tuple) {
            if (!$tuple instanceof ContextualTuple) {
                throw InvalidContextualTuple::atIndex($index, 'expected a ContextualTuple.');
            }

            if (str_contains($tuple->subject->id, '#') && Fga\Subject\userset_relation($tuple->subject) === null) {
                throw InvalidContextualTuple::atIndex($index, 'the userset subject relation is missing.');
            }
        }
    }

    /**
     * @param list<ContextualTuple> $tuples
     */
    private function createView(array $tuples): void
    {
        $values = [];

        foreach ($tuples as $tuple) {
            $values[] = sprintf(
                '(%s::text, %s::text, %s::text, %s::text, %s::text)',
                Melange\Internal\Sql\quoted_literal($tuple->subject->type),
                Melange\Internal\Sql\quoted_literal($tuple->subject->id),
                Melange\Internal\Sql\quoted_literal($tuple->action->name),
                Melange\Internal\Sql\quoted_literal($tuple->resource->type),
                Melange\Internal\Sql\quoted_literal($tuple->resource->id),
            );
        }

        $this->queries->exec(
            sprintf(
                'CREATE OR REPLACE TEMP VIEW melange_tuples AS
                SELECT subject_type, subject_id, relation, object_type, object_id
                FROM %s.melange_tuples
                UNION ALL
                SELECT subject_type, subject_id, relation, object_type, object_id
                FROM (VALUES %s) AS ctx(subject_type, subject_id, relation, object_type, object_id)',
                Melange\Internal\Sql\quoted_identifier($this->schema()),
                implode(', ', $values),
            ),
            'contextual_tuples',
        );

        $this->queries->exec('DISCARD PLANS', 'contextual_tuples');
        $this->active = true;
    }

    private function dropView(): void
    {
        try {
            $this->queries->exec('DROP VIEW IF EXISTS pg_temp.melange_tuples', 'drop_contextual_tuples');
        } finally {
            $this->active = false;
        }
    }

    private function schema(): string
    {
        if ($this->databaseSchema !== '') {
            return $this->databaseSchema;
        }

        $rows = $this->queries->select('SELECT n.nspname AS schema
            FROM pg_catalog.pg_class c
            JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace
            WHERE c.relname = \'melange_tuples\'
              AND c.relkind IN (\'r\', \'v\', \'m\')
              AND c.relpersistence <> \'t\'
              AND n.nspname = ANY(pg_catalog.current_schemas(true))
            ORDER BY pg_catalog.array_position(pg_catalog.current_schemas(true), n.nspname)
            LIMIT 1', [], 'lookup_tuples_schema');

        if ($rows === []) {
            throw MissingTuplesView::create();
        }

        return (string) ($rows[0]['schema'] ?? '');
    }
}
