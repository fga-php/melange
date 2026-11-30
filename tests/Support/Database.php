<?php

declare(strict_types=1);

namespace Fga\Melange\Tests\Support;

use PDO;
use RuntimeException;
use Symfony\Component\Process\Process;

use function dirname;
use function getenv;
use function is_array;
use function is_string;
use function ltrim;
use function parse_str;
use function parse_url;
use function sprintf;
use function str_contains;

/**
 * Boot the PostgreSQL test database and install the Melange functions.
 */
final class Database
{
    private static ?PDO $pdo = null;

    private static bool $booted = false;

    public static function pdo(): PDO
    {
        if (!self::$pdo instanceof PDO) {
            throw new RuntimeException('The test database has not been booted.');
        }

        return self::$pdo;
    }

    public static function boot(): void
    {
        if (self::$booted) {
            return;
        }

        $pdo = self::connect();
        self::reset($pdo);
        self::migrate();
        self::$pdo = $pdo;
        self::$booted = true;
    }

    /**
     * @param list<string> $extraArguments
     */
    public static function migrate(array $extraArguments = []): void
    {
        $binary = getenv('FGA_MELANGE_BINARY');

        $process = new Process(
            [
                is_string($binary) && $binary !== '' ? $binary : 'melange',
                'migrate',
                '--db',
                self::url(),
                '--schema',
                dirname(__DIR__) . '/Fixtures/schema.fga',
                '--force',
                '--no-update-check',
                ...$extraArguments,
            ],
            dirname(__DIR__, 2),
        );

        $process->setTimeout(120);
        $process->run();

        if (!$process->isSuccessful()) {
            throw new RuntimeException(sprintf(
                "The Melange migration failed.\n%s\n%s",
                $process->getOutput(),
                $process->getErrorOutput(),
            ));
        }
    }

    public static function url(): string
    {
        $url = getenv('FGA_TEST_DATABASE_URL');

        if (!is_string($url) || $url === '') {
            $url = 'postgresql://laravel:secret@postgres:5432/fga_test?sslmode=disable';
        }

        if (!str_contains($url, 'sslmode=')) {
            $url .= (str_contains($url, '?') ? '&' : '?') . 'sslmode=disable';
        }

        return $url;
    }

    public static function createView(PDO $pdo): void
    {
        $pdo->exec(<<<'SQL'
            CREATE OR REPLACE VIEW melange_tuples AS
            SELECT 'user' AS subject_type, user_id::text AS subject_id, 'member' AS relation, 'team' AS object_type, team_id::text AS object_id
            FROM team_members
            UNION ALL
            SELECT 'user', owner_id::text, 'owner', 'folder', id::text
            FROM folders
            UNION ALL
            SELECT 'folder', folder_id::text, 'parent', 'document', id::text
            FROM documents
            WHERE folder_id IS NOT NULL
            UNION ALL
            SELECT 'team', team_id::text || '#member', 'viewer', 'folder', folder_id::text
            FROM folder_viewers
            UNION ALL
            SELECT 'user', user_id::text, 'editor', 'document', document_id::text
            FROM document_editors
            UNION ALL
            SELECT 'user', '*', 'public_view', 'document', document_id::text
            FROM public_documents
            SQL);
    }

    private static function connect(): PDO
    {
        $parts = parse_url(self::url());

        if (!is_array($parts) || !is_string($parts['host'] ?? null) || !is_string($parts['path'] ?? null)) {
            throw new RuntimeException('FGA_TEST_DATABASE_URL is not a valid PostgreSQL URL.');
        }

        $dsn = sprintf(
            'pgsql:host=%s;port=%d;dbname=%s',
            $parts['host'],
            (int) ($parts['port'] ?? 5432),
            ltrim($parts['path'], '/'),
        );

        $query = [];
        if (($parts['query'] ?? null) !== null) {
            parse_str($parts['query'], $query);
        }

        if (is_string($query['sslmode'] ?? null)) {
            $dsn .= ';sslmode=' . $query['sslmode'];
        }

        return new PDO($dsn, $parts['user'] ?? null, $parts['pass'] ?? null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
    }

    private static function reset(PDO $pdo): void
    {
        $pdo->exec('DROP VIEW IF EXISTS melange_tuples CASCADE');
        $pdo->exec('DROP TABLE IF EXISTS melange_migrations CASCADE');
        $pdo->exec('DROP TABLE IF EXISTS public_documents CASCADE');
        $pdo->exec('DROP TABLE IF EXISTS document_editors CASCADE');
        $pdo->exec('DROP TABLE IF EXISTS documents CASCADE');
        $pdo->exec('DROP TABLE IF EXISTS folder_viewers CASCADE');
        $pdo->exec('DROP TABLE IF EXISTS folders CASCADE');
        $pdo->exec('DROP TABLE IF EXISTS team_members CASCADE');
        $pdo->exec('DROP TABLE IF EXISTS teams CASCADE');
        $pdo->exec('DROP TABLE IF EXISTS users CASCADE');

        $pdo->exec('CREATE TABLE users (id text PRIMARY KEY, name text NOT NULL)');
        $pdo->exec('CREATE TABLE teams (id text PRIMARY KEY, name text NOT NULL)');
        $pdo->exec(
            'CREATE TABLE team_members (team_id text NOT NULL, user_id text NOT NULL, PRIMARY KEY (team_id, user_id))',
        );
        $pdo->exec('CREATE TABLE folders (id text PRIMARY KEY, owner_id text NOT NULL)');
        $pdo->exec(
            'CREATE TABLE folder_viewers (folder_id text NOT NULL, team_id text NOT NULL, PRIMARY KEY (folder_id, team_id))',
        );
        $pdo->exec('CREATE TABLE documents (id text PRIMARY KEY, folder_id text NULL)');
        $pdo->exec(
            'CREATE TABLE document_editors (document_id text NOT NULL, user_id text NOT NULL, PRIMARY KEY (document_id, user_id))',
        );
        $pdo->exec('CREATE TABLE public_documents (document_id text PRIMARY KEY)');

        self::createView($pdo);
    }
}
