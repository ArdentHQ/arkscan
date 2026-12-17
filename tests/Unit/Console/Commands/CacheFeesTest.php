<?php

declare(strict_types=1);

use App\Console\Commands\CacheFees;
use App\Models\Transaction;
use App\Services\Cache\FeeCache;
use App\Services\Timestamp;
use Carbon\Carbon;

it('should execute the command', function () {
    Carbon::setTestNow('2021-01-01 00:00:00');

    Transaction::factory(10)->create([
        'gas_price' => 1,
        'timestamp' => Timestamp::now()->subDays(365)->unix(),
    ])->sortByDesc('timestamp');

    Transaction::factory(10)->create([
        'gas_price' => 2,
        'timestamp' => Timestamp::now()->endOfDay()->unix(),
    ])->sortByDesc('timestamp');

    (new CacheFees())->handle($cache = new FeeCache());

    foreach (['day', 'week', 'month', 'quarter', 'year'] as $period) {
        expect($cache->getHistorical($period))->toBeArray();
    }
});

it('should cache the all time fees per month in wei', function () {
    Carbon::setTestNow('2024-04-08 00:00:00');

    Transaction::factory(2)->create([
        'gas_price' => 10,
        'gas_used'  => 21000,
        'timestamp' => Carbon::parse('2024-01-31 23:59:59', 'UTC')->getTimestampMs(),
    ]);

    Transaction::factory()->create([
        'gas_price' => 5,
        'gas_used'  => 21000,
        'timestamp' => Carbon::parse('2024-02-01 00:00:00', 'UTC')->getTimestampMs(),
    ]);

    (new CacheFees())->handle($cache = new FeeCache());

    $chart = $cache->getHistorical('all');

    $datasets = array_combine($chart['labels'], $chart['datasets']);

    expect($datasets['2024-01'])->toBe((float) (2 * 10 * 21000));
    expect($datasets['2024-02'])->toBe((float) (5 * 21000));
});
