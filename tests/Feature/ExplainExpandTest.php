<?php

declare(strict_types=1);

namespace Melange\Tests\Feature;

use Fga;
use Fga\Exception\UnsupportedOperation;
use Fga\Resource\Resource;
use Fga\Subject\Subject;
use Melange\Tests\TestCase;

final class ExplainExpandTest extends TestCase
{
    public function testItExplainsAnAllowedCheck(): void
    {
        $trace = $this->evaluator->explain(Fga\Evaluation\request(
            $this->user('alice'),
            Fga\Action\of('can_read'),
            $this->document('d1'),
        ));

        self::assertTrue($trace->result);
        self::assertSame('document:d1', $trace->object);
        self::assertSame('can_read', $trace->relation);
        self::assertSame('user:alice', $trace->subject);
        self::assertNotNull($trace->root);
        self::assertGreaterThan(0, $trace->nodeCount);
    }

    public function testItExplainsADeniedCheck(): void
    {
        $trace = $this->evaluator->explain(Fga\Evaluation\request(
            $this->user('carol'),
            Fga\Action\of('can_read'),
            $this->document('d1'),
        ));

        self::assertFalse($trace->result);
        self::assertNotNull($trace->root);
    }

    public function testItExpandsADirectRelation(): void
    {
        $tree = $this->evaluator->expand(Fga\Expand\request($this->document('d2'), Fga\Action\of('editor')));

        self::assertSame(['user:carol'], Fga\UsersetTree\flatten_users($tree));
    }

    public function testItExpandsAComputedRelationWithoutChasingPointers(): void
    {
        $tree = $this->evaluator->expand(Fga\Expand\request($this->document('d2'), Fga\Action\of('viewer')));

        self::assertNotNull($tree->root);
        self::assertNotNull($tree->root->union);
        self::assertSame([], Fga\UsersetTree\flatten_users($tree));
    }

    public function testItCapsLeafUsers(): void
    {
        $this->insert('document_editors', ['document_id' => 'd2', 'user_id' => 'alice']);

        $tree = $this->evaluator->expand(Fga\Expand\request(
            $this->document('d2'),
            Fga\Action\of('editor'),
            maxLeaf: 1,
        ));

        self::assertTrue($tree->root?->leaf?->users?->usersTruncated);
        self::assertCount(1, $tree->root?->leaf?->users->users ?? []);
    }

    public function testItRejectsContextualTuplesForExplain(): void
    {
        $alice = $this->user('alice');
        $document = $this->document('d1');

        $this->expectException(UnsupportedOperation::class);

        (void) $this->evaluator->explain(Fga\Evaluation\request(
            $alice,
            Fga\Action\of('can_read'),
            $document,
            options: Fga\Options\of([
                Fga\Options\contextual_tuple($alice, 'editor', $document),
            ]),
        ));
    }

    public function testItRejectsContextualTuplesForExpand(): void
    {
        $alice = $this->user('alice');
        $document = $this->document('d1');

        $this->expectException(UnsupportedOperation::class);

        (void) $this->evaluator->expand(Fga\Expand\request(
            $document,
            Fga\Action\of('can_read'),
            options: Fga\Options\of([
                Fga\Options\contextual_tuple($alice, 'editor', $document),
            ]),
        ));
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
