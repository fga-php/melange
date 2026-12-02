<?php

declare(strict_types=1);

namespace Melange\Tests\Unit\Config;

use Melange;
use PHPUnit\Framework\TestCase;

final class ConfigTest extends TestCase
{
    public function testConfigResolvesFunctions(): void
    {
        $config = Melange\Config\of(databaseSchema: 'authz', accessibleFunctions: [
            'document.can_read' => 'accessible_document_can_read',
        ]);

        self::assertSame('"authz"."check_permission"', Melange\Config\function_name($config, 'check_permission'));
        self::assertSame('accessible_document_can_read', Melange\Config\accessible_function(
            $config,
            'document',
            'can_read',
        ));
        self::assertNull(Melange\Config\accessible_function($config, 'document', 'can_write'));
    }
}
