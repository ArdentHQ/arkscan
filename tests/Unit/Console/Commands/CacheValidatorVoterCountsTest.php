<?php

declare(strict_types=1);

use App\Console\Commands\CacheValidatorVoterCounts;
use App\Models\Wallet;
use Illuminate\Support\Facades\Cache;

it('should cache the voter count for the address', function () {
    $wallet = Wallet::factory()->create([
        'attributes' => [
            'vote' => Wallet::factory()->activeValidator()->create()->address,
        ],
    ]);

    $vote = $wallet->attributes['vote'];

    expect(Cache::tags('wallet')->has(md5("voter_count/$vote")))->toBeFalse();

    (new CacheValidatorVoterCounts())->handle();

    expect(Cache::tags('wallet')->has(md5("voter_count/$vote")))->toBeTrue();
});
