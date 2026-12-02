<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Aggregates\VotePercentageAggregate;
use App\Enums\StatsTransactionType;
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

    public function handle(NetworkCache $cache): void
    {
        $cache->setVotesPercentage((new VotePercentageAggregate())->aggregate());

        $cache->setDelegateRegistrationCount((new TransactionTotals())->current()['types'][StatsTransactionType::DELEGATE_REGISTRATION] ?? 0);
    }
}
