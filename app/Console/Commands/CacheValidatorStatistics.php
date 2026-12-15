<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Facades\Rounds;
use App\Models\Scopes\ValidatorRegistrationScope;
use App\Models\Transaction;
use App\Models\Wallet;
use App\Services\Cache\StatisticsCache;
use App\Services\Cache\WalletCache;
use App\Services\Wallets\Aggregates\UniqueVotersAggregate;
use Illuminate\Console\Command;

final class CacheValidatorStatistics extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'explorer:cache-validator-statistics';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Cache expensive validator aggregates.';

    public function handle(StatisticsCache $cache, WalletCache $walletCache): void
    {
        $uniqueVoters = (new UniqueVotersAggregate())->aggregate();
        if ($uniqueVoters !== null) {
            ['most' => $mostVotedValidator, 'least' => $leastVotedValidator] = $uniqueVoters;

            $cache->setMostUniqueVoters($mostVotedValidator['address']);
            $walletCache->setVoterCount($mostVotedValidator['address'], $mostVotedValidator['voter_count']);

            $cache->setLeastUniqueVoters($leastVotedValidator['address']);
            $walletCache->setVoterCount($leastVotedValidator['address'], $leastVotedValidator['voter_count']);
        }

        $activeValidatorRegistrations = Transaction::withScope(ValidatorRegistrationScope::class)
            ->whereIn('from', Rounds::current()->validators)
            ->orderBy('timestamp', 'asc')
            ->get(['from', 'timestamp']);

        /** @var Transaction|null $newestActiveValidatorTx */
        $newestActiveValidatorTx = $activeValidatorRegistrations->last();
        if ($newestActiveValidatorTx !== null) {
            $cache->setNewestActiveValidator(
                $newestActiveValidatorTx->from,
                $newestActiveValidatorTx->timestamp->unix()
            );
        }

        /** @var Transaction|null $oldestActiveValidatorTx */
        $oldestActiveValidatorTx = $activeValidatorRegistrations->first();
        if ($oldestActiveValidatorTx !== null) {
            $cache->setOldestActiveValidator(
                $oldestActiveValidatorTx->from,
                $oldestActiveValidatorTx->timestamp->unix()
            );
        }

        $mostBlocksForged = Wallet::query()
            ->whereNotNull('attributes->validatorPublicKey')
            ->whereRaw("(attributes->>'validatorProducedBlocks')::bigint > 0")
            ->orderByRaw("(attributes->>'validatorProducedBlocks')::bigint DESC")
            ->limit(1)
            ->value('address');

        if ($mostBlocksForged !== null) {
            $cache->setMostBlocksForged($mostBlocksForged);
        }
    }
}
