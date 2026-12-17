<?php

declare(strict_types=1);

use App\Console\Commands\CacheNetworkAggregates;
use App\Models\Transaction;
use App\Models\Wallet;
use App\Services\BigNumber;
use App\Services\Cache\NetworkCache;
use App\Services\Cache\ValidatorCache;
use Carbon\Carbon;

it('should execute the command', function () {
    $cache = new NetworkCache();
    $cache->setSupply(fn () => strval(100 * 1e18));

    (new CacheNetworkAggregates())->handle($cache, new ValidatorCache());

    expect($cache->getVotesPercentage())->toBe(0.0);
    expect($cache->getValidatorRegistrationCount())->toBe(0);
});

it('should execute the command with data', function () {
    $this->freezeTime();

    $cache = new NetworkCache();
    $cache->setSupply(fn () => strval(20000 * 1e18));

    Transaction::factory(10)
        ->create([
            'value'     => BigNumber::new(1000 * 1e18),
            'gas_price' => 12,
            'gas'       => 21000,
            'timestamp' => Carbon::now()->getTimestampMs(),
        ]);

    Transaction::factory(2)
        ->validatorRegistration()
        ->create([
            'value'     => BigNumber::new(25 * 1e18),
            'gas_price' => 12,
            'gas'       => 21000,
            'timestamp' => Carbon::now()->getTimestampMs(),
        ]);

    Wallet::factory(10)->create([
        'balance'          => BigNumber::new(200 * 1e18),
        'attributes->vote' => 'some_vote_value',
    ]);

    Wallet::factory(2)->activeValidator()->create();

    (new CacheNetworkAggregates())->handle($cache, new ValidatorCache());

    expect($cache->getVotesPercentage())->toBe(10.0);
    expect($cache->getValidatorRegistrationCount())->toBe(2);
});

it('should cache the total wallets and balance voted', function () {
    Wallet::factory()->create([
        'balance'    => 123 * 1e18,
        'attributes' => [
            'vote' => Wallet::factory()->activeValidator()->create()->address,
        ],
    ]);

    $cache          = new NetworkCache();
    $validatorCache = new ValidatorCache();

    $cache->setSupply(fn () => strval(1000 * 1e18));

    expect($validatorCache->getTotalWalletsVoted())->toBe(0);
    expect($validatorCache->getTotalBalanceVoted())->toBe(0.0);

    (new CacheNetworkAggregates())->handle($cache, $validatorCache);

    expect($validatorCache->getTotalWalletsVoted())->toBe(1);
    expect($validatorCache->getTotalBalanceVoted())->toBe(123.0);
});

it('should not cache the total voted if no voting wallets found', function () {
    $cache          = new NetworkCache();
    $validatorCache = new ValidatorCache();

    $cache->setSupply(fn () => strval(1000 * 1e18));

    $validatorCache->setTotalWalletsVoted(1);
    $validatorCache->setTotalBalanceVoted(123);

    (new CacheNetworkAggregates())->handle($cache, $validatorCache);

    expect($validatorCache->getTotalWalletsVoted())->toBe(1);
    expect($validatorCache->getTotalBalanceVoted())->toBe(123.0);
});
