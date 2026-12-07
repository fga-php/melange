<?php

declare(strict_types=1);

namespace Melange\Tests\Feature;

use Fga;
use Fga\Exception\UnsupportedOperation;
use Fga\Options\RequestExtension;
use Fga\Page\PageRequest;
use Fga\Resource\Resource;
use Fga\Subject\Subject;
use Melange\Tests\TestCase;

use function array_map;

final class SearchTest extends TestCase
{
    public function testItSearchesTheResourcesASubjectCanRead(): void
    {
        $result = $this->evaluator->searchResources($this->resourceRequest('alice', 'can_read'));

        self::assertSame(['d1', 'd3'], $this->resourceIds($result->results));
        self::assertNull($result->page);
    }

    public function testItPaginatesTheResourceSearch(): void
    {
        $first = $this->evaluator->searchResources($this->resourceRequest(
            'alice',
            'can_read',
            new PageRequest(limit: 1),
        ));

        self::assertSame(['d1'], $this->resourceIds($first->results));
        self::assertSame('d1', $first->page?->nextCursor);
        self::assertSame(1, $first->page?->count);

        $second = $this->evaluator->searchResources($this->resourceRequest(
            'alice',
            'can_read',
            new PageRequest(cursor: $first->page?->nextCursor, limit: 1),
        ));

        self::assertSame(['d3'], $this->resourceIds($second->results));
        self::assertNull($second->page);
    }

    public function testItSearchesTheSubjectsThatCanReadAnObject(): void
    {
        $result = $this->evaluator->searchSubjects(Fga\Search\subject_request(
            Fga\Subject\type('user'),
            Fga\Action\of('can_read'),
            $this->document('d1'),
        ));

        self::assertSame(['alice', 'bob'], $this->subjectIds($result->results));
    }

    public function testItSearchesDirectEditors(): void
    {
        $result = $this->evaluator->searchResources($this->resourceRequest('carol', 'can_read'));

        self::assertSame(['d2', 'd3'], $this->resourceIds($result->results));
    }

    public function testContextualTuplesWorkWithSearches(): void
    {
        $alice = $this->user('alice');
        $document = $this->document('d2');

        $result = $this->evaluator->searchResources(Fga\Search\resource_request(
            $alice,
            Fga\Action\of('can_read'),
            Fga\Resource\type('document'),
            options: Fga\Options\of([
                Fga\Options\contextual_tuple($alice, 'editor', $document),
            ]),
        ));

        self::assertContains('d2', $this->resourceIds($result->results));
    }

    public function testItRejectsSearchContext(): void
    {
        $this->expectException(UnsupportedOperation::class);

        (void) $this->evaluator->searchResources(Fga\Search\resource_request(
            $this->user('alice'),
            Fga\Action\of('can_read'),
            Fga\Resource\type('document'),
            context: ['ip' => '127.0.0.1'],
        ));
    }

    public function testItRejectsSearchProperties(): void
    {
        $this->expectException(UnsupportedOperation::class);

        (void) $this->evaluator->searchResources(Fga\Search\resource_request(Fga\Subject\of('user', 'alice', [
            'department' => 'Sales',
        ]), Fga\Action\of('can_read'), Fga\Resource\type('document')));
    }

    public function testItRejectsSearchExtensions(): void
    {
        $this->expectException(UnsupportedOperation::class);

        (void) $this->evaluator->searchResources(Fga\Search\resource_request(
            $this->user('alice'),
            Fga\Action\of('can_read'),
            Fga\Resource\type('document'),
            options: Fga\Options\of(extensions: ['test' => new class implements RequestExtension {}]),
        ));
    }

    public function testItDoesNotImplementActionSearch(): void
    {
        self::assertNotInstanceOf(Fga\ActionSearcher::class, $this->evaluator);
    }

    private function resourceRequest(
        string $user,
        string $action,
        ?PageRequest $page = null,
    ): Fga\Search\ResourceSearchRequest {
        return Fga\Search\resource_request(
            $this->user($user),
            Fga\Action\of($action),
            Fga\Resource\type('document'),
            page: $page,
        );
    }

    private function user(string $id): Subject
    {
        return Fga\Subject\of('user', $id);
    }

    private function document(string $id): Resource
    {
        return Fga\Resource\of('document', $id);
    }

    /**
     * @param list<Resource> $resources
     * @return list<string>
     */
    private function resourceIds(array $resources): array
    {
        return array_map(static fn(Resource $resource): string => $resource->id, $resources);
    }

    /**
     * @param list<Subject> $subjects
     * @return list<string>
     */
    private function subjectIds(array $subjects): array
    {
        return array_map(static fn(Subject $subject): string => $subject->id, $subjects);
    }
}
