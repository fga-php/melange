<?php

declare(strict_types=1);

namespace Melange\Tests\Feature;

use Fga;
use Fga\ObjectRef\ObjectRef;
use Fga\Page\Page;
use Melange\Tests\TestCase;

final class ListTest extends TestCase
{
    public function testItListsTheObjectsASubjectCanRead(): void
    {
        $result = $this->checker->listObjects($this->user('alice'), 'can_read', 'document');

        self::assertSame(['d1', 'd3'], $result->ids);
        self::assertNull($result->nextCursor);
    }

    public function testItPaginatesTheList(): void
    {
        $first = $this->checker->listObjects($this->user('alice'), 'can_read', 'document', new Page(1));

        self::assertSame(['d1'], $first->ids);
        self::assertSame('d1', $first->nextCursor);

        $second = $this->checker->listObjects(
            $this->user('alice'),
            'can_read',
            'document',
            new Page(1, $first->nextCursor),
        );

        self::assertSame(['d3'], $second->ids);
        self::assertNull($second->nextCursor);
    }

    public function testItListsTheSubjectsThatCanReadAnObject(): void
    {
        $result = $this->checker->listSubjects($this->document('d1'), 'can_read', 'user');

        self::assertSame(['alice', 'bob'], $result->ids);
    }

    public function testItListsDirectEditors(): void
    {
        $result = $this->checker->listObjects($this->user('carol'), 'can_read', 'document');

        self::assertSame(['d2', 'd3'], $result->ids);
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
