<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Contracts\RoundRepository;
use App\Facades\Network;
use App\Repositories\Concerns\ManagesCache;
use Illuminate\Cache\TaggedCache;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Cache;

final class RoundRepositoryWithCache implements RoundRepository
{
    use ManagesCache;

    /** @var array<int, array{expiresAt: int, value: SupportCollection}> */
    private array $delegates = [];

    public function __construct(private RoundRepository $rounds)
    {
    }

    public function allByRound(int $round): Collection
    {
        return $this->remember(fn () => $this->rounds->allByRound($round));
    }

    public function current(): int
    {
        return $this->rounds->current();
    }

    public function delegates(bool $withBlock = true): SupportCollection
    {
        // Called for every delegate row on the monitor, so avoid hitting the cache store for each of them.
        // remember() must be called directly from here, as the cache key is derived from the caller.
        $ttl  = Network::blockTime() / 2;
        $memo = $this->delegates[(int) $withBlock] ?? null;
        if ($memo !== null && $memo['expiresAt'] > now()->getTimestamp()) {
            return $memo['value'];
        }

        $value = $this->remember(fn () => $this->rounds->delegates($withBlock), $ttl);

        $this->delegates[(int) $withBlock] = [
            'expiresAt' => now()->getTimestamp() + $ttl,
            'value'     => $value,
        ];

        return $value;
    }

    private function getCache(): TaggedCache
    {
        return Cache::tags('rounds');
    }
}
