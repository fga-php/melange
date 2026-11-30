<?php

declare(strict_types=1);

namespace Fga\Melange\Tests\Feature;

use Fga\Data\CheckRequest;
use Fga\Data\ContextualTuple;
use Fga\Data\ObjectRef;
use Fga\Exceptions\InvalidContextualTuple;
use Fga\Melange\Tests\TestCase;

final class CheckTest extends TestCase
{
    public function testItAllowsADirectEditor(): void
    {
        self::assertTrue($this->checker->check($this->user('carol'), 'can_read', $this->document('d2')));
    }

    public function testItAllowsAPermissionInheritedThroughATeamAndFolder(): void
    {
        self::assertTrue($this->checker->check($this->user('alice'), 'can_read', $this->document('d1')));
    }

    public function testItAllowsTheFolderOwnerToWrite(): void
    {
        self::assertTrue($this->checker->check($this->user('bob'), 'can_write', $this->document('d1')));
    }

    public function testItDeniesAPermissionTheSubjectDoesNotHave(): void
    {
        self::assertFalse($this->checker->check($this->user('alice'), 'can_write', $this->document('d1')));
    }

    public function testItAllowsAWildcardGrant(): void
    {
        self::assertTrue($this->checker->check($this->user('carol'), 'can_read', $this->document('d3')));
    }

    public function testAnUnknownRelationIsDeniedWithoutAnError(): void
    {
        self::assertFalse($this->checker->check($this->user('alice'), 'not_a_relation', $this->document('d1')));
    }

    public function testAnUnknownObjectTypeIsDeniedWithoutAnError(): void
    {
        self::assertFalse($this->checker->check($this->user('alice'), 'can_read', ObjectRef::of('unknown', '1')));
    }

    public function testItChecksBulkRequestsInOneCall(): void
    {
        $results = $this->checker->checkBulk([
            new CheckRequest($this->user('carol'), 'can_read', $this->document('d2')),
            new CheckRequest($this->user('alice'), 'can_write', $this->document('d1')),
            new CheckRequest($this->user('bob'), 'can_write', $this->document('d1')),
        ]);

        self::assertSame([true, false, true], $results);
    }

    public function testItAppliesContextualTuplesOnlyToTheCurrentCall(): void
    {
        $alice = $this->user('alice');
        $document = $this->document('d2');

        self::assertFalse($this->checker->check($alice, 'can_read', $document));

        $allowed = $this->checker->check($alice, 'can_read', $document, [
            new ContextualTuple($alice, 'editor', $document),
        ]);

        self::assertTrue($allowed);
        self::assertFalse($this->checker->check($alice, 'can_read', $document));
    }

    public function testContextualTuplesWorkWithLists(): void
    {
        $alice = $this->user('alice');
        $document = $this->document('d2');

        $result = $this->checker->listObjects($alice, 'can_read', 'document', null, [
            new ContextualTuple($alice, 'editor', $document),
        ]);

        self::assertContains('d2', $result->ids);
    }

    public function testItRejectsAnInvalidContextualUserset(): void
    {
        $this->expectException(InvalidContextualTuple::class);

        $this->checker->check($this->user('alice'), 'can_read', $this->document('d2'), [
            new ContextualTuple(ObjectRef::of('team', 'eng#'), 'member', ObjectRef::of('user', 'alice')),
        ]);
    }

    public function testChecksSeeUncommittedRowsInTheCurrentTransaction(): void
    {
        $alice = $this->user('alice');
        $document = $this->document('d2');

        self::assertFalse($this->checker->check($alice, 'can_read', $document));

        $this->pdo->exec('SAVEPOINT fga_visibility');
        $this->insert('document_editors', ['document_id' => 'd2', 'user_id' => 'alice']);

        self::assertTrue($this->checker->check($alice, 'can_read', $document));

        $this->pdo->exec('ROLLBACK TO SAVEPOINT fga_visibility');

        self::assertFalse($this->checker->check($alice, 'can_read', $document));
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
