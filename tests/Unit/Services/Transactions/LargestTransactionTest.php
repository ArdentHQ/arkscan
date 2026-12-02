<?php

declare(strict_types=1);

use App\Models\Block;
use App\Models\Transaction;
use App\Services\Blocks\SettledBlock;
use App\Services\Cache\TransactionCache;
use App\Services\Transactions\LargestTransaction;

it('should return null without transactions', function () {
    expect((new LargestTransaction())->current())->toBeNull();
});

it('should find the largest transaction when the chain is shorter than the recent window', function () {
    Block::factory()->create(['height' => 1, 'timestamp' => 100]);

    Transaction::factory()->transfer()->create(['block_id' => Block::first()->id, 'amount' => 1e8]);
    $largest = Transaction::factory()->transfer()->create(['block_id' => Block::first()->id, 'amount' => 5 * 1e8]);

    expect((new LargestTransaction())->current()->id)->toBe($largest->id);
});

it('should keep the settled largest transaction and compare it with recent ones', function () {
    Block::factory()->create(['height' => 5, 'timestamp' => 100]);
    Block::factory()->create(['height' => SettledBlock::RECENT_BLOCKS + 5, 'timestamp' => 1000]);

    $settled = Transaction::factory()->transfer()->create(['block_id' => Block::first()->id, 'timestamp' => 50, 'amount' => 5 * 1e8]);
    Transaction::factory()->transfer()->create(['block_id' => Block::first()->id, 'timestamp' => 500, 'amount' => 1e8]);

    $cache = new TransactionCache();

    expect((new LargestTransaction($cache))->current()->id)->toBe($settled->id);
    expect($cache->getSettledLargest())->toBe([
        'timestamp' => 100,
        'id'        => $settled->id,
        'amount'    => (string) intval(5 * 1e8),
    ]);

    $recent = Transaction::factory()->transfer()->create(['block_id' => Block::first()->id, 'timestamp' => 600, 'amount' => 10 * 1e8]);

    expect((new LargestTransaction($cache))->current()->id)->toBe($recent->id);
    expect($cache->getSettledLargest()['id'])->toBe($settled->id);
});

it('should only search newly settled transactions', function () {
    Block::factory()->create(['height' => 5, 'timestamp' => 100]);
    Block::factory()->create(['height' => SettledBlock::RECENT_BLOCKS + 5, 'timestamp' => 1000]);

    $stored = Transaction::factory()->transfer()->create(['block_id' => Block::first()->id, 'timestamp' => 10, 'amount' => 1e8]);
    Transaction::factory()->transfer()->create(['block_id' => Block::first()->id, 'timestamp' => 20, 'amount' => 5 * 1e8]);

    $cache = new TransactionCache();
    $cache->setSettledLargest([
        'timestamp' => 100,
        'id'        => $stored->id,
        'amount'    => (string) intval(50 * 1e8),
    ]);

    expect((new LargestTransaction($cache))->current()->id)->toBe($stored->id);
});

it('should extend the stored settled largest transaction with newly settled transactions', function () {
    Block::factory()->create(['height' => 5, 'timestamp' => 100]);
    Block::factory()->create(['height' => SettledBlock::RECENT_BLOCKS + 5, 'timestamp' => 1000]);

    $stored = Transaction::factory()->transfer()->create(['block_id' => Block::first()->id, 'timestamp' => 10, 'amount' => 1e8]);
    $newer  = Transaction::factory()->transfer()->create(['block_id' => Block::first()->id, 'timestamp' => 80, 'amount' => 5 * 1e8]);

    $cache = new TransactionCache();
    $cache->setSettledLargest([
        'timestamp' => 50,
        'id'        => $stored->id,
        'amount'    => (string) intval(1e8),
    ]);

    expect((new LargestTransaction($cache))->current()->id)->toBe($newer->id);
    expect($cache->getSettledLargest())->toBe([
        'timestamp' => 100,
        'id'        => $newer->id,
        'amount'    => (string) intval(5 * 1e8),
    ]);
});

it('should return null without transactions when blocks are settled', function () {
    Block::factory()->create(['height' => 5, 'timestamp' => 100]);
    Block::factory()->create(['height' => SettledBlock::RECENT_BLOCKS + 5, 'timestamp' => 1000]);

    $cache = new TransactionCache();

    expect((new LargestTransaction($cache))->current())->toBeNull();
    expect($cache->getSettledLargest())->toBe([
        'timestamp' => 100,
        'id'        => null,
        'amount'    => '0',
    ]);
});
