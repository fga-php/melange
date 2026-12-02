<?php

declare(strict_types=1);

namespace Melange\Tests\Feature;

use Fga;
use Fga\ObjectRef\ObjectRef;
use Melange\Tests\TestCase;

final class ExplainExpandTest extends TestCase
{
    public function testItExplainsAnAllowedCheck(): void
    {
        $trace = $this->checker->explain($this->user('alice'), 'can_read', $this->document('d1'));

        self::assertTrue($trace->result);
        self::assertSame('document:d1', $trace->object);
        self::assertSame('can_read', $trace->relation);
        self::assertSame('user:alice', $trace->subject);
        self::assertNotNull($trace->root);
        self::assertGreaterThan(0, $trace->nodeCount);
    }

    public function testItExplainsADeniedCheck(): void
    {
        $trace = $this->checker->explain($this->user('carol'), 'can_read', $this->document('d1'));

        self::assertFalse($trace->result);
        self::assertNotNull($trace->root);
    }

    public function testItExpandsADirectRelation(): void
    {
        $tree = $this->checker->expand($this->document('d2'), 'editor');

        self::assertSame(['user:carol'], Fga\UsersetTree\flatten_users($tree));
    }

    public function testItExpandsAComputedRelationWithoutChasingPointers(): void
    {
        $tree = $this->checker->expand($this->document('d2'), 'viewer');

        self::assertNotNull($tree->root);
        self::assertNotNull($tree->root->union);
        self::assertSame([], Fga\UsersetTree\flatten_users($tree));
    }

    public function testItCapsLeafUsers(): void
    {
        $this->insert('document_editors', ['document_id' => 'd2', 'user_id' => 'alice']);

        $tree = $this->checker->expand($this->document('d2'), 'editor', null, 1);

        self::assertTrue($tree->root?->leaf?->users?->usersTruncated);
        self::assertCount(1, $tree->root?->leaf?->users->users ?? []);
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
