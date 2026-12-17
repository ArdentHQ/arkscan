<?php

declare(strict_types=1);

use App\Actions\CacheNetworkHeight;
use App\Models\State;
use App\Services\Cache\NetworkCache;
use Illuminate\Support\Facades\Cache;

it('should execute the command', function () {
    State::factory()->create(['block_number' => 1000]);

    CacheNetworkHeight::execute();

    expect((new NetworkCache())->getHeight())->toBe(1000);
});

it('should execute the command with missing data', function () {
    CacheNetworkHeight::execute();

    expect((new NetworkCache())->getHeight())->toBe(0);
});

it('should only read the height once per request', function () {
    State::factory()->create(['block_number' => 1000]);

    expect(CacheNetworkHeight::execute())->toBe(1000);

    Cache::flush();
    State::query()->update(['block_number' => 2000]);

    expect(CacheNetworkHeight::execute())->toBe(1000);

    app()->forgetScopedInstances();

    expect(CacheNetworkHeight::execute())->toBe(2000);
});
