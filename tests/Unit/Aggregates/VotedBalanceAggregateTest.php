<?php

declare(strict_types=1);

use App\Aggregates\VotedBalanceAggregate;
use App\Models\Wallet;

it('should sum the balance of voting wallets', function () {
    Wallet::factory(3)->create([
        'balance'    => 2 * 1e8,
        'attributes' => ['vote' => 'pubkey'],
    ]);

    Wallet::factory()->create([
        'balance'    => 5 * 1e8,
        'attributes' => [],
    ]);

    expect((new VotedBalanceAggregate())->aggregate())->toBe((string) intval(6 * 1e8));
});
