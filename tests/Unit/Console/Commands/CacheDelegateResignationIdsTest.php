<?php

declare(strict_types=1);

use App\Console\Commands\CacheDelegateResignationIds;
use App\Models\Transaction;
use App\Services\Cache\WalletCache;

it('should cache the resignation id for each resigned delegate', function () {
    $transactions = Transaction::factory(3)->delegateResignation()->create();

    Transaction::factory()->transfer()->create();

    (new CacheDelegateResignationIds())->handle($cache = new WalletCache());

    foreach ($transactions as $transaction) {
        expect($cache->getResignationId($transaction->sender_public_key))->toBe($transaction->id);
    }
});
