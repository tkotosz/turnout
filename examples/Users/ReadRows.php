<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

use Pipeline\NoThrow;

/** The records of an import. */
final class ReadRows
{
    /** @return list<Row> */
    #[NoThrow]
    public function __invoke(Request $request): array
    {
        $rows = [];
        foreach ($request->rows as $row) {
            $rows[] = new Row($row['name'] ?? '', $row['email'] ?? '');
        }

        return $rows;
    }
}
