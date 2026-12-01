<?php

declare(strict_types=1);

namespace Melange\Tests\Unit;

use Fga\MissingFunction;
use Fga\MissingTuplesView;
use Fga\QueryFailed;
use Fga\RelationNotExposed;
use Fga\ResolutionTooComplex;
use Melange;
use Melange\Tests\Support\FakePdoException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SupportTest extends TestCase
{
    public function testItQuotesIdentifiers(): void
    {
        self::assertSame('"simple"', Melange\quoted_identifier('simple'));
        self::assertSame('"has""quote"', Melange\quoted_identifier('has"quote'));
    }

    public function testItQualifiesIdentifiers(): void
    {
        self::assertSame('check_permission', Melange\qualified_identifier('check_permission', ''));
        self::assertSame('"authz"."check_permission"', Melange\qualified_identifier('check_permission', 'authz'));
    }

    public function testItQuotesLiterals(): void
    {
        self::assertSame("'alice'", Melange\quoted_literal('alice'));
        self::assertSame("'O''Brien'", Melange\quoted_literal("O'Brien"));
        self::assertSame(" E'path\\\\to'", Melange\quoted_literal('path\to'));
        self::assertSame(" E'O''\\\\Brien'", Melange\quoted_literal("O'\\Brien"));
    }

    public function testItEncodesPostgresArrays(): void
    {
        self::assertSame('{"alice","bob"}', Melange\postgres_array(['alice', 'bob']));
        self::assertSame('{"a\\"b","c\\\\d"}', Melange\postgres_array(['a"b', 'c\\d']));
        self::assertSame('{}', Melange\postgres_array([]));
    }

    public function testMelangeConfigResolvesFunctions(): void
    {
        $config = new Melange\Config(databaseSchema: 'authz', accessibleFunctions: [
            'document.can_read' => 'accessible_document_can_read',
        ]);

        self::assertSame('"authz"."check_permission"', $config->function('check_permission'));
        self::assertSame('accessible_document_can_read', $config->accessibleFunction('document', 'can_read'));
        self::assertNull($config->accessibleFunction('document', 'can_write'));
    }

    public function testItMapsListRows(): void
    {
        $result = Melange\list_result([
            ['object_id' => 'a', 'next_cursor' => 'a'],
            ['object_id' => 'b', 'next_cursor' => null],
            ['object_id' => null, 'next_cursor' => null],
        ], 'object_id');

        self::assertSame(['a', 'b'], $result->ids);
        self::assertSame('a', $result->nextCursor);
    }

    public function testItDecodesJson(): void
    {
        self::assertSame(['a' => 1], Melange\decode_json('{"a":1}', 'test'));
    }

    public function testItRejectsInvalidJson(): void
    {
        $this->expectException(QueryFailed::class);

        Melange\decode_json('{invalid', 'test');
    }

    public function testItRejectsNonStringJson(): void
    {
        $this->expectException(QueryFailed::class);

        Melange\decode_json(null, 'test');
    }

    public function testItReadsTheSqlState(): void
    {
        self::assertSame('M2002', Melange\sql_state(new FakePdoException('boom', 'M2002')));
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
        self::assertInstanceOf($expected, Melange\map_exception($exception, 'check_permission'));
    }

    public function testItTreatsAnUnrelatedUndefinedTableAsAQueryFailure(): void
    {
        $exception = new FakePdoException('relation "documents" does not exist', '42P01');

        self::assertInstanceOf(QueryFailed::class, Melange\map_exception($exception, 'check_permission'));
    }
}
