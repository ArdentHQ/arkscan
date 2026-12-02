<?php

declare(strict_types=1);

namespace App\Aggregates;

use App\Contracts\Aggregate;

final class VoteCountAggregate implements Aggregate
{
    public function __construct(private ?string $votedBalance = null)
    {
    }

    public function aggregate(): string
    {
        $votedBalance = $this->votedBalance ?? (new VotedBalanceAggregate())->aggregate();

        return (string) ((float) $votedBalance / 1e8);
    }
}
