<?php

declare(strict_types=1);

namespace Melange;

use Fga;
use Melange;
use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;

use function is_array;

/**
 * Run prepared queries and normalize their results.
 */
final readonly class QueryExecutor
{
    public function __construct(
        private PDO $pdo,
    ) {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    /**
     * @param list<mixed> $bindings
     * @return list<array<string, mixed>>
     */
    public function select(string $sql, array $bindings, string $operation): array
    {
        try {
            $statement = $this->pdo->prepare($sql);

            if (!$statement instanceof PDOStatement) {
                throw Fga\QueryFailed::for(
                    $operation,
                    new RuntimeException('Preparing the authorization query failed.'),
                );
            }

            $statement->execute($bindings);

            $rows = [];
            foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
                if (!is_array($row)) {
                    continue;
                }

                /** @var array<string, mixed> $row */
                $rows[] = $row;
            }

            return $rows;
        } catch (PDOException $exception) {
            throw Melange\map_exception($exception, $operation);
        }
    }

    /**
     * @param list<mixed> $bindings
     * @return array<string, mixed>
     */
    public function fetchOne(string $sql, array $bindings, string $operation): array
    {
        $rows = $this->select($sql, $bindings, $operation);

        if ($rows === []) {
            throw Fga\QueryFailed::for(
                $operation,
                new RuntimeException('The authorization function returned no rows.'),
            );
        }

        return $rows[0];
    }

    public function exec(string $sql, string $operation): void
    {
        try {
            $this->pdo->exec($sql);
        } catch (PDOException $exception) {
            throw Melange\map_exception($exception, $operation);
        }
    }
}
