<?php

declare(strict_types=1);

namespace Melange\Tests\Unit\Internal;

use Fga\Exception\MissingFunction;
use Fga\Exception\MissingTuplesView;
use Fga\Exception\QueryFailed;
use Fga\Exception\RelationNotExposed;
use Fga\Exception\ResolutionTooComplex;
use Melange;
use Melange\Tests\Support\FakePdoException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WireTest extends TestCase
{
    public function testItMapsListRows(): void
    {
        $result = Melange\Internal\list_result([
            ['object_id' => 'a', 'next_cursor' => 'a'],
            ['object_id' => 'b', 'next_cursor' => 'a'],
        ], 'object_id');

        self::assertSame(['a', 'b'], $result->ids);
        self::assertSame('a', $result->nextCursor);
    }

    public function testItDecodesJson(): void
    {
        self::assertSame(['a' => 1], Melange\Internal\decode_json('{"a":1}', 'test'));
    }

    public function testItRejectsInvalidJson(): void
    {
        $this->expectException(QueryFailed::class);

        Melange\Internal\decode_json('{invalid', 'test');
    }

    public function testItRejectsNonStringJson(): void
    {
        $this->expectException(QueryFailed::class);

        Melange\Internal\decode_json(null, 'test');
    }

    public function testItReadsTheSqlState(): void
    {
        self::assertSame('M2002', Melange\Internal\sql_state(new FakePdoException('boom', 'M2002')));
    }

    /**
     * @return array<string, array{FakePdoException, class-string}>
     */
    public static function mappedExceptions(): array
    {
        return [
            'resolution too complex' => [new FakePdoException('too deep', 'M2002'), ResolutionTooComplex::class],
            'relation not exposed' => [
                new FakePdoException('relation "viewer" is not exposed', 'M2003'),
                RelationNotExposed::class,
            ],
            'missing function' => [
                new FakePdoException('function check_permission does not exist', '42883'),
                MissingFunction::class,
            ],
            'missing tuples view' => [
                new FakePdoException('relation "melange_tuples" does not exist', '42P01'),
                MissingTuplesView::class,
            ],
            'other query failure' => [new FakePdoException('connection lost', '08006'), QueryFailed::class],
        ];
    }

    #[DataProvider('mappedExceptions')]
    public function testItMapsSqlStates(FakePdoException $exception, string $expected): void
    {
        self::assertInstanceOf($expected, Melange\Internal\map_exception($exception, 'check_permission'));
    }

    public function testItTreatsAnUnrelatedUndefinedTableAsAQueryFailure(): void
    {
        $exception = new FakePdoException('relation "documents" does not exist', '42P01');

        self::assertInstanceOf(QueryFailed::class, Melange\Internal\map_exception($exception, 'check_permission'));
    }
}
