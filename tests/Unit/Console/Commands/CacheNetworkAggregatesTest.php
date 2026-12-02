<?php

declare(strict_types=1);

use App\Console\Commands\CacheNetworkAggregates;
use App\Models\Transaction;
use App\Models\Wallet;
use App\Services\Cache\NetworkCache;

it('should execute the command', function () {
    $cache = new NetworkCache();
    $cache->setSupply(fn () => strval(100e8));

    (new CacheNetworkAggregates())->handle($cache);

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

    (new CacheNetworkAggregates())->handle($cache);

    expect($cache->getVotesPercentage())->toBe(25.0);
    expect($cache->getDelegateRegistrationCount())->toBe(2);
});
