<?php

declare(strict_types=1);

use App\Console\Commands\CacheDelegatePerformance;
use App\Facades\Network;
use App\Models\Block;
use App\Models\Round;
use App\Services\Cache\WalletCache;
use Illuminate\Support\Facades\Cache;

it('should cache the past performance for a public key', function () {
    $round = 16;

    $publicKey = 'generator';

    Round::factory()->create([
        'round'      => $round,
        'public_key' => $publicKey,
    ]);

    foreach (range($round - 5, $round - 1) as $round) {
        Block::factory()->create([
            'generator_public_key' => $publicKey,
            'height'               => $round * Network::delegateCount(),
        ]);
    }

    expect(Block::whereGeneratorPublicKey($publicKey)->count())->toBe(5);
    expect(Cache::tags('wallet')->has(md5("performance/$publicKey")))->toBeFalse();

    (new CacheDelegatePerformance())->handle();

    expect(Cache::tags('wallet')->has(md5("performance/$publicKey")))->toBeTrue();
    expect((new WalletCache())->getPerformance($publicKey))->toBe([
        true,
        true,
    ]);
});

it('should cache end of a round missed blocks for a public key ', function () {
    $round = 16;

    $publicKey = 'generator';

    Round::factory()->create([
        'round'      => $round,
        'public_key' => $publicKey,
    ]);

    foreach (range($round - 5, $round - 2) as $round) {
        Block::factory()->create([
            'generator_public_key' => $publicKey,
            'height'               => $round * Network::delegateCount(),
        ]);
    }

    expect(Block::whereGeneratorPublicKey($publicKey)->count())->toBe(4);
    expect(Cache::tags('wallet')->has(md5("performance/$publicKey")))->toBeFalse();

    (new CacheDelegatePerformance())->handle();

    expect(Cache::tags('wallet')->has(md5("performance/$publicKey")))->toBeTrue();
    expect((new WalletCache())->getPerformance($publicKey))->toBe([
        true,
        false,
    ]);
});

it('uses the 1st block to set the performance on the first range', function () {
    $round     = 16;
    $publicKey = 'generator';

    Round::factory()->create([
        'round'      => $round,
        'public_key' => $publicKey,
    ]);

    // First block in range 1
    Block::factory()->create([
        'generator_public_key' => $publicKey,
        'height'               => (($round - 6) * Network::delegateCount()) + 1, // 511
    ]);

    expect(Block::whereGeneratorPublicKey($publicKey)->count())->toBe(1);
    expect(Cache::tags('wallet')->has(md5("performance/$publicKey")))->toBeFalse();

    (new CacheDelegatePerformance())->handle();

    expect(Cache::tags('wallet')->has(md5("performance/$publicKey")))->toBeTrue();
    expect((new WalletCache())->getPerformance($publicKey))->toBe([
        false,
        false,
    ]);
});

it('uses the 51st block to set the performance on the first range', function () {
    $round     = 16;
    $publicKey = 'generator';

    Round::factory()->create([
        'round'      => $round,
        'public_key' => $publicKey,
    ]);

    // Last blocks in range 1
    Block::factory()->create([
        'generator_public_key' => $publicKey,
        'height'               => ($round - 5) * Network::delegateCount(), // 561
    ]);

    expect(Block::whereGeneratorPublicKey($publicKey)->count())->toBe(1);
    expect(Cache::tags('wallet')->has(md5("performance/$publicKey")))->toBeFalse();

    (new CacheDelegatePerformance())->handle();

    expect(Cache::tags('wallet')->has(md5("performance/$publicKey")))->toBeTrue();
    expect((new WalletCache())->getPerformance($publicKey))->toBe([
        false,
        false,
    ]);
});

