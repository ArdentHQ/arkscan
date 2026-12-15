<?php

declare(strict_types=1);

use App\Aggregates\VotePercentageAggregate;
use App\Services\Cache\NetworkCache;

beforeEach(function () {
});

it('should aggregate and format', function () {
    (new NetworkCache())->setSupply(fn () => 136280982 * 1e18);

    $aggregate = (new VotePercentageAggregate(strval(100000000 * 1e18)))->aggregate();

    expect($aggregate)->toBeString();
    expect(number_format((float) $aggregate, 12))->toBe('73.377809972047');
    expect(number_format((float) $aggregate, 12))->toBe(number_format((100000000 * 1e18) / (136280982 * 1e18) * 100, 12));
});

it('should return zero if no vote balance', function () {
    (new NetworkCache())->setSupply(fn () => 136280982 * 1e18);

    $aggregate = (new VotePercentageAggregate('0'))->aggregate();

    expect($aggregate)->toBeString();
    expect($aggregate)->toBe('0');
});

it('should return zero if no supply', function () {
    (new NetworkCache())->setSupply(fn () => '0');

    $aggregate = (new VotePercentageAggregate('0'))->aggregate();

    expect($aggregate)->toBeString();
    expect($aggregate)->toBe('0');
});
