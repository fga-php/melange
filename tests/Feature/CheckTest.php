<?php

declare(strict_types=1);

namespace Melange\Tests\Feature;

use Fga;
use Fga\Exception\InvalidContextualTuple;
use Fga\ObjectRef\ObjectRef;
use Melange\Tests\TestCase;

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
        self::assertFalse($this->checker->check($this->user('alice'), 'can_read', Fga\ObjectRef\of('unknown', '1')));
    }

    public function testItChecksBulkRequestsInOneCall(): void
    {
        $results = $this->checker->checkBulk([
            Fga\Check\request($this->user('carol'), 'can_read', $this->document('d2')),
            Fga\Check\request($this->user('alice'), 'can_write', $this->document('d1')),
            Fga\Check\request($this->user('bob'), 'can_write', $this->document('d1')),
        ]);

        self::assertSame([true, false, true], $results);
    }

    public function testItAppliesContextualTuplesOnlyToTheCurrentCall(): void
    {
        $alice = $this->user('alice');
        $document = $this->document('d2');

        self::assertFalse($this->checker->check($alice, 'can_read', $document));

        $allowed = $this->checker->check($alice, 'can_read', $document, [
            Fga\Check\contextual_tuple($alice, 'editor', $document),
        ]);

        self::assertTrue($allowed);
        self::assertFalse($this->checker->check($alice, 'can_read', $document));
    }

    public function testContextualTuplesWorkWithLists(): void
    {
        $alice = $this->user('alice');
        $document = $this->document('d2');

        $result = $this->checker->listObjects($alice, 'can_read', 'document', null, [
            Fga\Check\contextual_tuple($alice, 'editor', $document),
        ]);

        self::assertContains('d2', $result->ids);
    }

    public function testItRejectsAnInvalidContextualUserset(): void
    {
        $this->expectException(InvalidContextualTuple::class);

        (void) $this->checker->check($this->user('alice'), 'can_read', $this->document('d2'), [
            Fga\Check\contextual_tuple(Fga\ObjectRef\of('team', 'eng#'), 'member', Fga\ObjectRef\of('user', 'alice')),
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
        return Fga\ObjectRef\of('user', $id);
    }

    private function document(string $id): ObjectRef
    {
        return Fga\ObjectRef\of('document', $id);
    }
}
