<?php

declare(strict_types=1);

namespace Melange\Tests\Feature;

use Fga;
use Fga\Access\AccessSet;
use Fga\Exception\UnsupportedOperation;
use Fga\Subject\Subject;
use Melange;
use Melange\Tests\TestCase;
use PDO;

use function is_string;

final class AccessFilterTest extends TestCase
{
    public function testItUsesTheGenericAccessibleObjectsFunction(): void
    {
        $set = $this->evaluator->accessSet(
            $this->user('alice'),
            Fga\Action\of('can_read'),
            Fga\Resource\type('document'),
        );

        self::assertStringContainsString('accessible_objects', $set->sql);
        self::assertSame(['d1', 'd3'], $this->ids($set));
    }

    public function testItUsesTheGeneratedPerRelationFunction(): void
    {
        $evaluator = $this->makeEvaluator(Melange\Config\of(accessibleFunctions: [
            'document.can_read' => 'accessible_document_can_read',
        ]));

        $set = $evaluator->accessSet($this->user('alice'), Fga\Action\of('can_read'), Fga\Resource\type('document'));

        self::assertStringContainsString('accessible_document_can_read', $set->sql);
        self::assertSame(['d1', 'd3'], $this->ids($set));
    }

    public function testItQualifiesTheFunctionsWithTheConfiguredSchema(): void
    {
        $evaluator = $this->makeEvaluator(Melange\Config\of(databaseSchema: 'public'));

        $set = $evaluator->accessSet($this->user('alice'), Fga\Action\of('can_read'), Fga\Resource\type('document'));

        self::assertStringContainsString('"public"."accessible_objects"', $set->sql);
        self::assertSame(['d1', 'd3'], $this->ids($set));
    }

    public function testItRejectsContextualTuples(): void
    {
        $alice = $this->user('alice');
        $document = Fga\Resource\of('document', 'd1');

        $this->expectException(UnsupportedOperation::class);

        (void) $this->evaluator->accessSet(
            $alice,
            Fga\Action\of('can_read'),
            Fga\Resource\type('document'),
            Fga\Options\of([
                Fga\Options\contextual_tuple($alice, 'editor', $document),
            ]),
        );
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

    private function user(string $id): Subject
    {
        return Fga\Subject\of('user', $id);
    }
}
