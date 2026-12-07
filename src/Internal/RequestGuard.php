<?php

declare(strict_types=1);

namespace Melange\Internal;

use Fga\Evaluation\Evaluation;
use Fga\Exception\UnsupportedOperation;
use Fga\Options\RequestOptions;

use function array_any;

/**
 * Reject request features the Melange driver cannot honor.
 *
 * @internal
 */
final class RequestGuard
{
    public static function assertOptions(RequestOptions $options): void
    {
        if ($options->extensions !== []) {
            throw UnsupportedOperation::create('Request extensions', 'the Melange driver does not define extensions.');
        }
    }

    public static function assertOptionsWithoutContextualTuples(RequestOptions $options): void
    {
        self::assertOptions($options);

        if ($options->contextualTuples !== []) {
            throw UnsupportedOperation::create('Contextual tuples', 'are not supported for this operation.');
        }
    }

    public static function assertEvaluation(Evaluation $evaluation): void
    {
        self::assertNoContext($evaluation->context);
        self::assertNoProperties([
            $evaluation->subject->properties,
            $evaluation->action->properties,
            $evaluation->resource->properties,
        ]);
    }

    /**
     * @param list<Evaluation> $evaluations
     */
    public static function assertEvaluations(array $evaluations): void
    {
        foreach ($evaluations as $evaluation) {
            self::assertEvaluation($evaluation);
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    public static function assertNoContext(array $context): void
    {
        if ($context !== []) {
            throw UnsupportedOperation::create(
                'Evaluation context',
                'the Melange driver does not support ABAC context.',
            );
        }
    }

    /**
     * @param list<array<string, mixed>> $properties
     */
    public static function assertNoProperties(array $properties): void
    {
        if (array_any($properties, static fn(array $value): bool => $value !== [])) {
            throw UnsupportedOperation::create(
                'Entity properties',
                'the Melange driver does not support entity or action properties.',
            );
        }
    }
}
