<?php

declare(strict_types=1);

namespace Fga\Melange\Tests\Unit;

use Fga\Exceptions\MissingFunction;
use Fga\Exceptions\MissingTuplesView;
use Fga\Exceptions\QueryFailed;
use Fga\Exceptions\RelationNotExposed;
use Fga\Exceptions\ResolutionTooComplex;
use Fga\Melange\MelangeConfig;
use Fga\Melange\Support\ExceptionMapper;
use Fga\Melange\Support\Identifier;
use Fga\Melange\Support\JsonDecoder;
use Fga\Melange\Support\ListResultMapper;
use Fga\Melange\Support\Literal;
use Fga\Melange\Support\PostgresArray;
use Fga\Melange\Support\SqlState;
use Fga\Melange\Tests\Support\FakePdoException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SupportTest extends TestCase
{
    public function testItQuotesIdentifiers(): void
    {
        self::assertSame('"simple"', Identifier::quote('simple'));
        self::assertSame('"has""quote"', Identifier::quote('has"quote'));
    }

    public function testItQualifiesIdentifiers(): void
    {
        self::assertSame('check_permission', Identifier::qualify('check_permission', ''));
        self::assertSame('"authz"."check_permission"', Identifier::qualify('check_permission', 'authz'));
    }

    public function testItQuotesLiterals(): void
    {
        self::assertSame("'alice'", Literal::quote('alice'));
        self::assertSame("'O''Brien'", Literal::quote("O'Brien"));
        self::assertSame(" E'path\\\\to'", Literal::quote('path\to'));
        self::assertSame(" E'O''\\\\Brien'", Literal::quote("O'\\Brien"));
    }

    public function testItEncodesPostgresArrays(): void
    {
        self::assertSame('{"alice","bob"}', PostgresArray::literal(['alice', 'bob']));
        self::assertSame('{"a\\"b","c\\\\d"}', PostgresArray::literal(['a"b', 'c\\d']));
        self::assertSame('{}', PostgresArray::literal([]));
    }

    public function testMelangeConfigResolvesFunctions(): void
    {
        $config = new MelangeConfig(databaseSchema: 'authz', accessibleFunctions: [
            'document.can_read' => 'accessible_document_can_read',
        ]);

        self::assertSame('"authz"."check_permission"', $config->function('check_permission'));
        self::assertSame('accessible_document_can_read', $config->accessibleFunction('document', 'can_read'));
        self::assertNull($config->accessibleFunction('document', 'can_write'));
    }

    public function testItMapsListRows(): void
    {
        $result = ListResultMapper::fromRows([
            ['object_id' => 'a', 'next_cursor' => 'a'],
            ['object_id' => 'b', 'next_cursor' => null],
            ['object_id' => null, 'next_cursor' => null],
        ], 'object_id');

        self::assertSame(['a', 'b'], $result->ids);
        self::assertSame('a', $result->nextCursor);
    }

    public function testItDecodesJson(): void
    {
        self::assertSame(['a' => 1], JsonDecoder::decode('{"a":1}', 'test'));
    }

    public function testItRejectsInvalidJson(): void
    {
        $this->expectException(QueryFailed::class);

        JsonDecoder::decode('{invalid', 'test');
    }

    public function testItRejectsNonStringJson(): void
    {
        $this->expectException(QueryFailed::class);

        JsonDecoder::decode(null, 'test');
    }

    public function testItReadsTheSqlState(): void
    {
        self::assertSame('M2002', SqlState::from(new FakePdoException('boom', 'M2002')));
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
        self::assertInstanceOf($expected, ExceptionMapper::map($exception, 'check_permission'));
    }

    public function testItTreatsAnUnrelatedUndefinedTableAsAQueryFailure(): void
    {
        $exception = new FakePdoException('relation "documents" does not exist', '42P01');

        self::assertInstanceOf(QueryFailed::class, ExceptionMapper::map($exception, 'check_permission'));
    }
}
