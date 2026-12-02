<?php

declare(strict_types=1);

use App\Models\Block;
use App\Services\Blocks\SettledBlock;

it('should return null when the chain is shorter than the recent window', function () {
    Block::factory()->create(['height' => SettledBlock::RECENT_BLOCKS, 'timestamp' => 100]);

    expect(SettledBlock::timestamp())->toBeNull();
});

it('should return the timestamp of the block before the recent window', function () {
    Block::factory()->create(['height' => 5, 'timestamp' => 100]);
    Block::factory()->create(['height' => SettledBlock::RECENT_BLOCKS + 5, 'timestamp' => 1000]);

    expect(SettledBlock::timestamp())->toBe(100);
    expect(SettledBlock::tipTimestamp())->toBe(1000);
});
