<?php

declare(strict_types=1);

namespace Melange;

use Closure;
use Fga;
use Melange;

use function implode;
use function sprintf;

/**
 * Manage the temporary melange_tuples view used for contextual tuples.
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
     * @param list<Fga\ContextualTuple> $tuples
     * @param Closure(): T $callback
     * @return T
     */
    public function run(array $tuples, Closure $callback): mixed
    {
        if ($this->active) {
            throw Fga\UnsupportedOperation::create(
                'Contextual tuples',
                'nested contextual tuple calls are not supported.',
            );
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
     * @param list<Fga\ContextualTuple> $tuples
     */
    private function validate(array $tuples): void
    {
        foreach ($tuples as $index => $tuple) {
            if (!$tuple instanceof Fga\ContextualTuple) {
                throw Fga\InvalidContextualTuple::atIndex($index, 'expected a ContextualTuple.');
            }

            if ($tuple->subject->usersetRelation() === '') {
                throw Fga\InvalidContextualTuple::atIndex($index, 'the userset subject relation is missing.');
            }
        }
    }

    /**
     * @param list<Fga\ContextualTuple> $tuples
     */
    private function createView(array $tuples): void
    {
        $values = [];

        foreach ($tuples as $tuple) {
            $values[] = sprintf(
                '(%s::text, %s::text, %s::text, %s::text, %s::text)',
                Melange\quoted_literal($tuple->subject->type),
                Melange\quoted_literal($tuple->subject->id),
                Melange\quoted_literal($tuple->relation),
                Melange\quoted_literal($tuple->object->type),
                Melange\quoted_literal($tuple->object->id),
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
                Melange\quoted_identifier($this->schema()),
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
            throw Fga\MissingTuplesView::create();
        }

        return (string) ($rows[0]['schema'] ?? '');
    }
}
