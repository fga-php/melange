<?php

declare(strict_types=1);

namespace Fga\Melange\Support;

use Fga\Exceptions\FgaException;
use Fga\Exceptions\MissingFunction;
use Fga\Exceptions\MissingTuplesView;
use Fga\Exceptions\QueryFailed;
use Fga\Exceptions\RelationNotExposed;
use Fga\Exceptions\ResolutionTooComplex;
use PDOException;

use function str_contains;

/**
 * Translate PostgreSQL SQLSTATE codes into FGA exceptions.
 */
final class ExceptionMapper
{
    public static function map(PDOException $exception, string $operation): FgaException
    {
        $state = SqlState::from($exception);
        $message = $exception->getMessage();

        return match ($state) {
            'M2002' => ResolutionTooComplex::atDepth($message),
            'M2003' => RelationNotExposed::fromMessage($message),
            '42883' => MissingFunction::named($operation, $exception),
            '42P01' => str_contains($message, 'melange_tuples')
                ? MissingTuplesView::create($exception)
                : QueryFailed::for($operation, $exception),
            default => QueryFailed::for($operation, $exception),
        };
    }
}
