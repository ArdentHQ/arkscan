<?php

declare(strict_types=1);

namespace App\Services\Blocks;

use App\Models\Block;

final class SettledBlock
{
    // Blocks within this distance of the chain tip can still be rolled back, so aggregates keep re-reading them
    public const RECENT_BLOCKS = 10000;

    /**
     * Timestamp (ms) of the newest block that is considered final, or null when the chain is shorter than the recent window.
     */
    public static function timestamp(): ?int
    {
        $tipNumber = (int) Block::query()->toBase()->max('number');
        if ($tipNumber <= self::RECENT_BLOCKS) {
            return null;
        }

        $timestamp = Block::query()
            ->toBase()
            ->where('number', $tipNumber - self::RECENT_BLOCKS)
            ->value('timestamp');

        return $timestamp === null ? null : (int) $timestamp;
    }

    public static function tipTimestamp(): int
    {
        return (int) Block::query()->toBase()->max('timestamp');
    }
}
