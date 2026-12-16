<?php

declare(strict_types=1);

namespace App\Services\Blocks;

use App\Models\Block;

final class BlockRange
{
    /**
     * Blocks are stored without gaps, so the first and last numbers give the count
     * without scanning the table.
     *
     * @return array{first: int, last: int}|null
     */
    public static function get(): ?array
    {
        /** @var object{first: int|string|null, last: int|string|null}|null $range */
        $range = Block::query()
            ->toBase()
            ->selectRaw('MIN(number) AS first')
            ->selectRaw('MAX(number) AS last')
            ->first();

        if ($range === null || $range->first === null || $range->last === null) {
            return null;
        }

        return [
            'first' => (int) $range->first,
            'last'  => (int) $range->last,
        ];
    }

    public static function count(): int
    {
        $range = self::get();

        if ($range === null) {
            return 0;
        }

        return $range['last'] - $range['first'] + 1;
    }
}
