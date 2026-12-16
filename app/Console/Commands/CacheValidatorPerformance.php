<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Block;
use App\Models\Round;
use App\Services\Cache\WalletCache;
use App\Services\Monitor\Monitor;
use Illuminate\Console\Command;

final class CacheValidatorPerformance extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'explorer:cache-validator-performance';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Cache the past performance for each active validator in the current round.';

    public function handle(): void
    {
        $maxRounds = 3;
        $cache     = new WalletCache();

        $mostRecentRounds = Round::query()
            ->orderBy('round', 'DESC')
            ->limit($maxRounds)
            ->get();

        /**
         * @var Round $mostRecentRound
         */
        $mostRecentRound = $mostRecentRounds->first();

        if ($cache->getPerformanceRound() === $mostRecentRound->round) {
            return;
        }

        $actualNumberOfRounds = min($maxRounds, $mostRecentRounds->count());

        /** @var array<int, array{0: int, 1: int}> $ranges */
        $ranges = $mostRecentRounds
            ->slice(1)
            ->mapWithKeys(fn (Round $round, int $index) => [
                $actualNumberOfRounds - $index - 1 => Monitor::heightRangeByRound($round),
            ])
            ->all();

        $validators = $mostRecentRound->validators;

        $proposedHeights = collect();
        if ($ranges !== []) {
            $proposedHeights = Block::query()
                ->whereBetween('number', [min(array_column($ranges, 0)), max(array_column($ranges, 1))])
                ->whereIn('proposer', $validators)
                ->toBase()
                ->select(['proposer', 'number'])
                ->get()
                ->groupBy('proposer')
                ->map(fn ($blocks) => $blocks->pluck('number')->map(fn ($number) => (int) $number));
        }

        foreach ($validators as $address) {
            $heights = $proposedHeights->get($address, collect());

            $cache->setPerformance($address, collect([0, 1])
                ->map(function (int $index) use ($ranges, $heights): ?bool {
                    if (! array_key_exists($index, $ranges)) {
                        return null;
                    }

                    [$start, $end] = $ranges[$index];

                    return $heights->contains(fn (int $height) => $height >= $start && $height <= $end);
                })
                ->all());
        }

        // The round is registered before its last block, so only skip later runs once the previous round is complete
        /** @var Round|null $previousRound */
        $previousRound = $mostRecentRounds->get(1);
        if ($previousRound !== null && Block::where('number', Monitor::heightRangeByRound($previousRound)[1])->exists()) {
            $cache->setPerformanceRound($mostRecentRound->round);
        }
    }
}
