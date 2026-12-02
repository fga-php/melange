<?php

declare(strict_types=1);

namespace Melange\Internal\Sql;

use function array_map;
use function implode;
use function str_contains;
use function str_replace;

/**
 * @internal
 */
function quoted_identifier(string $identifier): string
{
    return '"' . str_replace('"', '""', $identifier) . '"';
}

/**
 * @internal
 */
function qualified_identifier(string $identifier, string $schema): string
{
    if ($schema === '') {
        return $identifier;
    }

    return namespace\quoted_identifier($schema) . '.' . namespace\quoted_identifier($identifier);
}

/**
 * @internal
 */
function quoted_literal(string $value): string
{
    $value = str_replace("'", "''", $value);

    if (str_contains($value, '\\')) {
        return " E'" . str_replace('\\', '\\\\', $value) . "'";
    }

    return "'" . $value . "'";
}

/**
 * @internal
 *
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
