<?php

declare(strict_types=1);

namespace Melange\Config;

/**
 * Options for the Melange checker.
 *
 * @api
 */
final readonly class Config
{
    /**
     * @param string $databaseSchema schema holding the Melange functions and tuples view ('' for search_path)
     * @param array<string, string> $accessibleFunctions map of "type.relation" to the generated accessible function
     */
    public function __construct(
        public string $databaseSchema = '',
        public array $accessibleFunctions = [],
    ) {}
}
