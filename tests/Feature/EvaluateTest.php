<?php

declare(strict_types=1);

namespace Melange\Tests\Feature;

use Fga;
use Fga\Evaluation\Decision;
use Fga\Evaluation\EvaluationsSemantic;
use Fga\Exception\InvalidContextualTuple;
use Fga\Exception\UnsupportedOperation;
use Fga\Options\RequestExtension;
use Fga\Resource\Resource;
use Fga\Subject\Subject;
use Melange\Tests\TestCase;

use function array_map;

final class EvaluateTest extends TestCase
{
    public function testItAllowsADirectEditor(): void
    {
        self::assertTrue($this->evaluate('carol', 'can_read', 'd2'));
    }

    public function testItAllowsAPermissionInheritedThroughATeamAndFolder(): void
    {
        self::assertTrue($this->evaluate('alice', 'can_read', 'd1'));
    }

    public function testItAllowsTheFolderOwnerToWrite(): void
    {
        self::assertTrue($this->evaluate('bob', 'can_write', 'd1'));
    }

    public function testItDeniesAPermissionTheSubjectDoesNotHave(): void
    {
        self::assertFalse($this->evaluate('alice', 'can_write', 'd1'));
    }

    public function testItAllowsAWildcardGrant(): void
    {
        self::assertTrue($this->evaluate('carol', 'can_read', 'd3'));
    }

    public function testAnUnknownRelationIsDeniedWithoutAnError(): void
    {
        self::assertFalse($this->evaluate('alice', 'not_a_relation', 'd1'));
    }

    public function testAnUnknownObjectTypeIsDeniedWithoutAnError(): void
    {
        $decision = $this->evaluator->evaluate(Fga\Evaluation\request(
            $this->user('alice'),
            $this->action('can_read'),
            Fga\Resource\of('unknown', '1'),
        ));

        self::assertFalse($decision->decision);
    }

    public function testItEvaluatesBatchesInOneCall(): void
    {
        $result = $this->evaluator->evaluateAll(Fga\Evaluation\batch([
            Fga\Evaluation\of($this->user('carol'), $this->action('can_read'), $this->document('d2')),
            Fga\Evaluation\of($this->user('alice'), $this->action('can_write'), $this->document('d1')),
            Fga\Evaluation\of($this->user('bob'), $this->action('can_write'), $this->document('d1')),
        ]));

        self::assertSame(
            [true, false, true],
            array_map(static fn(Decision $decision): bool => $decision->decision, $result->evaluations),
        );
    }

    public function testItReturnsAnEmptyBatchResult(): void
    {
        $result = $this->evaluator->evaluateAll(Fga\Evaluation\batch([]));

        self::assertSame([], $result->evaluations);
    }

    public function testItStopsOnTheFirstDenial(): void
    {
        $result = $this->evaluator->evaluateAll(Fga\Evaluation\batch([
            Fga\Evaluation\of($this->user('carol'), $this->action('can_read'), $this->document('d2')),
            Fga\Evaluation\of($this->user('alice'), $this->action('can_write'), $this->document('d1')),
            Fga\Evaluation\of($this->user('bob'), $this->action('can_write'), $this->document('d1')),
        ], semantic: EvaluationsSemantic::DenyOnFirstDeny));

        self::assertCount(2, $result->evaluations);
        self::assertFalse($result->evaluations[1]->decision);
    }

    public function testItStopsOnTheFirstPermit(): void
    {
        $result = $this->evaluator->evaluateAll(Fga\Evaluation\batch([
            Fga\Evaluation\of($this->user('alice'), $this->action('can_write'), $this->document('d1')),
            Fga\Evaluation\of($this->user('carol'), $this->action('can_read'), $this->document('d2')),
            Fga\Evaluation\of($this->user('bob'), $this->action('can_write'), $this->document('d1')),
        ], semantic: EvaluationsSemantic::PermitOnFirstPermit));

        self::assertCount(2, $result->evaluations);
        self::assertTrue($result->evaluations[1]->decision);
    }

