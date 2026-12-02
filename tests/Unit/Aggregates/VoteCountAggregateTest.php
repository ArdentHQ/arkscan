<?php

declare(strict_types=1);

use App\Aggregates\VoteCountAggregate;
use App\Models\Wallet;

beforeEach(function () {
    Wallet::factory(10)->create([
        'balance'    => 1e8,
        'attributes' => ['vote' => 'pubkey'],
    ]);

    $this->subject = new VoteCountAggregate();
});

it('should aggregate and format', function () {
    expect($this->subject->aggregate())->toBe('10');
});

it('should use the given voted balance', function () {
    expect((new VoteCountAggregate((string) intval(25 * 1e8)))->aggregate())->toBe('25');
});
