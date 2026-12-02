<?php

declare(strict_types=1);

use App\Enums\StatsTransactionType;
use App\Facades\Network;
use App\Models\Block;
use App\Models\Transaction;
use App\Services\Blocks\SettledBlock;
use App\Services\Cache\TransactionCache;
use App\Services\Transactions\TransactionTotals;
use Carbon\Carbon;

function totalsMonth(int $timestamp): string
{
    return Carbon::createFromTimestamp(Network::epoch()->timestamp + $timestamp, 'UTC')->format('Y-m');
}

function totalsTransaction(array $attributes = []): Transaction
{
    return Transaction::factory()->transfer()->create(array_merge(['block_id' => Block::first()->id], $attributes));
}

function totalsMonthData(array $overrides = []): array
{
    return array_merge([
        'count'        => 0,
        'amount'       => '0',
        'fee'          => '0',
        'multipayment' => '0',
        'blocks'       => 0,
    ], $overrides);
}

it('should aggregate everything when the chain is shorter than the recent window', function () {
    Block::factory()->create(['height' => 1, 'timestamp' => 100]);

    totalsTransaction(['timestamp' => 100, 'amount' => 10 * 1e8, 'fee' => 1e8]);
    Transaction::factory()->multiPayment()->create([
        'block_id'  => Block::first()->id,
        'timestamp' => 100,
        'amount'    => 0,
        'fee'       => 1e8,
        'asset'     => ['payments' => [['recipientId' => 'a', 'amount' => 3 * 1e8], ['recipientId' => 'b', 'amount' => 2 * 1e8]]],
    ]);

    $totals = (new TransactionTotals())->current();

    expect($totals['months'])->toBe([
        totalsMonth(100) => totalsMonthData([
            'count'        => 2,
            'amount'       => (string) intval(10 * 1e8),
            'fee'          => (string) intval(2 * 1e8),
            'multipayment' => (string) intval(5 * 1e8),
            'blocks'       => 1,
        ]),
    ]);
    expect($totals['types'][StatsTransactionType::TRANSFER])->toBe(1);
    expect($totals['types'][StatsTransactionType::MULTIPAYMENT])->toBe(1);
    expect((new TransactionCache())->getSettledTotals())->toBeNull();
});

it('should store settled totals and add the recent transactions on top', function () {
    Block::factory()->create(['height' => 5, 'timestamp' => 100]);
    Block::factory()->create(['height' => SettledBlock::RECENT_BLOCKS + 5, 'timestamp' => 1000]);

    totalsTransaction(['timestamp' => 50, 'amount' => 1e8, 'fee' => 1e8]);
    totalsTransaction(['timestamp' => 500, 'amount' => 1e8, 'fee' => 1e8]);

    $totals = (new TransactionTotals())->current();

    $settled = (new TransactionCache())->getSettledTotals();

    expect($settled['timestamp'])->toBe(100);
    expect(collect($settled['months'])->sum('count'))->toBe(1);
    expect($settled['types'][StatsTransactionType::TRANSFER])->toBe(1);

    expect(collect($totals['months'])->sum('count'))->toBe(2);
    expect(collect($totals['months'])->sum('blocks'))->toBe(2);
    expect($totals['types'][StatsTransactionType::TRANSFER])->toBe(2);
});

it('should only add newly settled transactions to the stored totals', function () {
    Block::factory()->create(['height' => 5, 'timestamp' => 100]);
    Block::factory()->create(['height' => 200, 'timestamp' => 300]);
    Block::factory()->create(['height' => SettledBlock::RECENT_BLOCKS + 200, 'timestamp' => 1000]);

    totalsTransaction(['timestamp' => 50]);
    totalsTransaction(['timestamp' => 250]);
    totalsTransaction(['timestamp' => 500]);

    $cache = new TransactionCache();
    $cache->setSettledTotals([
        'timestamp' => 100,
        'months'    => [totalsMonth(50) => totalsMonthData(['count' => 40])],
        'types'     => [StatsTransactionType::TRANSFER => 40],
    ]);

    $totals = (new TransactionTotals($cache))->current();

    expect($cache->getSettledTotals()['timestamp'])->toBe(300);
    expect(collect($cache->getSettledTotals()['months'])->sum('count'))->toBe(41);
    expect(collect($totals['months'])->sum('count'))->toBe(42);
    expect($totals['types'][StatsTransactionType::TRANSFER])->toBe(42);
});

it('should rebuild the settled totals when they are ahead of the chain', function () {
    Block::factory()->create(['height' => 5, 'timestamp' => 100]);
    Block::factory()->create(['height' => SettledBlock::RECENT_BLOCKS + 5, 'timestamp' => 1000]);

    totalsTransaction(['timestamp' => 50]);

    $cache = new TransactionCache();
    $cache->setSettledTotals([
        'timestamp' => 5000,
        'months'    => [totalsMonth(50) => totalsMonthData(['count' => 40])],
        'types'     => [StatsTransactionType::TRANSFER => 40],
    ]);

    $totals = (new TransactionTotals($cache))->current();

    expect($cache->getSettledTotals()['timestamp'])->toBe(100);
    expect(collect($totals['months'])->sum('count'))->toBe(1);
    expect($totals['types'][StatsTransactionType::TRANSFER])->toBe(1);
});
