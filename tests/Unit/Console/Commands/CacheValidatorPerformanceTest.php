<?php

declare(strict_types=1);

use App\Console\Commands\CacheValidatorPerformance;
use App\Facades\Network;
use App\Models\Block;
use App\Models\Round;
use App\Models\Wallet;
use App\Services\Cache\WalletCache;
use function Tests\createRealisticRound;
use function Tests\createRoundEntry;

it('should cache the past performance for an address', function () {
    $currentRound = 16;
    $cache        = new WalletCache();

    $wallets = Wallet::factory(Network::validatorCount())
        ->activeValidator()
        ->create();

    $address = $wallets->first()->address;

    foreach (range($currentRound - 5, $currentRound - 1) as $round) {
        createRoundEntry($round, $round * Network::validatorCount(), $wallets);

        Block::factory()->create([
            'proposer'             => $address,
            'number'               => $round * Network::validatorCount(),
        ]);
    }

    expect(Block::where('proposer', $address)->count())->toBe(5);
    expect($cache->getCache()->has(md5('performance/'.$address)))->toBeFalse();

    (new CacheValidatorPerformance())->handle();

    expect($cache->getCache()->has(md5('performance/'.$address)))->toBeTrue();
    expect($cache->getPerformance($address))->toBe([
        true,
        true,
    ]);
});

it('should cache end of a round missed blocks for an address', function () {
    $this->freezeTime();

    [0 => $validators] = createRealisticRound([
        array_fill(0, 53, true),
        [
            ...array_fill(0, 4, true),
            false,
            ...array_fill(0, 48, true),
        ],
        [ // Doesn't use data from the last round
            ...array_fill(0, 4, true),
            false,
            ...array_fill(0, 48, true),
        ],
    ], $this, false);

    $address = $validators->get(4)->address;

    $cache = new WalletCache();

    expect(Block::where('proposer', $address)->count())->toBe(2);
    expect($cache->getCache()->has(md5('performance/'.$address)))->toBeFalse();

    (new CacheValidatorPerformance())->handle();

    expect($cache->getCache()->has(md5('performance/'.$address)))->toBeTrue();
    expect($cache->getPerformance($address))->toBe([true, false]);
});

it('should cache concurrent failures', function () {
    $this->freezeTime();

    [0 => $validators] = createRealisticRound([
        [
            ...array_fill(0, 4, true),
            false,
            ...array_fill(0, 48, true),
        ],
        [
            ...array_fill(0, 4, true),
            false,
            ...array_fill(0, 48, true),
        ],
        [ // Doesn't use data from the last round
            ...array_fill(0, 4, true),
            false,
            ...array_fill(0, 48, true),
        ],
    ], $this, false);

    $address = $validators->get(4)->address;

    $cache = new WalletCache();

    expect(Block::where('proposer', $address)->count())->toBe(1);
    expect($cache->getCache()->has(md5('performance/'.$address)))->toBeFalse();

    (new CacheValidatorPerformance())->handle();

    expect($cache->getCache()->has(md5('performance/'.$address)))->toBeTrue();
    expect($cache->getPerformance($address))->toBe([
        false,
        false,
    ]);
});

it('should skip if the current round is already cached', function () {
    $this->freezeTime();

    [0 => $validators] = createRealisticRound([
        array_fill(0, 53, true),
        array_fill(0, 53, true),
        array_fill(0, 53, true),
    ], $this, false);

    $address = $validators->get(4)->address;
    $cache   = new WalletCache();

    $cache->setPerformanceRound(Round::max('round'));

    (new CacheValidatorPerformance())->handle();

    expect($cache->getCache()->has(md5('performance/'.$address)))->toBeFalse();
});

it('should mark the round as cached once the previous round is complete', function () {
    $this->freezeTime();

    createRealisticRound([
        array_fill(0, 53, true),
        array_fill(0, 53, true),
        array_fill(0, 53, true),
    ], $this, false);

    $cache = new WalletCache();

    expect($cache->getPerformanceRound())->toBeNull();

    (new CacheValidatorPerformance())->handle();

    expect($cache->getPerformanceRound())->toBe(Round::max('round'));
});

it('should not mark the round as cached if the previous round is incomplete', function () {
    $this->freezeTime();

    createRealisticRound([
        array_fill(0, 53, true),
        array_fill(0, 53, true),
        array_fill(0, 53, true),
    ], $this, false);

    $previousRound = Round::orderBy('round', 'desc')->skip(1)->firstOrFail();

    Block::where('number', $previousRound->round_height + Network::validatorCount() - 1)->delete();

    $cache = new WalletCache();

    (new CacheValidatorPerformance())->handle();

    expect($cache->getPerformanceRound())->toBeNull();
});

it('should only cache the previous round when there are two rounds', function () {
    $wallets = Wallet::factory(Network::validatorCount())
        ->activeValidator()
        ->create();

    $address = $wallets->first()->address;

    createRoundEntry(1, 1, $wallets);
    createRoundEntry(2, 1 + Network::validatorCount(), $wallets);

    Block::factory()->create([
        'proposer' => $address,
        'number'   => 1,
    ]);

    $cache = new WalletCache();

    (new CacheValidatorPerformance())->handle();

    expect($cache->getPerformance($address))->toBe([true, null]);
    expect($cache->getPerformance($wallets->get(1)->address))->toBe([false, null]);
});

it('should not cache any round with a single round', function () {
    $wallets = Wallet::factory(Network::validatorCount())
        ->activeValidator()
        ->create();

    createRoundEntry(1, 1, $wallets);

    $cache = new WalletCache();

    (new CacheValidatorPerformance())->handle();

    expect($cache->getPerformance($wallets->first()->address))->toBe([null, null]);
    expect($cache->getPerformanceRound())->toBeNull();
});
