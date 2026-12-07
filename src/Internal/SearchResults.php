<?php

declare(strict_types=1);

namespace Melange\Internal;

use Fga\Page\PageInfo;
use Fga\Resource\Resource;
use Fga\Search\ResourceSearchResult;
use Fga\Search\SubjectSearchResult;
use Fga\Subject\Subject;

use function array_last;
use function count;
use function is_array;
use function is_string;

/**
 * Map Melange list rows to the core search result objects.
 *
 * @internal
 */
final class SearchResults
{
    /**
     * @param list<array<string, mixed>> $rows
     */
    public static function resources(array $rows, string $type): ResourceSearchResult
    {
        $resources = [];

        foreach ($rows as $row) {
            $id = $row['object_id'] ?? null;

            if (is_string($id)) {
                $resources[] = new Resource($type, $id);
            }
        }

        return new ResourceSearchResult($resources, self::pageInfo($rows, count($resources)));
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    public static function subjects(array $rows, string $type): SubjectSearchResult
    {
        $subjects = [];

        foreach ($rows as $row) {
            $id = $row['subject_id'] ?? null;

            if (is_string($id)) {
                $subjects[] = new Subject($type, $id);
            }
        }

        return new SubjectSearchResult($subjects, self::pageInfo($rows, count($subjects)));
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private static function pageInfo(array $rows, int $count): ?PageInfo
    {
        $last = array_last($rows);

        if (!is_array($last)) {
            return null;
        }

        $next = $last['next_cursor'] ?? null;

        if (!is_string($next)) {
            return null;
        }

        return new PageInfo($next, count: $count);
    }
}
