<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Facades\Rounds;
use App\Models\ForgingStats;
use App\Services\Cache\WalletCache;
use App\Services\Monitor\Monitor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Mattiasgeniar\Percentage\Percentage;

final class CacheDelegateProductivity extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'explorer:cache-delegate-productivity';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Calculate and cache the productivity for each active delegate.';

    public function handle(WalletCache $cache): void
    {
        $publicKeys = Rounds::allByRound(Monitor::roundNumber())->pluck('public_key');

        $stats = ForgingStats::query()
            ->whereIn('public_key', $publicKeys)
            ->groupBy('public_key')
            ->select([
                'public_key',
                DB::raw('COUNT(*) FILTER (WHERE forged) as forged'),
                DB::raw('COUNT(*) FILTER (WHERE NOT forged) as missed'),
            ])
            ->toBase()
            ->get()
            ->keyBy('public_key');

        foreach ($publicKeys as $publicKey) {
            $row    = $stats->get($publicKey);
            $forged = (int) ($row->forged ?? 0);
            $missed = (int) ($row->missed ?? 0);
            $total  = $forged + $missed;

            $cache->setMissedBlocks($publicKey, $missed);
            $cache->setProductivity($publicKey, $total > 0 ? Percentage::calculate($forged, $total) : 0);
        }
    }
}
