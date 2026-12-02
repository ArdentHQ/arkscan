<?php

declare(strict_types=1);

use App\Console\Commands\CacheDelegateProductivity;
use App\Models\ForgingStats;
use App\Models\Round;
use App\Services\Cache\WalletCache;

it('should cache the productivity and missed blocks for each active delegate', function () {
    Round::factory()->create(['round' => 10, 'public_key' => 'generator']);
    Round::factory()->create(['round' => 10, 'public_key' => 'never-forged']);

    foreach ([true, true, true, false] as $index => $forged) {
        ForgingStats::factory()->create([
            'timestamp'  => $index + 1,
            'public_key' => 'generator',
            'forged'     => $forged,
        ]);
    }

    ForgingStats::factory()->create([
        'timestamp'  => 100,
        'public_key' => 'other',
        'forged'     => false,
    ]);

    (new CacheDelegateProductivity())->handle($cache = new WalletCache());

    expect($cache->getProductivity('generator'))->toBe(75.0);
    expect($cache->getMissedBlocks('generator'))->toBe(1);

    expect($cache->getProductivity('never-forged'))->toBe(0.0);
    expect($cache->getMissedBlocks('never-forged'))->toBe(0);

    expect($cache->getProductivity('other'))->toBe(-1.0);
});

it('should only cache delegates from the current round', function () {
    Round::factory()->create(['round' => 9, 'public_key' => 'previous']);
    Round::factory()->create(['round' => 10, 'public_key' => 'generator']);

    ForgingStats::factory()->create([
        'timestamp'  => 1,
        'public_key' => 'previous',
        'forged'     => true,
    ]);

    (new CacheDelegateProductivity())->handle($cache = new WalletCache());

    expect($cache->getProductivity('previous'))->toBe(-1.0);
    expect($cache->getProductivity('generator'))->toBe(0.0);
});
