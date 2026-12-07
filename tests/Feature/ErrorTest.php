<?php

declare(strict_types=1);

namespace Melange\Tests\Feature;

use Fga;
use Fga\Exception\MissingFunction;
use Fga\Exception\MissingTuplesView;
use Fga\Resource\Resource;
use Fga\Subject\Subject;
use Melange\Tests\Support\Database;
use Melange\Tests\TestCase;

final class ErrorTest extends TestCase
{
    public function testItReportsAMissingTuplesView(): void
    {
        $this->pdo->exec('DROP VIEW melange_tuples');

        $this->expectException(MissingTuplesView::class);

        (void) $this->evaluator->evaluate($this->request());
    }

    public function testItReportsMissingFunctions(): void
    {
        $this->pdo->exec('DROP FUNCTION IF EXISTS check_permission(text, text, text, text, text) CASCADE');

        try {
            (void) $this->evaluator->evaluate($this->request());
            self::fail('The evaluation should have failed.');
        } catch (MissingFunction $exception) {
            self::assertStringContainsString('check_permission', $exception->getMessage());
        } finally {
            Database::migrate();
        }
    }

    private function request(): Fga\Evaluation\EvaluationRequest
    {
        return Fga\Evaluation\request($this->user('alice'), Fga\Action\of('can_read'), $this->document('d1'));
    }

    private function user(string $id): Subject
    {
        return Fga\Subject\of('user', $id);
    }

    private function document(string $id): Resource
    {
        return Fga\Resource\of('document', $id);
    }
}
