<?php

declare(strict_types=1);

namespace Melange\Tests\Feature;

use Fga;
use Fga\Exception\MissingFunction;
use Fga\Exception\MissingTuplesView;
use Fga\ObjectRef\ObjectRef;
use Melange\Tests\Support\Database;
use Melange\Tests\TestCase;

final class ErrorTest extends TestCase
{
    public function testItReportsAMissingTuplesView(): void
    {
        $this->pdo->exec('DROP VIEW melange_tuples');

        $this->expectException(MissingTuplesView::class);

        (void) $this->checker->check($this->user('alice'), 'can_read', $this->document('d1'));
    }

    public function testItReportsMissingFunctions(): void
    {
        $this->pdo->exec('DROP FUNCTION IF EXISTS check_permission(text, text, text, text, text) CASCADE');

        try {
            (void) $this->checker->check($this->user('alice'), 'can_read', $this->document('d1'));
            self::fail('The check should have failed.');
        } catch (MissingFunction $exception) {
            self::assertStringContainsString('check_permission', $exception->getMessage());
        } finally {
            Database::migrate();
        }
    }

    private function user(string $id): ObjectRef
    {
        return Fga\ObjectRef\of('user', $id);
    }

    private function document(string $id): ObjectRef
    {
        return Fga\ObjectRef\of('document', $id);
    }
}
