<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\DispatchesStatisticsEvents;
use App\Events\Statistics\AnnualData;
use App\Facades\Network;
use App\Models\Scopes\MultiPaymentTotalAmountScope;
use App\Models\Transaction;
use App\Services\BigNumber;
use App\Services\Cache\StatisticsCache;
use App\Services\Transactions\TransactionTotals;
use ArkEcosystem\Crypto\Utils\UnitConverter;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class CacheAnnualStatistics extends Command
{
    use DispatchesStatisticsEvents;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'explorer:cache-annual-statistics {--all}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Cache expensive annual statistics, use --all for the first run';

    public function handle(StatisticsCache $cache): void
    {
        $this->cacheAllYears($cache);
        $this->cacheCurrentYear($cache);

        $this->dispatchEvent(AnnualData::class);
    }

    private function hasCachedAll(StatisticsCache $cache): bool
    {
        return $cache->getAnnualData(Network::epoch()->year) !== null;
    }

    private function cacheAllYears(StatisticsCache $cache): void
    {
        if ($this->hasCachedAll($cache) && $this->option('all') === false) {
            return;
        }

        $transactionData = Transaction::select([
                DB::raw('DATE_PART(\'year\', TO_TIMESTAMP((transactions.timestamp) / 1000)) AS year'),
                DB::raw('COUNT(DISTINCT(transactions.hash)) AS transactions'),
                DB::raw(sprintf('(SUM(value) FILTER (WHERE COALESCE(is_multipayment, FALSE) != TRUE)) / 1e%d AS value', config('currencies.decimals.crypto', 18))),
                DB::raw(sprintf('SUM(gas_price * COALESCE(gas_used, 0)) AS fees')),
                DB::raw('COALESCE(SUM(recipient_amount), 0) as recipient_value'),
            ])
            ->withScope(MultiPaymentTotalAmountScope::class)
            ->groupBy('year')
            ->orderBy('year')
            ->get();

        $blocksData = DB::connection('explorer')
            ->query()
            ->select([
                DB::raw('DATE_PART(\'year\', TO_TIMESTAMP((blocks.timestamp) / 1000)) AS year'),
                DB::raw('COUNT(*) as blocks'),
            ])
            ->from('blocks')
            ->groupBy('year')
            ->orderBy('year')
            ->get();

        foreach ($transactionData as $key => $item) {
            $itemData = $item->toArray();
            if (! $this->hasChanges) {
                $existingData = $cache->getAnnualData((int) $itemData['year']) ?? [];
                if (Arr::get($existingData, 'transactions') !== $itemData['transactions']) {
                    $this->hasChanges = true;
                }

                if (! $this->hasChanges && Arr::get($existingData, 'blocks') !== $blocksData->get($key)?->blocks) {
                    $this->hasChanges = true;
                }
            }

            $cache->setAnnualData(
                (int) $itemData['year'],
                (int) $itemData['transactions'],
                (string) $itemData['value']->plus(UnitConverter::formatUnits($itemData['recipient_value'], 'ark')),
                (string) BigNumber::new(UnitConverter::formatUnits($itemData['fees'], 'ark')),
                $blocksData->get($key)?->blocks, // We assume to have the same value of entries for blocks and transactions (years)
            );
        }
    }

    private function cacheCurrentYear(StatisticsCache $cache): void
    {
        $year = Carbon::now()->year;

        $transactionCount = 0;
        $blocksData       = 0;
        $amount           = BigDecimal::zero();
        $fee              = BigDecimal::zero();

        foreach ((new TransactionTotals())->current()['months'] as $month => $totals) {
            if (! str_starts_with($month, $year.'-')) {
                continue;
            }

            $transactionCount += $totals['count'];
            $blocksData += $totals['blocks'];
            $amount = $amount->plus($totals['amount'])->plus($totals['multipayment']);
            $fee    = $fee->plus($totals['fee']);
        }

        // Same scale the database gives for the past years (SUM(value) / 1e18)
        $volume = $transactionCount === 0
            ? '0'
            : (string) $amount->dividedBy(BigDecimal::of(10)->power((int) config('currencies.decimals.crypto', 18)), 16, RoundingMode::Down);
        $fees = (string) $fee->toBigInteger();

        if (! $this->hasChanges) {
            $existingData = $cache->getAnnualData($year) ?? [];
            if (Arr::get($existingData, 'transactions', 0) !== $transactionCount) {
                $this->hasChanges = true;
            }

            if (! $this->hasChanges && Arr::get($existingData, 'blocks', 0) !== $blocksData) {
                $this->hasChanges = true;
            }
        }

        $cache->setAnnualData(
            $year,
            $transactionCount,
            $volume,
            (string) BigNumber::new(UnitConverter::formatUnits($fees, 'ark')),
            $blocksData,
        );
    }
}
