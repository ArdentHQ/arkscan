<?php

declare(strict_types=1);

namespace Tests\routes\Overrides;

use App\Http\Middleware\HandleInertiaRequests;
use App\Testing\DuskNetworkStub;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * @coversNothing
 */
class HandleInertiaRequestsCanBeExchanged extends HandleInertiaRequests
{
    public function share(Request $request): array
    {
        Cache::forever(DuskNetworkStub::CAN_BE_EXCHANGED_CACHE_KEY, true);

        app()->terminating(fn () => Cache::forget(DuskNetworkStub::CAN_BE_EXCHANGED_CACHE_KEY));

        return parent::share($request);
    }
}
