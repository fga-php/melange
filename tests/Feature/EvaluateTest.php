<?php

declare(strict_types=1);

namespace Melange\Tests\Feature;

use Fga;
use Fga\Evaluation\Batch\BatchSemantic;
use Fga\Evaluation\Decision;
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
        $decision = $this->client->evaluate(Fga\Evaluation\request(
            $this->user('alice'),
            $this->action('can_read'),
            Fga\Resource\of('unknown', '1'),
        ));

        self::assertFalse($decision->allowed);
    }

    public function testItEvaluatesBatchesInOneCall(): void
    {
        $result = $this->client->evaluateAll(Fga\Evaluation\Batch\request([
            Fga\Evaluation\of($this->user('carol'), $this->action('can_read'), $this->document('d2')),
            Fga\Evaluation\of($this->user('alice'), $this->action('can_write'), $this->document('d1')),
            Fga\Evaluation\of($this->user('bob'), $this->action('can_write'), $this->document('d1')),
        ]));

        self::assertSame(
            [true, false, true],
            array_map(static fn(Decision $decision): bool => $decision->allowed, $result->decisions),
        );
    }

    public function testItReturnsAnEmptyBatchResult(): void
    {
        $result = $this->client->evaluateAll(Fga\Evaluation\Batch\request([]));

        self::assertSame([], $result->decisions);
    }

    public function testItStopsOnTheFirstDenial(): void
    {
        $result = $this->client->evaluateAll(Fga\Evaluation\Batch\request([
            Fga\Evaluation\of($this->user('carol'), $this->action('can_read'), $this->document('d2')),
            Fga\Evaluation\of($this->user('alice'), $this->action('can_write'), $this->document('d1')),
            Fga\Evaluation\of($this->user('bob'), $this->action('can_write'), $this->document('d1')),
        ], semantic: BatchSemantic::DenyOnFirstDeny));

        self::assertCount(2, $result->decisions);
        self::assertFalse($result->decisions[1]->allowed);
    }

    public function testItStopsOnTheFirstPermit(): void
    {
        $result = $this->client->evaluateAll(Fga\Evaluation\Batch\request([
            Fga\Evaluation\of($this->user('alice'), $this->action('can_write'), $this->document('d1')),
            Fga\Evaluation\of($this->user('carol'), $this->action('can_read'), $this->document('d2')),
            Fga\Evaluation\of($this->user('bob'), $this->action('can_write'), $this->document('d1')),
        ], semantic: BatchSemantic::PermitOnFirstPermit));

        self::assertCount(2, $result->decisions);
        self::assertTrue($result->decisions[1]->allowed);
    }

    public function testItAppliesContextualTuplesOnlyToTheCurrentCall(): void
    {
        $alice = $this->user('alice');
        $document = $this->document('d2');
        $options = Fga\Options\of([
            Fga\Options\contextual_tuple($alice, 'editor', $document),
        ]);

        self::assertFalse($this->client->evaluate(Fga\Evaluation\request(
            $alice,
            $this->action('can_read'),
            $document,
        ))->allowed);

        self::assertTrue($this->client->evaluate(Fga\Evaluation\request(
            $alice,
            $this->action('can_read'),
            $document,
            options: $options,
        ))->allowed);

        self::assertFalse($this->client->evaluate(Fga\Evaluation\request(
            $alice,
            $this->action('can_read'),
            $document,
        ))->allowed);
    }

    public function testContextualTuplesWorkWithBatches(): void
    {
        $alice = $this->user('alice');
        $document = $this->document('d2');
        $options = Fga\Options\of([
            Fga\Options\contextual_tuple($alice, 'editor', $document),
        ]);

        $result = $this->client->evaluateAll(Fga\Evaluation\Batch\request([Fga\Evaluation\of(
            $alice,
            $this->action('can_read'),
            $document,
        )], $options));

        self::assertTrue($result->decisions[0]->allowed);
    }

    public function testItRejectsAnInvalidContextualUserset(): void
    {
        $this->expectException(InvalidContextualTuple::class);

        (void) $this->client->evaluate(Fga\Evaluation\request(
            $this->user('alice'),
            $this->action('can_read'),
            $this->document('d2'),
            options: Fga\Options\of([
                Fga\Options\contextual_tuple(
                    new Fga\Subject\Subject('team', 'eng#'),
                    'member',
                    Fga\Resource\of('user', 'alice'),
                ),
            ]),
        ));
    }

    public function testItRejectsEvaluationContext(): void
    {
        $this->expectException(UnsupportedOperation::class);

        (void) $this->client->evaluate(Fga\Evaluation\request(
            $this->user('alice'),
            $this->action('can_read'),
            $this->document('d1'),
            context: ['ip' => '127.0.0.1'],
        ));
    }

    public function testItRejectsEntityProperties(): void
    {
        $this->expectException(UnsupportedOperation::class);

        (void) $this->client->evaluate(Fga\Evaluation\request(Fga\Subject\of('user', 'alice', [
            'department' => 'Sales',
        ]), $this->action('can_read'), $this->document('d1')));
    }

    public function testItRejectsRequestExtensions(): void
    {
        $this->expectException(UnsupportedOperation::class);

        (void) $this->client->evaluate(Fga\Evaluation\request(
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

        self::assertFalse($this->client->evaluate(Fga\Evaluation\request($alice, $read, $document))->allowed);

        $this->pdo->exec('SAVEPOINT fga_visibility');
        $this->insert('document_editors', ['document_id' => 'd2', 'user_id' => 'alice']);

        self::assertTrue($this->client->evaluate(Fga\Evaluation\request($alice, $read, $document))->allowed);

        $this->pdo->exec('ROLLBACK TO SAVEPOINT fga_visibility');

        self::assertFalse($this->client->evaluate(Fga\Evaluation\request($alice, $read, $document))->allowed);
    }

    private function evaluate(string $user, string $action, string $document): bool
    {
        return $this->client->evaluate(Fga\Evaluation\request(
            $this->user($user),
            $this->action($action),
            $this->document($document),
        ))->allowed;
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
