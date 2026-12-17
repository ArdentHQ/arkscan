<?php

declare(strict_types=1);

use App\Services\Transactions\Aggregates\Historical\DayAggregate;
use App\Services\Transactions\Aggregates\Historical\MonthAggregate;
use App\Services\Transactions\Aggregates\Historical\QuarterAggregate;
use App\Services\Transactions\Aggregates\Historical\WeekAggregate;
use App\Services\Transactions\Aggregates\Historical\YearAggregate;
use App\Services\Transactions\Aggregates\HistoricalAggregateFactory;

it('should create an instance that matches the period', function (string $type, string $class) {
    expect(HistoricalAggregateFactory::period($type))->toBeInstanceOf($class);
})->with([
    ['day', DayAggregate::class],
    ['month', MonthAggregate::class],
    ['quarter', QuarterAggregate::class],
    ['week', WeekAggregate::class],
    ['year', YearAggregate::class],
]);

it('should throw if an unknown period is used', function (string $period) {
    HistoricalAggregateFactory::period($period);
})->with(['unknown', 'all'])->throws(InvalidArgumentException::class);
