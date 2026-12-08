<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\DispatchesStatisticsEvents;
use App\Enums\CoreTransactionTypeEnum;
use App\Events\Statistics\DelegateDetails;
use App\Facades\Network;
use App\Facades\Rounds;
use App\Facades\Wallets;
use App\Models\Transaction;
use App\Services\Cache\StatisticsCache;
use App\Services\Cache\WalletCache;
use App\Services\Wallets\Aggregates\UniqueVotersAggregate;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;

final class CacheDelegateStatistics extends Command
{
    use DispatchesStatisticsEvents;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'explorer:cache-delegate-statistics';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Cache expensive delegate aggregates.';

    public function handle(StatisticsCache $cache, WalletCache $walletCache): void
    {
        $uniqueVoters = (new UniqueVotersAggregate())->aggregate();
        if ($uniqueVoters !== null) {
            ['most' => $mostVotedDelegate, 'least' => $leastVotedDelegate] = $uniqueVoters;

            if ($cache->getMostUniqueVoters() !== $mostVotedDelegate['public_key']) {
                $this->hasChanges = true;
            } elseif ($walletCache->getVoterCount($mostVotedDelegate['public_key']) !== $mostVotedDelegate['voter_count']) {
                $this->hasChanges = true;
            } elseif ($cache->getLeastUniqueVoters() !== $leastVotedDelegate['public_key']) {
                $this->hasChanges = true;
            } elseif ($walletCache->getVoterCount($leastVotedDelegate['public_key']) !== $leastVotedDelegate['voter_count']) {
                $this->hasChanges = true;
            }

            $cache->setMostUniqueVoters($mostVotedDelegate['public_key']);
            $walletCache->setVoterCount($mostVotedDelegate['public_key'], $mostVotedDelegate['voter_count']);

            $cache->setLeastUniqueVoters($leastVotedDelegate['public_key']);
            $walletCache->setVoterCount($leastVotedDelegate['public_key'], $leastVotedDelegate['voter_count']);
        }

        $activeDelegateRegistrations = Transaction::where('type', '=', CoreTransactionTypeEnum::DELEGATE_REGISTRATION)
            ->whereIn('sender_public_key', Rounds::allByRound(Rounds::current())->pluck('public_key'))
            ->orderBy('timestamp', 'asc')
            ->toBase()
            ->get(['sender_public_key', 'timestamp']);

        $newestActiveDelegateTx = $activeDelegateRegistrations->last();
        if ($newestActiveDelegateTx !== null) {
            if (! $this->hasChanges && Arr::get($cache->getNewestActiveDelegate() ?? [], 'publicKey') !== $newestActiveDelegateTx->sender_public_key) {
                $this->hasChanges = true;
            }

            $cache->setNewestActiveDelegate($newestActiveDelegateTx->sender_public_key, (int) Network::epoch()->timestamp + (int) $newestActiveDelegateTx->timestamp);
        }

        $oldestActiveDelegateTx = $activeDelegateRegistrations->first();
        if ($oldestActiveDelegateTx !== null) {
            $cache->setOldestActiveDelegate($oldestActiveDelegateTx->sender_public_key, (int) Network::epoch()->timestamp + (int) $oldestActiveDelegateTx->timestamp);
        }

        $mostBlocksForged = Wallets::allWithUsername()
            ->whereRaw("(attributes->'delegate'->>'producedBlocks')::bigint > 0")
            ->orderByRaw("(attributes->'delegate'->>'producedBlocks')::bigint DESC")
            ->limit(1)
            ->value('public_key');
        if ($mostBlocksForged !== null) {
            if (! $this->hasChanges && $cache->getMostBlocksForged() !== $mostBlocksForged) {
                $this->hasChanges = true;
            }

            $cache->setMostBlocksForged($mostBlocksForged);
        }

        $this->dispatchEvent(DelegateDetails::class);
    }
}
