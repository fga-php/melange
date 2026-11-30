<?php

declare(strict_types=1);

namespace Fga\Melange\Tests\Support;

use PDOException;

/**
 * A PDO exception carrying a SQLSTATE for mapper tests.
 */
final class FakePdoException extends PDOException
{
    public function __construct(string $message, string $sqlState)
    {
        parent::__construct($message);
        $this->code = $sqlState;
    }
}
