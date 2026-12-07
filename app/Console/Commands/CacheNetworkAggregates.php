<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Aggregates\VotePercentageAggregate;
use App\Enums\StatsTransactionType;
use App\Models\Wallet;
use App\Services\BigNumber;
use App\Services\Cache\DelegateCache;
use App\Services\Cache\NetworkCache;
use App\Services\Transactions\TransactionTotals;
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

    public function handle(NetworkCache $cache, DelegateCache $delegateCache): void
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
            $delegateCache->setTotalWalletsVoted($votedCount);
            $delegateCache->setTotalBalanceVoted(BigNumber::new($votedBalance)->toFloat());
        }

        $cache->setDelegateRegistrationCount((new TransactionTotals())->current()['types'][StatsTransactionType::DELEGATE_REGISTRATION] ?? 0);
    }
}
