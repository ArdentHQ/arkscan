<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Facades\Network;
use App\Models\Block;
use App\Models\Round;
use App\Services\Cache\WalletCache;
use App\Services\Monitor\Monitor;
use Illuminate\Console\Command;

final class CacheDelegatePerformance extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'explorer:cache-delegate-performance';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Cache the past performance for each active delegate in the current round.';

    public function handle(): void
    {
        $cache = new WalletCache();
        $round = Monitor::roundNumber();

        if ($cache->getPerformanceRound() === $round) {
            return;
        }

        [$firstRangeStart, $firstRangeEnd]   = Monitor::heightRangeByRound($round - 2);
        [$secondRangeStart, $secondRangeEnd] = Monitor::heightRangeByRound($round - 1);

        $publicKeys = Round::query()
            ->where('round', $round)
            ->orderBy('balance', 'desc')
            ->orderBy('public_key', 'asc')
            ->limit(Network::delegateCount())
            ->pluck('public_key');

        $forgedHeights = Block::query()
            ->whereBetween('height', [$firstRangeStart, $secondRangeEnd])
            ->whereIn('generator_public_key', $publicKeys)
            ->toBase()
            ->select(['generator_public_key', 'height'])
            ->get()
            ->groupBy('generator_public_key')
            ->map(fn ($blocks) => $blocks->pluck('height')->map(fn ($height) => (int) $height));

        foreach ($publicKeys as $publicKey) {
            $heights = $forgedHeights->get($publicKey, collect());

            $cache->setPerformance($publicKey, [
                $heights->contains(fn (int $height) => $height >= $firstRangeStart && $height <= $firstRangeEnd),
                $heights->contains(fn (int $height) => $height >= $secondRangeStart && $height <= $secondRangeEnd),
            ]);
        }

        // Only skip later runs in this round once the previous round is fully stored, as the round can be registered before its last block is
        if (Block::where('height', $secondRangeEnd)->exists()) {
            $cache->setPerformanceRound($round);
        }
    }
}
