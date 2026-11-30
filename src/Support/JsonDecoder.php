<?php

declare(strict_types=1);

namespace Fga\Melange\Support;

use Fga\Exceptions\QueryFailed;
use RuntimeException;
use Throwable;

use function is_array;
use function is_string;
use function json_decode;

use const JSON_THROW_ON_ERROR;

/**
 * Decode the JSONB text returned by the explain and expand functions.
 */
final class JsonDecoder
{
    /**
     * @return array<array-key, mixed>
     */
    public static function decode(mixed $value, string $operation): array
    {
        if (!is_string($value)) {
            throw QueryFailed::for(
                $operation,
                new RuntimeException('The authorization function returned invalid JSON.'),
            );
        }

        try {
            $decoded = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            throw QueryFailed::for($operation, $exception);
        }

        if (!is_array($decoded)) {
            throw QueryFailed::for(
                $operation,
                new RuntimeException('The authorization function returned invalid JSON.'),
            );
        }

        return $decoded;
    }
}
