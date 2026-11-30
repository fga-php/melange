<?php

declare(strict_types=1);

namespace Fga\Melange\Support;

use function str_contains;
use function str_replace;

/**
 * PostgreSQL string literal quoting.
 *
 * Backslashes use the E-string form so the result is independent of
 * `standard_conforming_strings`, matching the Go runtime.
 */
final class Literal
{
    public static function quote(string $value): string
    {
        $value = str_replace("'", "''", $value);

        if (str_contains($value, '\\')) {
            return " E'" . str_replace('\\', '\\\\', $value) . "'";
        }

        return "'" . $value . "'";
    }
}
