<?php

declare(strict_types=1);

namespace Melange\Tests;

use Melange;
use Melange\Tests\Support\Database;
use PDO;
use PHPUnit\Framework\TestCase as BaseTestCase;

use function array_fill;
use function array_keys;
use function array_values;
use function count;
use function implode;
use function sprintf;

abstract class TestCase extends BaseTestCase
{
    protected PDO $pdo;

    protected Melange\Evaluator $evaluator;

    public static function setUpBeforeClass(): void
    {
        Database::boot();
    }

    protected function setUp(): void
    {
        $this->pdo = Database::pdo();
        $this->pdo->beginTransaction();
        $this->evaluator = $this->makeEvaluator();
        $this->seed();
    }

    protected function tearDown(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    protected function makeEvaluator(?Melange\Config\Config $config = null): Melange\Evaluator
    {
        return new Melange\Evaluator($this->pdo, $config ?? Melange\Config\of());
    }

    protected function seed(): void
    {
        $this->insert('users', ['id' => 'alice', 'name' => 'Alice']);
        $this->insert('users', ['id' => 'bob', 'name' => 'Bob']);
        $this->insert('users', ['id' => 'carol', 'name' => 'Carol']);

        $this->insert('teams', ['id' => 'eng', 'name' => 'Engineering']);
        $this->insert('team_members', ['team_id' => 'eng', 'user_id' => 'alice']);

        $this->insert('folders', ['id' => 'f1', 'owner_id' => 'bob']);
        $this->insert('folder_viewers', ['folder_id' => 'f1', 'team_id' => 'eng']);
        $this->insert('documents', ['id' => 'd1', 'folder_id' => 'f1']);
        $this->insert('documents', ['id' => 'd2', 'folder_id' => null]);
        $this->insert('documents', ['id' => 'd3', 'folder_id' => null]);

        $this->insert('document_editors', ['document_id' => 'd2', 'user_id' => 'carol']);
        $this->insert('public_documents', ['document_id' => 'd3']);
    }

    /**
     * @param array<string, mixed> $row
     */
    protected function insert(string $table, array $row): void
    {
        $columns = array_keys($row);
        $placeholders = array_fill(0, count($columns), '?');

        $statement = $this->pdo->prepare(sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $table,
            implode(', ', $columns),
            implode(', ', $placeholders),
        ));

        $statement->execute(array_values($row));
    }
}
