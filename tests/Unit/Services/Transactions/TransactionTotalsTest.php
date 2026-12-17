<?php

declare(strict_types=1);

use App\Enums\StatsTransactionType;
use App\Models\Block;
use App\Models\MultiPayment;
use App\Models\Transaction;
use App\Services\BigNumber;
use App\Services\Blocks\SettledBlock;
use App\Services\Cache\TransactionCache;
use App\Services\Transactions\TransactionTotals;
use Carbon\Carbon;

function totalsTimestamp(string $date): int
{
    return Carbon::parse($date, 'UTC')->getTimestampMs();
}

function totalsBlock(int $number, string $date): Block
{
    return Block::factory()->create([
        'number'    => $number,
        'timestamp' => totalsTimestamp($date),
    ]);
}

// Settled block on 2024-01-10, chain tip on 2024-03-10
function totalsSettledChain(): void
{
    totalsBlock(5, '2024-01-10 00:00:00');
    totalsBlock(SettledBlock::RECENT_BLOCKS + 5, '2024-03-10 00:00:00');
}

function totalsTransaction(string $date, array $attributes = []): Transaction
{
    return Transaction::factory()->transfer()->create(array_merge([
        'block_hash' => Block::first()->hash,
        'timestamp'  => totalsTimestamp($date),
        'value'      => 1e18,
        'gas_price'  => 5,
        'gas_used'   => 21000,
    ], $attributes));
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

it('should return empty totals without data', function () {
    $totals = (new TransactionTotals())->current();

    expect($totals['months'])->toBe([]);
    expect($totals['types'])->each->toBe(0);
    expect((new TransactionCache())->getSettledTotals())->toBeNull();
});

it('should aggregate everything when the chain is shorter than the recent window', function () {
    totalsBlock(1, '2024-01-05 00:00:00');

    $recipient = '0x5c038505a35f9D20435EDafa79A4F8Bbc643BB86';

    totalsTransaction('2024-01-05 00:00:00', ['value' => 10 * 1e18, 'gas_price' => 5, 'gas_used' => 21000]);

    $multipayment = Transaction::factory()
        ->multiPayment([$recipient, $recipient], [BigNumber::new(3 * 1e18), BigNumber::new(2 * 1e18)])
        ->create([
            'block_hash' => Block::first()->hash,
            'timestamp'  => totalsTimestamp('2024-01-05 00:00:00'),
            'value'      => 5 * 1e18,
            'gas_price'  => 5,
            'gas_used'   => 30000,
        ]);

    MultiPayment::factory()->create(['hash' => $multipayment->hash, 'to' => $recipient, 'amount' => 3 * 1e18]);
    MultiPayment::factory()->create(['hash' => $multipayment->hash, 'to' => $recipient, 'amount' => 2 * 1e18, 'log_index' => 2]);

    $totals = (new TransactionTotals())->current();

    // The multipayment value is not counted twice: only its recipient amounts are
    expect($totals['months'])->toBe([
        '2024-01' => totalsMonthData([
            'count'        => 2,
            'amount'       => (string) BigNumber::new(10 * 1e18)->valueOf()->toBigInteger(),
            'fee'          => (string) (5 * 21000 + 5 * 30000),
            'multipayment' => (string) BigNumber::new(5 * 1e18)->valueOf()->toBigInteger(),
            'blocks'       => 1,
        ]),
    ]);
    expect($totals['types'][StatsTransactionType::TRANSFER])->toBe(1);
    expect($totals['types'][StatsTransactionType::MULTIPAYMENT])->toBe(1);
    expect((new TransactionCache())->getSettledTotals())->toBeNull();
});

it('should count transactions without gas used as zero fee', function () {
    totalsBlock(1, '2024-01-05 00:00:00');

    totalsTransaction('2024-01-05 00:00:00', ['gas_price' => 5, 'gas_used' => 0]);
    totalsTransaction('2024-01-05 00:00:00', ['gas_price' => 5, 'gas_used' => 10]);

    expect((new TransactionTotals())->current()['months']['2024-01']['fee'])->toBe('50');
});

it('should group by month in UTC from millisecond timestamps', function () {
    totalsBlock(1, '2024-01-31 23:59:59.999');
    totalsBlock(2, '2024-02-01 00:00:00');

    totalsTransaction('2024-01-31 23:59:59.999');
    totalsTransaction('2024-02-01 00:00:00');
    totalsTransaction('2024-02-01 00:00:00');

    $months = (new TransactionTotals())->current()['months'];

    expect(array_keys($months))->toBe(['2024-01', '2024-02']);
    expect($months['2024-01']['count'])->toBe(1);
    expect($months['2024-01']['blocks'])->toBe(1);
    expect($months['2024-02']['count'])->toBe(2);
    expect($months['2024-02']['blocks'])->toBe(1);
});

it('should include months that only have blocks', function () {
    totalsBlock(1, '2024-01-05 00:00:00');
    totalsBlock(2, '2024-02-05 00:00:00');

    totalsTransaction('2024-02-05 00:00:00');

    expect((new TransactionTotals())->current()['months'])->toBe([
        '2024-01' => totalsMonthData(['blocks' => 1]),
        '2024-02' => totalsMonthData([
            'count'  => 1,
            'amount' => (string) BigNumber::new(1e18)->valueOf()->toBigInteger(),
            'fee'    => (string) (5 * 21000),
            'blocks' => 1,
        ]),
    ]);
});

it('should count every transaction type', function () {
    totalsBlock(1, '2024-01-05 00:00:00');

    $attributes = ['block_hash' => Block::first()->hash, 'timestamp' => totalsTimestamp('2024-01-05 00:00:00')];

    Transaction::factory(2)->transfer()->create($attributes);
    Transaction::factory()->multiPayment(['0x5c038505a35f9D20435EDafa79A4F8Bbc643BB86'], [BigNumber::new(1e18)])->create($attributes);
    Transaction::factory(3)->vote('0x5c038505a35f9D20435EDafa79A4F8Bbc643BB86')->create($attributes);
    Transaction::factory()->unvote()->create($attributes);
    Transaction::factory()->validatorRegistration()->create($attributes);
    Transaction::factory()->validatorResignation()->create($attributes);
    Transaction::factory()->validatorUpdate()->create($attributes);
    Transaction::factory()->usernameRegistration()->create($attributes);
    Transaction::factory()->usernameResignation()->create($attributes);

    expect((new TransactionTotals())->current()['types'])->toBe([
        StatsTransactionType::TRANSFER               => 2,
        StatsTransactionType::MULTIPAYMENT           => 1,
        StatsTransactionType::VOTE                   => 3,
        StatsTransactionType::UNVOTE                 => 1,
        StatsTransactionType::VALIDATOR_REGISTRATION => 1,
        StatsTransactionType::VALIDATOR_RESIGNATION  => 1,
        StatsTransactionType::VALIDATOR_UPDATE       => 1,
        StatsTransactionType::USERNAME_REGISTRATION  => 1,
        StatsTransactionType::USERNAME_RESIGNATION   => 1,
    ]);
});

it('should store settled totals and add the recent transactions on top', function () {
    totalsSettledChain();

    totalsTransaction('2024-01-05 00:00:00');
    totalsTransaction('2024-01-10 00:00:00'); // same timestamp as the settled block
    totalsTransaction('2024-02-05 00:00:00');

    $totals = (new TransactionTotals())->current();

    $settled = (new TransactionCache())->getSettledTotals();

    expect($settled['timestamp'])->toBe(totalsTimestamp('2024-01-10 00:00:00'));
    expect(collect($settled['months'])->sum('count'))->toBe(2);
    expect(collect($settled['months'])->sum('blocks'))->toBe(1);
    expect($settled['types'][StatsTransactionType::TRANSFER])->toBe(2);

    expect($totals['timestamp'])->toBeNull();
    expect(collect($totals['months'])->sum('count'))->toBe(3);
    expect(collect($totals['months'])->sum('blocks'))->toBe(2);
    expect($totals['types'][StatsTransactionType::TRANSFER])->toBe(3);
});

it('should return the same totals on repeated calls', function () {
    totalsSettledChain();

    totalsTransaction('2024-01-05 00:00:00');
    totalsTransaction('2024-02-05 00:00:00');

    $cache = new TransactionCache();

    $first   = (new TransactionTotals($cache))->current();
    $settled = $cache->getSettledTotals();

    expect((new TransactionTotals($cache))->current())->toBe($first);
    expect($cache->getSettledTotals())->toBe($settled);
});

it('should only add newly settled transactions to the stored totals', function () {
    totalsBlock(5, '2024-01-10 00:00:00');
    totalsBlock(200, '2024-02-10 00:00:00');
    totalsBlock(SettledBlock::RECENT_BLOCKS + 200, '2024-03-10 00:00:00');

    totalsTransaction('2024-01-05 00:00:00');
    totalsTransaction('2024-02-05 00:00:00');
    totalsTransaction('2024-03-05 00:00:00');

    $cache = new TransactionCache();
    $cache->setSettledTotals([
        'timestamp' => totalsTimestamp('2024-01-10 00:00:00'),
        'months'    => ['2024-01' => totalsMonthData(['count' => 40])],
        'types'     => [StatsTransactionType::TRANSFER => 40],
    ]);

    $totals = (new TransactionTotals($cache))->current();

    expect($cache->getSettledTotals()['timestamp'])->toBe(totalsTimestamp('2024-02-10 00:00:00'));
    expect(collect($cache->getSettledTotals()['months'])->sum('count'))->toBe(41);
    expect(collect($totals['months'])->sum('count'))->toBe(42);
    expect($totals['types'][StatsTransactionType::TRANSFER])->toBe(42);
});

it('should rebuild the settled totals when they are ahead of the chain', function () {
    totalsSettledChain();

    totalsTransaction('2024-01-05 00:00:00');

    $cache = new TransactionCache();
    $cache->setSettledTotals([
        'timestamp' => totalsTimestamp('2024-06-01 00:00:00'),
        'months'    => ['2024-01' => totalsMonthData(['count' => 40])],
        'types'     => [StatsTransactionType::TRANSFER => 40],
    ]);

    $totals = (new TransactionTotals($cache))->current();

    expect($cache->getSettledTotals()['timestamp'])->toBe(totalsTimestamp('2024-01-10 00:00:00'));
    expect(collect($totals['months'])->sum('count'))->toBe(1);
    expect($totals['types'][StatsTransactionType::TRANSFER])->toBe(1);
});

it('should rebuild the settled totals when they were stored without a timestamp', function () {
    totalsSettledChain();

    totalsTransaction('2024-01-05 00:00:00');

    $cache = new TransactionCache();
    $cache->setSettledTotals([
        'timestamp' => null,
        'months'    => ['2024-01' => totalsMonthData(['count' => 40])],
        'types'     => [StatsTransactionType::TRANSFER => 40],
    ]);

    expect(collect((new TransactionTotals($cache))->current()['months'])->sum('count'))->toBe(1);
});

it('should reflect rolled back recent transactions', function () {
    totalsSettledChain();

    totalsTransaction('2024-01-05 00:00:00');
    $recent = totalsTransaction('2024-02-05 00:00:00');

    $cache = new TransactionCache();

    expect(collect((new TransactionTotals($cache))->current()['months'])->sum('count'))->toBe(2);

    $recent->delete();

    expect(collect((new TransactionTotals($cache))->current()['months'])->sum('count'))->toBe(1);
    expect(collect($cache->getSettledTotals()['months'])->sum('count'))->toBe(1);
});

it('should keep amounts beyond the integer range', function () {
    totalsBlock(1, '2024-01-05 00:00:00');

    totalsTransaction('2024-01-05 00:00:00', ['value' => BigNumber::new('100000000000000000000000000')]);
    totalsTransaction('2024-01-05 00:00:00', ['value' => BigNumber::new('100000000000000000000000001')]);

    expect((new TransactionTotals())->current()['months']['2024-01']['amount'])->toBe('200000000000000000000000001');
});