    public function testItAppliesContextualTuplesOnlyToTheCurrentCall(): void
    {
        $alice = $this->user('alice');
        $document = $this->document('d2');
        $options = Fga\Options\of([
            Fga\Options\contextual_tuple($alice, 'editor', $document),
        ]);

        self::assertFalse($this->evaluator->evaluate(Fga\Evaluation\request(
            $alice,
            $this->action('can_read'),
            $document,
        ))->decision);

        self::assertTrue($this->evaluator->evaluate(Fga\Evaluation\request(
            $alice,
            $this->action('can_read'),
            $document,
            options: $options,
        ))->decision);

        self::assertFalse($this->evaluator->evaluate(Fga\Evaluation\request(
            $alice,
            $this->action('can_read'),
            $document,
        ))->decision);
    }

    public function testContextualTuplesWorkWithBatches(): void
    {
        $alice = $this->user('alice');
        $document = $this->document('d2');
        $options = Fga\Options\of([
            Fga\Options\contextual_tuple($alice, 'editor', $document),
        ]);

        $result = $this->evaluator->evaluateAll(Fga\Evaluation\batch([Fga\Evaluation\of(
            $alice,
            $this->action('can_read'),
            $document,
        )], $options));

        self::assertTrue($result->evaluations[0]->decision);
    }

    public function testItRejectsAnInvalidContextualUserset(): void
    {
        $this->expectException(InvalidContextualTuple::class);

        (void) $this->evaluator->evaluate(Fga\Evaluation\request(
            $this->user('alice'),
            $this->action('can_read'),
            $this->document('d2'),
            options: Fga\Options\of([
                Fga\Options\contextual_tuple(
                    Fga\Subject\of('team', 'eng#'),
                    'member',
                    Fga\Resource\of('user', 'alice'),
                ),
            ]),
        ));
    }

    public function testItRejectsEvaluationContext(): void
    {
        $this->expectException(UnsupportedOperation::class);

        (void) $this->evaluator->evaluate(Fga\Evaluation\request(
            $this->user('alice'),
            $this->action('can_read'),
            $this->document('d1'),
            context: ['ip' => '127.0.0.1'],
        ));
    }

    public function testItRejectsEntityProperties(): void
    {
        $this->expectException(UnsupportedOperation::class);

        (void) $this->evaluator->evaluate(Fga\Evaluation\request(Fga\Subject\of('user', 'alice', [
            'department' => 'Sales',
        ]), $this->action('can_read'), $this->document('d1')));
    }

    public function testItRejectsRequestExtensions(): void
    {
        $this->expectException(UnsupportedOperation::class);

        (void) $this->evaluator->evaluate(Fga\Evaluation\request(
            $this->user('alice'),
            $this->action('can_read'),
            $this->document('d1'),
            options: Fga\Options\of(extensions: ['test' => new class implements RequestExtension {}]),
        ));
    }

    public function testChecksSeeUncommittedRowsInTheCurrentTransaction(): void
    {
        $alice = $this->user('alice');
        $document = $this->document('d2');
        $read = $this->action('can_read');

        self::assertFalse($this->evaluator->evaluate(Fga\Evaluation\request($alice, $read, $document))->decision);

        $this->pdo->exec('SAVEPOINT fga_visibility');
        $this->insert('document_editors', ['document_id' => 'd2', 'user_id' => 'alice']);

        self::assertTrue($this->evaluator->evaluate(Fga\Evaluation\request($alice, $read, $document))->decision);

        $this->pdo->exec('ROLLBACK TO SAVEPOINT fga_visibility');

        self::assertFalse($this->evaluator->evaluate(Fga\Evaluation\request($alice, $read, $document))->decision);
    }

    private function evaluate(string $user, string $action, string $document): bool
    {
        return $this->evaluator->evaluate(Fga\Evaluation\request(
            $this->user($user),
            $this->action($action),
            $this->document($document),
        ))->decision;
    }

    private function user(string $id): Subject
    {
        return Fga\Subject\of('user', $id);
    }

    private function action(string $name): Fga\Action\Action
    {
        return Fga\Action\of($name);
    }

    private function document(string $id): Resource
    {
        return Fga\Resource\of('document', $id);
    }
}
