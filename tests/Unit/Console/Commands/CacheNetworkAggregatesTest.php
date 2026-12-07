<?php

declare(strict_types=1);

use App\Console\Commands\CacheNetworkAggregates;
use App\Models\Transaction;
use App\Models\Wallet;
use App\Services\Cache\DelegateCache;
use App\Services\Cache\NetworkCache;

it('should execute the command', function () {
    $cache = new NetworkCache();
    $cache->setSupply(fn () => strval(100e8));

    (new CacheNetworkAggregates())->handle($cache, new DelegateCache());

    expect($cache->getVotesPercentage())->toBeFloat();
    expect($cache->getDelegateRegistrationCount())->toBeInt();
});

it('should cache the vote percentage and delegate registration count', function () {
    $cache = new NetworkCache();
    $cache->setSupply(fn () => strval(100e8));

    Wallet::factory()->create([
        'balance'    => 25 * 1e8,
        'attributes' => ['vote' => 'pubkey'],
    ]);

    Transaction::factory(2)->delegateRegistration()->create();
    Transaction::factory()->transfer()->create();

    (new CacheNetworkAggregates())->handle($cache, new DelegateCache());

    expect($cache->getVotesPercentage())->toBe(25.0);
    expect($cache->getDelegateRegistrationCount())->toBe(2);
});

it('should cache the voted wallet count and balance', function () {
    $cache = new NetworkCache();
    $cache->setSupply(fn () => strval(1000e8));

    $delegateCache = new DelegateCache();

    Wallet::factory()->create([
        'balance'    => 123 * 1e8,
        'attributes' => ['vote' => 'pubkey'],
    ]);
    Wallet::factory()->create([
        'balance'    => 0,
        'attributes' => ['vote' => 'pubkey'],
    ]);
    Wallet::factory()->create([
        'balance'    => 50 * 1e8,
        'attributes' => [],
    ]);

    expect($delegateCache->getTotalWalletsVoted())->toBe(0);
    expect($delegateCache->getTotalBalanceVoted())->toBe(0.0);

    (new CacheNetworkAggregates())->handle($cache, $delegateCache);

    expect($delegateCache->getTotalWalletsVoted())->toBe(2);
    expect($delegateCache->getTotalBalanceVoted())->toBe(123.0);
    expect($cache->getVotesPercentage())->toBe(12.3);
});

it('should not cache voted totals if no voting wallets found', function () {
    $cache = new NetworkCache();
    $cache->setSupply(fn () => strval(100e8));

    $delegateCache = new DelegateCache();
    $delegateCache->setTotalWalletsVoted(1);
    $delegateCache->setTotalBalanceVoted(123);

    (new CacheNetworkAggregates())->handle($cache, $delegateCache);

    expect($delegateCache->getTotalWalletsVoted())->toBe(1);
    expect($delegateCache->getTotalBalanceVoted())->toBe(123.0);
    expect($cache->getVotesPercentage())->toBe(0.0);
});
