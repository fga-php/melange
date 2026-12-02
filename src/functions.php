<?php

declare(strict_types=1);

namespace Melange;

use Fga;
use Melange;
use PDOException;
use Psl\Json;
use Psl\Type;
use RuntimeException;
use Throwable;

use function array_last;
use function array_map;
use function implode;
use function is_array;
use function is_string;
use function str_contains;
use function str_replace;

function quoted_identifier(string $identifier): string
{
    return '"' . str_replace('"', '""', $identifier) . '"';
}

function qualified_identifier(string $identifier, string $schema): string
{
    if ($schema === '') {
        return $identifier;
    }

    return Melange\quoted_identifier($schema) . '.' . Melange\quoted_identifier($identifier);
}

function quoted_literal(string $value): string
{
    $value = str_replace("'", "''", $value);

    if (str_contains($value, '\\')) {
        return " E'" . str_replace('\\', '\\\\', $value) . "'";
    }

    return "'" . $value . "'";
}

/**
 * @param list<string> $values
 */
function postgres_array(array $values): string
{
    $elements = array_map(
        static fn(string $value): string => '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $value) . '"',
        $values,
    );

    return '{' . implode(',', $elements) . '}';
}

function sql_state(PDOException $exception): string
{
    return (string) $exception->getCode();
}

function map_exception(PDOException $exception, string $operation): Fga\FgaException
{
    $state = Melange\sql_state($exception);
    $message = $exception->getMessage();

    return match ($state) {
        'M2002' => Fga\ResolutionTooComplex::atDepth($message),
        'M2003' => Fga\RelationNotExposed::fromMessage($message),
        '42883' => Fga\MissingFunction::named($operation, $exception),
        '42P01' => str_contains($message, 'melange_tuples')
            ? Fga\MissingTuplesView::create($exception)
            : Fga\QueryFailed::for($operation, $exception),
        default => Fga\QueryFailed::for($operation, $exception),
    };
}

/**
 * @return array<array-key, mixed>
 */
function decode_json(mixed $value, string $operation): array
{
    if (!is_string($value)) {
        throw Fga\QueryFailed::for(
            $operation,
            new RuntimeException('The authorization function returned invalid JSON.'),
        );
    }

    try {
        return Json\decode($value) |> Type\dict(Type\string(), Type\mixed())->assert(...);
    } catch (Throwable $exception) {
        throw Fga\QueryFailed::for($operation, $exception);
    }
}

function decode_trace(mixed $value, string $operation): Fga\Trace
{
    try {
        return Melange\decode_json($value, $operation) |> Fga\Trace::fromArray(...);
    } catch (Fga\FgaException $exception) {
        throw $exception;
    } catch (Throwable $exception) {
        throw Fga\QueryFailed::for($operation, $exception);
    }
}

function decode_userset_tree(mixed $value, string $operation): Fga\UsersetTree
{
    try {
        return Melange\decode_json($value, $operation) |> Fga\UsersetTree::fromArray(...);
    } catch (Fga\FgaException $exception) {
        throw $exception;
    } catch (Throwable $exception) {
        throw Fga\QueryFailed::for($operation, $exception);
    }
}

/**
 * @param list<array<string, mixed>> $rows
 */
function list_result(array $rows, string $idColumn): Fga\ListResult
{
    $ids = [];
    foreach ($rows as $row) {
        $id = $row[$idColumn] ?? null;
        if (is_string($id)) {
            $ids[] = $id;
        }
    }

    $last = array_last($rows);
    $nextCursor = is_array($last) && is_string($last['next_cursor'] ?? null) ? $last['next_cursor'] : null;

    return new Fga\ListResult($ids, $nextCursor);
}
