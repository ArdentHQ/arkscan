<?php

declare(strict_types=1);

use App\Models\Transaction;
use App\Services\Transactions\Aggregates\LargestTransactionAggregate;

it('should get largest transaction', function () {
    Transaction::factory()->transfer()->create([
        'value'     => 2000 * 1e18,
        'gas_price' => 10 * 1e18,
    ]);
    $transaction = Transaction::factory()->transfer()->create([
        'value'     => 6000 * 1e18,
        'gas_price' => 10 * 1e18,
    ]);
    Transaction::factory()->transfer()->create([
        'value'     => 3000 * 1e18,
        'gas_price' => 10 * 1e18,
    ]);

    expect((new LargestTransactionAggregate())->aggregate()->hash)->toBe($transaction->hash);
});

it('should return null if no records', function () {
    expect((new LargestTransactionAggregate())->aggregate())->toBeNull();
});

it('should only consider transactions after the from timestamp and up to the to timestamp', function () {
    Transaction::factory()->transfer()->create(['timestamp' => 100, 'value' => 9000 * 1e18]);
    $inRange = Transaction::factory()->transfer()->create(['timestamp' => 200, 'value' => 5000 * 1e18]);
    Transaction::factory()->transfer()->create(['timestamp' => 300, 'value' => 2000 * 1e18]);
    Transaction::factory()->transfer()->create(['timestamp' => 400, 'value' => 8000 * 1e18]);

    $aggregate = new LargestTransactionAggregate();

    expect($aggregate->aggregate(100, 300)->hash)->toBe($inRange->hash);
    expect($aggregate->aggregate(400))->toBeNull();
    expect($aggregate->aggregate(null, 99))->toBeNull();
});

it('should return the amount of a transaction in wei', function () {
    $transaction = Transaction::factory()->transfer()->create(['value' => 5000 * 1e18]);

    expect(LargestTransactionAggregate::amountOf($transaction))->toBe('5000000000000000000000');
});
