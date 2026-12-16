<?php

declare(strict_types=1);

use App\Models\Block;
use App\Services\Blocks\SettledBlock;

it('should return null without blocks', function () {
    expect(SettledBlock::timestamp())->toBeNull();
    expect(SettledBlock::tipTimestamp())->toBe(0);
});

it('should return null when the chain is shorter than the recent window', function () {
    Block::factory()->create(['number' => SettledBlock::RECENT_BLOCKS, 'timestamp' => 100]);

    expect(SettledBlock::timestamp())->toBeNull();
    expect(SettledBlock::tipTimestamp())->toBe(100);
});

it('should return the timestamp of the block before the recent window', function () {
    Block::factory()->create(['number' => 5, 'timestamp' => 100]);
    Block::factory()->create(['number' => 6, 'timestamp' => 200]);
    Block::factory()->create(['number' => SettledBlock::RECENT_BLOCKS + 5, 'timestamp' => 1000]);

    expect(SettledBlock::timestamp())->toBe(100);
    expect(SettledBlock::tipTimestamp())->toBe(1000);
});

it('should return null when the block before the recent window is missing', function () {
    Block::factory()->create(['number' => 4, 'timestamp' => 100]);
    Block::factory()->create(['number' => SettledBlock::RECENT_BLOCKS + 5, 'timestamp' => 1000]);

    expect(SettledBlock::timestamp())->toBeNull();
});
