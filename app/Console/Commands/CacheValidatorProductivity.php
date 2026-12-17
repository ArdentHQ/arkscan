<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Facades\Rounds;
use App\Models\ForgingStats;
use App\Services\Cache\WalletCache;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Mattiasgeniar\Percentage\Percentage;

final class CacheValidatorProductivity extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'explorer:cache-validator-productivity';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Calculate and cache the productivity for each active validator.';

    public function handle(WalletCache $cache): void
    {
        $addresses = Rounds::current()->validators;

        $stats = ForgingStats::query()
            ->whereIn('address', $addresses)
            ->groupBy('address')
            ->toBase()
            ->select([
                'address',
                DB::raw('COUNT(*) FILTER (WHERE forged) as forged'),
                DB::raw('COUNT(*) FILTER (WHERE NOT forged) as missed'),
            ])
            ->get()
            ->keyBy('address');

        foreach ($addresses as $address) {
            $row    = $stats->get($address);
            $forged = (int) ($row->forged ?? 0);
            $missed = (int) ($row->missed ?? 0);
            $total  = $forged + $missed;

            $cache->setMissedBlocks($address, $missed);
            $cache->setProductivity($address, $total > 0 ? Percentage::calculate($forged, $total) : 0);
        }
    }
}
