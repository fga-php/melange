<?php

declare(strict_types=1);

namespace Melange\Tests\Feature;

use Fga\AccessSet;
use Fga\ObjectRef;
use Melange;
use Melange\Tests\TestCase;
use PDO;

use function is_string;

final class AccessFilterTest extends TestCase
{
    public function testItUsesTheGenericAccessibleObjectsFunction(): void
    {
        $set = $this->checker->accessSet($this->user('alice'), 'can_read', 'document');

        self::assertStringContainsString('accessible_objects', $set->sql);
        self::assertSame(['d1', 'd3'], $this->ids($set));
    }

    public function testItUsesTheGeneratedPerRelationFunction(): void
    {
        $checker = $this->makeChecker(new Melange\Config(accessibleFunctions: [
            'document.can_read' => 'accessible_document_can_read',
        ]));

        $set = $checker->accessSet($this->user('alice'), 'can_read', 'document');

        self::assertStringContainsString('accessible_document_can_read', $set->sql);
        self::assertSame(['d1', 'd3'], $this->ids($set));
    }

    public function testItQualifiesTheFunctionsWithTheConfiguredSchema(): void
    {
        $checker = $this->makeChecker(new Melange\Config(databaseSchema: 'public'));

        $set = $checker->accessSet($this->user('alice'), 'can_read', 'document');

        self::assertStringContainsString('"public"."accessible_objects"', $set->sql);
        self::assertSame(['d1', 'd3'], $this->ids($set));
    }

    /**
     * @return list<string>
     */
    private function ids(AccessSet $set): array
    {
        $statement = $this->pdo->prepare('SELECT object_id FROM (' . $set->sql . ') AS accessible ORDER BY object_id');
        $statement->execute($set->bindings);

        $ids = [];
        foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $id) {
            if (!is_string($id)) {
                continue;
            }

            $ids[] = $id;
        }

        return $ids;
    }

    private function user(string $id): ObjectRef
    {
        return ObjectRef::of('user', $id);
    }
}
