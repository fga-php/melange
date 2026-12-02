<?php

declare(strict_types=1);

namespace Melange\Internal;

use Fga;
use PDOException;
use Psl\Json;
use Psl\Type;
use RuntimeException;
use Throwable;

use function array_last;
use function is_array;
use function is_string;
use function str_contains;

/**
 * @internal
 */
function sql_state(PDOException $exception): string
{
    return (string) $exception->getCode();
}

/**
 * @internal
 */
function map_exception(PDOException $exception, string $operation): Fga\Exception\FgaException
{
    $state = namespace\sql_state($exception);
    $message = $exception->getMessage();

    return match ($state) {
        'M2002' => Fga\Exception\ResolutionTooComplex::atDepth($message),
        'M2003' => Fga\Exception\RelationNotExposed::fromMessage($message),
        '42883' => Fga\Exception\MissingFunction::named($operation, $exception),
        '42P01' => str_contains($message, 'melange_tuples')
            ? Fga\Exception\MissingTuplesView::create($exception)
            : Fga\Exception\QueryFailed::for($operation, $exception),
        default => Fga\Exception\QueryFailed::for($operation, $exception),
    };
}

/**
 * @internal
 *
 * @return array<array-key, mixed>
 */
function decode_json(mixed $value, string $operation): array
{
    if (!is_string($value)) {
        throw Fga\Exception\QueryFailed::for(
            $operation,
            new RuntimeException('The authorization function returned invalid JSON.'),
        );
    }

    try {
        return Json\decode($value) |> Type\dict(Type\string(), Type\mixed())->assert(...);
    } catch (Throwable $exception) {
        throw Fga\Exception\QueryFailed::for($operation, $exception);
    }
}

/**
 * @internal
 */
function decode_trace(mixed $value, string $operation): Fga\Trace\Trace
{
    try {
        return namespace\decode_json($value, $operation) |> Fga\Trace\from_array(...);
    } catch (Fga\Exception\FgaException $exception) {
        throw $exception;
    } catch (Throwable $exception) {
        throw Fga\Exception\QueryFailed::for($operation, $exception);
    }
}

/**
 * @internal
 */
function decode_userset_tree(mixed $value, string $operation): Fga\UsersetTree\UsersetTree
{
    try {
        return namespace\decode_json($value, $operation) |> Fga\UsersetTree\from_array(...);
    } catch (Fga\Exception\FgaException $exception) {
        throw $exception;
    } catch (Throwable $exception) {
        throw Fga\Exception\QueryFailed::for($operation, $exception);
    }
}

/**
 * @internal
 *
 * @param list<array<string, mixed>> $rows
 */
function list_result(array $rows, string $idColumn): Fga\ListResult\ListResult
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

    return Fga\ListResult\of($ids, $nextCursor);
}
