<?php

declare(strict_types=1);

namespace App\Aggregates;

use App\Actions\CacheNetworkSupply;
use App\Contracts\Aggregate;
use Mattiasgeniar\Percentage\Percentage;

final class VotePercentageAggregate implements Aggregate
{
    public function aggregate(): string
    {
        $supply = CacheNetworkSupply::execute();
        if ($supply <= 0) {
            return '0';
        }

        return (string) Percentage::calculate(
            (float) (new VotedBalanceAggregate())->aggregate(),
            $supply
        );
    }
}
