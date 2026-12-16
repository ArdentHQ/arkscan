<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\StatsPeriods;
use App\Services\Cache\FeeCache;
use App\Services\Transactions\Aggregates\Fees\HistoricalAggregateFactory;
use App\Services\Transactions\TransactionTotals;
use ArkEcosystem\Crypto\Utils\UnitConverter;
use Illuminate\Console\Command;

final class CacheFees extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'explorer:cache-fees';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Cache expensive fee aggregates.';

    public function handle(FeeCache $cache): void
    {
        $months = (new TransactionTotals())->current()['months'];

        $cache->setHistorical(
            StatsPeriods::ALL,
            collect($months)->map(fn ($month) => UnitConverter::formatUnits($month['fee'], 'wei')->toFloat()),
        );

        collect([
            StatsPeriods::DAY,
            StatsPeriods::WEEK,
            StatsPeriods::MONTH,
            StatsPeriods::QUARTER,
            StatsPeriods::YEAR,
        ])->each(function ($period) use ($cache): void {
            $cache->setHistorical($period, HistoricalAggregateFactory::make($period)->aggregate());
        });
    }
}