it('uses the 52st block to set the performance on the second range', function () {
    $round     = 16;
    $publicKey = 'generator';

    Round::factory()->create([
        'round'      => $round,
        'public_key' => $publicKey,
    ]);

    // First blocks in range 2
    Block::factory()->create([
        'generator_public_key' => $publicKey,
        'height'               => ($round - 5) * Network::delegateCount() + 1, // 562
    ]);

    expect(Block::whereGeneratorPublicKey($publicKey)->count())->toBe(1);
    expect(Cache::tags('wallet')->has(md5("performance/$publicKey")))->toBeFalse();

    (new CacheDelegatePerformance())->handle();

    expect(Cache::tags('wallet')->has(md5("performance/$publicKey")))->toBeTrue();
    expect((new WalletCache())->getPerformance($publicKey))->toBe([
        false,
        false,
    ]);
});

it('should mark a delegate that has never forged as missing both rounds', function () {
    Round::factory()->create([
        'round'      => 16,
        'public_key' => 'generator',
    ]);

    (new CacheDelegatePerformance())->handle();

    expect((new WalletCache())->getPerformance('generator'))->toBe([
        false,
        false,
    ]);
});

it('should ignore blocks from other generators', function () {
    $round = 16;

    Round::factory()->create([
        'round'      => $round,
        'public_key' => 'generator',
    ]);

    Block::factory()->create([
        'generator_public_key' => 'other',
        'height'               => ($round - 1) * Network::delegateCount(),
    ]);

    (new CacheDelegatePerformance())->handle();

    expect((new WalletCache())->getPerformance('generator'))->toBe([
        false,
        false,
    ]);
});

it('should not recalculate within the same round once the previous round is complete', function () {
    $round = 16;

    Round::factory()->create([
        'round'      => $round,
        'public_key' => 'generator',
    ]);

    Block::factory()->create([
        'generator_public_key' => 'other',
        'height'               => ($round - 1) * Network::delegateCount(),
    ]);

    (new CacheDelegatePerformance())->handle();

    expect((new WalletCache())->getPerformanceRound())->toBe($round);
    expect((new WalletCache())->getPerformance('generator'))->toBe([false, false]);

    Block::factory()->create([
        'generator_public_key' => 'generator',
        'height'               => ($round - 1) * Network::delegateCount() - 1,
    ]);

    (new CacheDelegatePerformance())->handle();

    expect((new WalletCache())->getPerformance('generator'))->toBe([false, false]);
});

it('should keep recalculating while the last block of the previous round is missing', function () {
    $round = 16;

    Round::factory()->create([
        'round'      => $round,
        'public_key' => 'generator',
    ]);

    (new CacheDelegatePerformance())->handle();

    expect((new WalletCache())->getPerformanceRound())->toBeNull();
    expect((new WalletCache())->getPerformance('generator'))->toBe([false, false]);

    Block::factory()->create([
        'generator_public_key' => 'generator',
        'height'               => ($round - 1) * Network::delegateCount(),
    ]);

    (new CacheDelegatePerformance())->handle();

    expect((new WalletCache())->getPerformanceRound())->toBe($round);
    expect((new WalletCache())->getPerformance('generator'))->toBe([false, true]);
});

it('should recalculate when a new round starts', function () {
    $round = 16;

    Round::factory()->create([
        'round'      => $round,
        'public_key' => 'generator',
    ]);

    Block::factory()->create([
        'generator_public_key' => 'generator',
        'height'               => ($round - 1) * Network::delegateCount(),
    ]);

    (new CacheDelegatePerformance())->handle();

    expect((new WalletCache())->getPerformance('generator'))->toBe([false, true]);

    Round::factory()->create([
        'round'      => $round + 1,
        'public_key' => 'generator',
    ]);

    Block::factory()->create([
        'generator_public_key' => 'other',
        'height'               => $round * Network::delegateCount(),
    ]);

    (new CacheDelegatePerformance())->handle();

    expect((new WalletCache())->getPerformanceRound())->toBe($round + 1);
    expect((new WalletCache())->getPerformance('generator'))->toBe([true, false]);
});
