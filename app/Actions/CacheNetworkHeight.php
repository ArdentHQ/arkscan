<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\State;
use App\Services\Cache\NetworkCache;
use App\Services\Cache\RequestScopedCache;

final class CacheNetworkHeight
{
    public static function execute(): int
    {
        // Every block and transaction row needs the height for its confirmations
        return RequestScopedCache::remember(
            'network:height',
            fn (): int => (new NetworkCache())->setHeight(fn (): int => State::latest()?->block_number->toNumber() ?? 0),
        );
    }
}
