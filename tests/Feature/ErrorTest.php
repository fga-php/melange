<?php

declare(strict_types=1);

namespace Fga\Melange\Tests\Feature;

use Fga\Data\ObjectRef;
use Fga\Exceptions\MissingFunction;
use Fga\Exceptions\MissingTuplesView;
use Fga\Melange\Tests\Support\Database;
use Fga\Melange\Tests\TestCase;

final class ErrorTest extends TestCase
{
    public function testItReportsAMissingTuplesView(): void
    {
        $this->pdo->exec('DROP VIEW melange_tuples');

        $this->expectException(MissingTuplesView::class);

        $this->checker->check($this->user('alice'), 'can_read', $this->document('d1'));
    }

    public function testItReportsMissingFunctions(): void
    {
        $this->pdo->exec('DROP FUNCTION IF EXISTS check_permission(text, text, text, text, text) CASCADE');

        try {
            $this->checker->check($this->user('alice'), 'can_read', $this->document('d1'));
            self::fail('The check should have failed.');
        } catch (MissingFunction $exception) {
            self::assertStringContainsString('check_permission', $exception->getMessage());
        } finally {
            Database::migrate();
        }
    }

    private function user(string $id): ObjectRef
    {
        return ObjectRef::of('user', $id);
    }

    private function document(string $id): ObjectRef
    {
        return ObjectRef::of('document', $id);
    }
}
