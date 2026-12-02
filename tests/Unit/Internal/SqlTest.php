<?php

declare(strict_types=1);

namespace Melange\Tests\Unit\Internal;

use Melange;
use PHPUnit\Framework\TestCase;

final class SqlTest extends TestCase
{
    public function testItQuotesIdentifiers(): void
    {
        self::assertSame('"simple"', Melange\Internal\Sql\quoted_identifier('simple'));
        self::assertSame('"has""quote"', Melange\Internal\Sql\quoted_identifier('has"quote'));
    }

    public function testItQualifiesIdentifiers(): void
    {
        self::assertSame('check_permission', Melange\Internal\Sql\qualified_identifier('check_permission', ''));
        self::assertSame('"authz"."check_permission"', Melange\Internal\Sql\qualified_identifier(
            'check_permission',
            'authz',
        ));
    }

    public function testItQuotesLiterals(): void
    {
        self::assertSame("'alice'", Melange\Internal\Sql\quoted_literal('alice'));
        self::assertSame("'O''Brien'", Melange\Internal\Sql\quoted_literal("O'Brien"));
        self::assertSame(" E'path\\\\to'", Melange\Internal\Sql\quoted_literal('path\to'));
        self::assertSame(" E'O''\\\\Brien'", Melange\Internal\Sql\quoted_literal("O'\\Brien"));
    }

    public function testItEncodesPostgresArrays(): void
    {
        self::assertSame('{"alice","bob"}', Melange\Internal\Sql\postgres_array(['alice', 'bob']));
        self::assertSame('{"a\\"b","c\\\\d"}', Melange\Internal\Sql\postgres_array(['a"b', 'c\\d']));
        self::assertSame('{}', Melange\Internal\Sql\postgres_array([]));
    }
}
