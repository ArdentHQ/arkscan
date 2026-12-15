<?php

declare(strict_types=1);

namespace App\Aggregates;

use App\Contracts\Aggregate;

final class VoteCountAggregate implements Aggregate
{
    public function __construct(private string $votedBalance)
    {
    }

    public function aggregate(): string
    {
        return (string) ((float) $this->votedBalance / config('currencies.notation.crypto', 1e18));
    }
}
