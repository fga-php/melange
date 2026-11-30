<?php

declare(strict_types=1);

namespace Fga\Melange;

use Fga\Melange\Support\Identifier;

/**
 * Options for the Melange checker.
 */
final readonly class MelangeConfig
{
    /**
     * @param string $databaseSchema schema holding the Melange functions and tuples view ('' for search_path)
     * @param array<string, string> $accessibleFunctions map of "type.relation" to the generated accessible function
     */
    public function __construct(
        public string $databaseSchema = '',
        public array $accessibleFunctions = [],
    ) {}

    public function function(string $name): string
    {
        return Identifier::qualify($name, $this->databaseSchema);
    }

    public function accessibleFunction(string $type, string $relation): ?string
    {
        return $this->accessibleFunctions[$type . '.' . $relation] ?? null;
    }
}
