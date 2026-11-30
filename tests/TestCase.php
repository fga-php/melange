<?php

declare(strict_types=1);

namespace Fga\Melange\Tests;

use Fga\Melange\MelangeChecker;
use Fga\Melange\MelangeConfig;
use Fga\Melange\Tests\Support\Database;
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

    protected MelangeChecker $checker;

    public static function setUpBeforeClass(): void
    {
        Database::boot();
    }

    protected function setUp(): void
    {
        $this->pdo = Database::pdo();
        $this->pdo->beginTransaction();
        $this->checker = $this->makeChecker();
        $this->seed();
    }

    protected function tearDown(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    protected function makeChecker(?MelangeConfig $config = null): MelangeChecker
    {
        return new MelangeChecker($this->pdo, $config ?? new MelangeConfig());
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
