<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Aggregates\VotePercentageAggregate;
use App\Models\Wallet;
use App\Services\BigNumber;
use App\Services\Cache\NetworkCache;
use App\Services\Cache\ValidatorCache;
use Illuminate\Console\Command;

final class CacheNetworkAggregates extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'explorer:cache-network-aggregates';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Cache expensive network aggregates.';

    public function handle(NetworkCache $cache, ValidatorCache $validatorCache): void
    {
        $voted = Wallet::query()
            ->whereNotNull('attributes->vote')
            ->toBase()
            ->selectRaw('COUNT(*) as count, SUM(balance) as balance')
            ->first();

        $votedCount   = (int) ($voted->count ?? 0);
        $votedBalance = (string) ($voted->balance ?? '0');

        $cache->setVotesPercentage((new VotePercentageAggregate($votedBalance))->aggregate());

        if ($votedCount > 0) {
            $validatorCache->setTotalWalletsVoted($votedCount);
            $validatorCache->setTotalBalanceVoted(BigNumber::new($votedBalance)->toFloat());
        }

        $cache->setValidatorRegistrationCount(
            Wallet::query()
                ->whereNotNull('attributes->validatorPublicKey')
                ->count()
        );
    }
}
