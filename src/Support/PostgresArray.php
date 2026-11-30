<?php

declare(strict_types=1);

namespace Fga\Melange\Support;

use function array_map;
use function implode;
use function str_replace;

/**
 * Encode a list of strings as a PostgreSQL array literal.
 */
final class PostgresArray
{
    /**
     * @param list<string> $values
     */
    public static function literal(array $values): string
    {
        $elements = array_map(
            static fn(string $value): string => '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $value) . '"',
            $values,
        );

        return '{' . implode(',', $elements) . '}';
    }
}
