<?php

declare(strict_types=1);

namespace Melange\Internal\Sql;

use Psl\Type;

use function array_map;
use function implode;
use function str_contains;
use function str_replace;

/**
 * @internal
 *
 * @return non-empty-string
 */
function quoted_identifier(string $identifier): string
{
    return '"' . str_replace('"', '""', $identifier) . '"';
}

/**
 * @internal
 *
 * @return non-empty-string
 */
function qualified_identifier(string $identifier, string $schema): string
{
    $identifier = Type\non_empty_string()->assert($identifier);

    if ($schema === '') {
        return $identifier;
    }

    return namespace\quoted_identifier($schema) . '.' . namespace\quoted_identifier($identifier);
}

/**
 * @internal
 *
 * @return non-empty-string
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
 * @return non-empty-string
 */
function postgres_array(array $values): string
{
    $elements = array_map(
        static fn(string $value): string => '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $value) . '"',
        $values,
    );

    return '{' . implode(',', $elements) . '}';
}
