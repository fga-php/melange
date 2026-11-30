<?php

declare(strict_types=1);

namespace Fga\Melange\Support;

use PDOException;

/**
 * Read the SQLSTATE from a PDO exception.
 */
final class SqlState
{
    public static function from(PDOException $exception): string
    {
        return (string) $exception->getCode();
    }
}
