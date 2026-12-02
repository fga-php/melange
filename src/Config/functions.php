<?php

declare(strict_types=1);

namespace Melange\Config;

use Melange;

/**
 * Create checker configuration.
 *
 * @param array<string, string> $accessibleFunctions
 *
 * @api
 */
function of(string $databaseSchema = '', array $accessibleFunctions = []): Config
{
    return new Config($databaseSchema, $accessibleFunctions);
}

/**
 * Resolve a generated function name against the configured schema.
 *
 * @api
 */
function function_name(Config $config, string $name): string
{
    return Melange\Internal\Sql\qualified_identifier($name, $config->databaseSchema);
}

/**
 * Find the generated accessible function for a type and relation.
 *
 * @api
 */
function accessible_function(Config $config, string $type, string $relation): ?string
{
    return $config->accessibleFunctions[$type . '.' . $relation] ?? null;
}
