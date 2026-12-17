<?php

declare(strict_types=1);

use App\Models\Block;
use App\Services\Blocks\BlockRange;

it('should have no range without blocks', function () {
    expect(BlockRange::get())->toBeNull();
    expect(BlockRange::count())->toBe(0);
});

it('should count from the genesis block', function () {
    foreach (range(0, 9) as $number) {
        Block::factory()->create(['number' => $number]);
    }

    expect(BlockRange::get())->toBe(['first' => 0, 'last' => 9]);
    expect(BlockRange::count())->toBe(10);
});

it('should count from the first stored block when older ones are missing', function () {
    foreach (range(25_779_483, 25_779_492) as $number) {
        Block::factory()->create(['number' => $number]);
    }

    expect(BlockRange::get())->toBe(['first' => 25_779_483, 'last' => 25_779_492]);
    expect(BlockRange::count())->toBe(10);
});

it('should count a single block', function () {
    Block::factory()->create(['number' => 7]);

    expect(BlockRange::count())->toBe(1);
});
