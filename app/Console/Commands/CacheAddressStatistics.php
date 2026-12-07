<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\DispatchesStatisticsEvents;
use App\Events\Statistics\AddressHoldings;
use App\Events\Statistics\UniqueAddresses;
use App\Facades\Network;
use App\Models\Transaction;
use App\Models\Wallet;
use App\Services\Addresses\Aggregates\HoldingsAggregate;
use App\Services\Addresses\Aggregates\LatestWalletAggregate;
use App\Services\Cache\StatisticsCache;
use ARKEcosystem\Foundation\UserInterface\Support\DateFormat;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;

final class CacheAddressStatistics extends Command
{
    use DispatchesStatisticsEvents;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'explorer:cache-address-statistics';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Cache expensive address statistics';

    public function handle(StatisticsCache $cache): void
    {
        $hasAddressHoldings = $this->cacheHoldings($cache);

        $this->cacheGenesis($cache);
        $this->cacheNewest();
        $this->cacheMostTransactions($cache);
        $this->cacheLargest($cache);

        if ($hasAddressHoldings) {
            AddressHoldings::dispatch();
        }

        $this->dispatchEvent(UniqueAddresses::class);
    }

    private function cacheHoldings(StatisticsCache $cache): bool
    {
        $holdings = (new HoldingsAggregate())->aggregate();

        $hasChanges = $cache->getAddressHoldings() !== $holdings->toArray();

        $cache->setAddressHoldings($holdings->toArray());

        return $hasChanges;
    }

    private function cacheGenesis(StatisticsCache $cache): void
    {
        if ($cache->getGenesisAddress() !== null) {
            return;
        }

        $genesis = Transaction::orderBy('block_height', 'asc')->limit(1)->first();

        if ($genesis !== null) {
            $cache->setGenesisAddress([
                'address' => $genesis->sender->address,
                'value'   => Carbon::createFromTimestamp(Network::epoch()->timestamp)->format(DateFormat::DATE),
            ]);
        }
    }

    private function cacheNewest(): void
    {
        $newest = (new LatestWalletAggregate())->aggregate();
        if ($newest === null) {
            return;
        }

        $this->hasChanges = true;
    }

    private function cacheMostTransactions(StatisticsCache $cache): void
    {
        // A wallet's nonce increases by one for every transaction it sends
        $wallet = Wallet::query()
            ->where('nonce', '>', 0)
            ->orderBy('nonce', 'desc')
            ->limit(1)
            ->first();

        if ($wallet === null) {
            return;
        }

        $mostTransactions = [
            'address' => $wallet->address,
            'value'   => $wallet->nonce->toNumber(),
        ];

        if (! $this->hasChanges && $cache->getMostTransactions() !== $mostTransactions) {
            $this->hasChanges = true;
        }

        $cache->setMostTransactions($mostTransactions);
    }

    private function cacheLargest(StatisticsCache $cache): void
    {
        $largest = Wallet::orderBy('balance', 'desc')->limit(1)->first();

        if ($largest !== null) {
            if (! $this->hasChanges) {
                $currentValue = $cache->getLargestAddress() ?? [];
                if (Arr::get($currentValue, 'address') !== $largest->address) {
                    $this->hasChanges = true;
                } elseif (Arr::get($currentValue, 'value') !== $largest->balance->toFloat()) {
                    $this->hasChanges = true;
                }
            }

            $cache->setLargestAddress([
                'address' => $largest->address,
                'value'   => $largest->balance->toFloat(),
            ]);
        }
    }
}
