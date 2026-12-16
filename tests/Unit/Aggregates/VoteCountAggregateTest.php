<?php

declare(strict_types=1);

use App\Aggregates\VoteCountAggregate;

it('should aggregate and format', function () {
    expect((new VoteCountAggregate(strval(10 * 1e18)))->aggregate())->toBe('10');
});

it('should return zero if no vote balance', function () {
    expect((new VoteCountAggregate('0'))->aggregate())->toBe('0');
});
