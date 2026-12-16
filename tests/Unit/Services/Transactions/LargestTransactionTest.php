<?php

declare(strict_types=1);

use App\Models\Block;
use App\Models\Transaction;
use App\Services\BigNumber;
use App\Services\Blocks\SettledBlock;
use App\Services\Cache\TransactionCache;
use App\Services\Transactions\LargestTransaction;

// Settled block at 100, chain tip at 1000
function largestSettledChain(): void
{
    Block::factory()->create(['number' => 5, 'timestamp' => 100]);
    Block::factory()->create(['number' => SettledBlock::RECENT_BLOCKS + 5, 'timestamp' => 1000]);
}

function largestTransaction(int $timestamp, float|string $value): Transaction
{
    return Transaction::factory()->transfer()->create([
        'block_hash' => Block::first()->hash,
        'timestamp'  => $timestamp,
        'value'      => BigNumber::new($value),
    ]);
}

function largestAmount(float $value): string
{
    return (string) BigNumber::new($value)->valueOf()->toBigInteger();
}

it('should return null without transactions', function () {
    expect((new LargestTransaction())->current())->toBeNull();
});

it('should find the largest transaction when the chain is shorter than the recent window', function () {
    Block::factory()->create(['number' => 1, 'timestamp' => 100]);

    largestTransaction(100, 1e18);
    $largest = largestTransaction(100, 5 * 1e18);

    $cache = new TransactionCache();

    expect((new LargestTransaction($cache))->current()->hash)->toBe($largest->hash);
    expect($cache->getSettledLargest())->toBeNull();
});

it('should keep the settled largest transaction and compare it with recent ones', function () {
    largestSettledChain();

    $settled = largestTransaction(50, 5 * 1e18);
    largestTransaction(500, 1e18);

    $cache = new TransactionCache();

    expect((new LargestTransaction($cache))->current()->hash)->toBe($settled->hash);
    expect($cache->getSettledLargest())->toBe([
        'timestamp' => 100,
        'hash'      => $settled->hash,
        'amount'    => largestAmount(5 * 1e18),
    ]);

    $recent = largestTransaction(600, 10 * 1e18);

    expect((new LargestTransaction($cache))->current()->hash)->toBe($recent->hash);
    expect($cache->getSettledLargest()['hash'])->toBe($settled->hash);
});

it('should fall back to the settled largest transaction when a recent one is rolled back', function () {
    largestSettledChain();

    $settled = largestTransaction(50, 5 * 1e18);
    $recent  = largestTransaction(600, 10 * 1e18);

    $cache = new TransactionCache();

    expect((new LargestTransaction($cache))->current()->hash)->toBe($recent->hash);

    $recent->delete();

    expect((new LargestTransaction($cache))->current()->hash)->toBe($settled->hash);
});

it('should prefer the newest transaction when amounts are equal', function () {
    largestSettledChain();

    largestTransaction(40, 5 * 1e18);
    $newestSettled = largestTransaction(50, 5 * 1e18);

    $cache = new TransactionCache();

    expect((new LargestTransaction($cache))->current()->hash)->toBe($newestSettled->hash);
    expect($cache->getSettledLargest()['hash'])->toBe($newestSettled->hash);

    $recent = largestTransaction(600, 5 * 1e18);

    expect((new LargestTransaction($cache))->current()->hash)->toBe($recent->hash);
});

it('should only search newly settled transactions', function () {
    largestSettledChain();

    $stored = largestTransaction(10, 1e18);
    largestTransaction(20, 5 * 1e18);

    $cache = new TransactionCache();
    $cache->setSettledLargest([
        'timestamp' => 100,
        'hash'      => $stored->hash,
        'amount'    => largestAmount(50 * 1e18),
    ]);

    expect((new LargestTransaction($cache))->current()->hash)->toBe($stored->hash);
});

it('should extend the stored settled largest transaction with newly settled transactions', function () {
    largestSettledChain();

    $stored = largestTransaction(10, 1e18);
    $newer  = largestTransaction(80, 5 * 1e18);

    $cache = new TransactionCache();
    $cache->setSettledLargest([
        'timestamp' => 50,
        'hash'      => $stored->hash,
        'amount'    => largestAmount(1e18),
    ]);

    expect((new LargestTransaction($cache))->current()->hash)->toBe($newer->hash);
    expect($cache->getSettledLargest())->toBe([
        'timestamp' => 100,
        'hash'      => $newer->hash,
        'amount'    => largestAmount(5 * 1e18),
    ]);
});

it('should rebuild the settled largest transaction when it is ahead of the chain', function () {
    largestSettledChain();

    $largest = largestTransaction(50, 1e18);

    $cache = new TransactionCache();
    $cache->setSettledLargest([
        'timestamp' => 5000,
        'hash'      => 'missing',
        'amount'    => largestAmount(50 * 1e18),
    ]);

    expect((new LargestTransaction($cache))->current()->hash)->toBe($largest->hash);
    expect($cache->getSettledLargest())->toBe([
        'timestamp' => 100,
        'hash'      => $largest->hash,
        'amount'    => largestAmount(1e18),
    ]);
});

it('should compare amounts beyond the float precision', function () {
    largestSettledChain();

    largestTransaction(50, '100000000000000000000000000');
    $recent = largestTransaction(600, '100000000000000000000000001');

    expect((new LargestTransaction())->current()->hash)->toBe($recent->hash);
});

it('should return null without transactions when blocks are settled', function () {
    largestSettledChain();

    $cache = new TransactionCache();

    expect((new LargestTransaction($cache))->current())->toBeNull();
    expect($cache->getSettledLargest())->toBe([
        'timestamp' => 100,
        'hash'      => null,
        'amount'    => '0',
    ]);
});
