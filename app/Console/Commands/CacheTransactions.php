<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\DispatchesStatisticsEvents;
use App\Enums\StatsPeriods;
use App\Enums\StatsTransactionType;
use App\Events\Statistics\TransactionDetails;
use App\Services\Cache\Concerns\ManagesChart;
use App\Services\Cache\TransactionCache;
use App\Services\Timestamp;
use App\Services\Transactions\Aggregates\HistoricalAggregateFactory;
use App\Services\Transactions\LargestTransaction;
use App\Services\Transactions\TransactionTotals;
use Brick\Math\BigDecimal;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

final class CacheTransactions extends Command
{
    use DispatchesStatisticsEvents;
    use ManagesChart;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'explorer:cache-transactions';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Cache expensive transactions aggregates.';

    public function handle(TransactionCache $cache): void
    {
        $totals = (new TransactionTotals())->current();

        collect([
            StatsPeriods::DAY,
            StatsPeriods::WEEK,
            StatsPeriods::MONTH,
            StatsPeriods::QUARTER,
            StatsPeriods::YEAR,
        ])->each(fn ($period) => $this->setHistorical($cache, $period, HistoricalAggregateFactory::period($period)->aggregate()));

        $this->setHistorical($cache, StatsPeriods::ALL, collect($totals['months'])->map(fn ($month) => $month['count']));

        StatsTransactionType::all()
            ->each(function ($type) use ($cache, $totals) {
                $cache->setHistoricalByType($type, $totals['types'][$type] ?? 0);
            });

        $largestTransaction = (new LargestTransaction($cache))->current();
        if ($largestTransaction !== null) {
            $cache->setLargestIdByAmount($largestTransaction->id);
        }

        $cache->setHistoricalAverages($this->averages($totals['months']));

        $this->dispatchEvent(TransactionDetails::class);
    }

    private function setHistorical(TransactionCache $cache, string $period, Collection $value): void
    {
        // This covers all changes to transactions
        if (! $this->hasChanges && $cache->getHistorical($period) !== $this->chartjs($value)) {
            $this->hasChanges = true;
        }

        $cache->setHistorical($period, $value);
    }

    /**
     * @param array<string, array{count: int, amount: string, fee: string, multipayment: string, blocks: int}> $months
     *
     * @return array{count: int, amount: int, fee: int}
     */
    private function averages(array $months): array
    {
        $count  = 0;
        $amount = BigDecimal::zero();
        $fee    = BigDecimal::zero();

        foreach ($months as $month) {
            $count += $month['count'];
            $amount = $amount->plus($month['amount'])->plus($month['multipayment']);
            $fee    = $fee->plus($month['fee']);
        }

        $daysSinceEpoch = Timestamp::daysSinceEpoch();

        return [
            'count'  => (int) round($count / $daysSinceEpoch),
            'amount' => (int) round($amount->toFloat() / 1e8 / $daysSinceEpoch),
            'fee'    => (int) round($fee->toFloat() / 1e8 / $daysSinceEpoch),
        ];
    }
}
