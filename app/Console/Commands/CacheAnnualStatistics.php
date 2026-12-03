<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\DispatchesStatisticsEvents;
use App\Enums\CoreTransactionTypeEnum;
use App\Events\Statistics\AnnualData;
use App\Facades\Network;
use App\Services\BigNumber;
use App\Services\Cache\StatisticsCache;
use App\Services\Transactions\TransactionTotals;
use Brick\Math\BigDecimal;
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

        $epoch           = Network::epoch()->timestamp;
        $transactionData = DB::connection('explorer')
            ->query()
            ->select([
                DB::raw('DATE_PART(\'year\', TO_TIMESTAMP(transactions.timestamp + '.$epoch.')) AS year'),
                DB::raw('COUNT(DISTINCT(transactions.id)) AS transactions'),
                DB::raw('SUM(amount) / 1e8 AS amount'),
                DB::raw('SUM(fee) / 1e8 AS fees'),
            ])
            ->from('transactions')
            ->groupBy('year')
            ->orderBy('year')
            ->get();

        $multipaymentData = DB::connection('explorer')
                ->query()
                ->select([
                    DB::raw('DATE_PART(\'year\', TO_TIMESTAMP(transactions.timestamp + '.$epoch.')) AS year'),
                    DB::raw('SUM((payment->>\'amount\')::bigint) / 1e8 AS amount'),
                ])
                ->fromRaw('transactions LEFT JOIN LATERAL jsonb_array_elements(asset->\'payments\') AS payment on true')
                ->where('transactions.type', '=', CoreTransactionTypeEnum::MULTI_PAYMENT)
                ->groupBy('year')
                ->orderBy('year')
                ->get();

        $blocksData = DB::connection('explorer')
            ->query()
            ->select([
                DB::raw('DATE_PART(\'year\', TO_TIMESTAMP(blocks.timestamp + '.$epoch.')) AS year'),
                DB::raw('COUNT(*) as blocks'),
            ])
            ->from('blocks')
            ->groupBy('year')
            ->orderBy('year')
            ->get();

        $transactionData->each(function ($item, $key) use ($blocksData, $multipaymentData, $cache) {
            // Find corresponding multipayment amount
            $multipaymentAmount = $multipaymentData->first(function ($value) use ($item) {
                return $value->year === $item->year;
            })->amount ?? '0';

            $volume = BigNumber::new($item->amount)->plus($multipaymentAmount)->__toString();

            $blocks = $blocksData->get($key)->blocks ?? 0;

            if (! $this->hasChanges) {
                $existingData = $cache->getAnnualData((int) $item->year) ?? [];
                if (Arr::get($existingData, 'transactions') !== $item->transactions) {
                    $this->hasChanges = true;
                }

                if (! $this->hasChanges && Arr::get($existingData, 'blocks') !== $blocks) {
                    $this->hasChanges = true;
                }
            }

            $cache->setAnnualData(
                (int) $item->year,
                (int) $item->transactions,
                $volume,
                $item->fees,
                $blocks, // We assume to have the same amount of entries for blocks and transactions (years)
            );
        });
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

        $volume = (string) BigDecimal::ofUnscaledValue($amount->toBigInteger(), 8);
        $fees   = (string) BigDecimal::ofUnscaledValue($fee->toBigInteger(), 8);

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
            $fees,
            $blocksData,
        );
    }
}
