<?php

declare(strict_types=1);

namespace Fga\Melange\Support;

use function str_replace;

/**
 * PostgreSQL identifier quoting.
 */
final class Identifier
{
    public static function quote(string $identifier): string
    {
        return '"' . str_replace('"', '""', $identifier) . '"';
    }

    public static function qualify(string $identifier, string $schema): string
    {
        if ($schema === '') {
            return $identifier;
        }

        return self::quote($schema) . '.' . self::quote($identifier);
    }
}
