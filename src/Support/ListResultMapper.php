<?php

declare(strict_types=1);

namespace Fga\Melange\Support;

use Fga\Data\ListResult;

use function is_string;

/**
 * Map a Melange list result to a ListResult.
 */
final class ListResultMapper
{
    /**
     * @param list<array<string, mixed>> $rows
     */
    public static function fromRows(array $rows, string $idColumn): ListResult
    {
        $ids = [];
        $nextCursor = null;

        foreach ($rows as $row) {
            $id = $row[$idColumn] ?? null;
            if (is_string($id)) {
                $ids[] = $id;
            }

            $cursor = $row['next_cursor'] ?? null;
            if (is_string($cursor)) {
                $nextCursor = $cursor;
            }
        }

        return new ListResult($ids, $nextCursor);
    }
}
