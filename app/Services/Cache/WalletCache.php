<?php

declare(strict_types=1);

namespace App\Services\Cache;

use App\Contracts\Cache as Contract;
use App\Models\Token;
use App\Models\Wallet;
use App\Services\Cache\Concerns\ManagesCache;
use Closure;
use Illuminate\Cache\TaggedCache;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

final class WalletCache implements Contract
{
    use ManagesCache;

    public function getKnown(): array
    {
        return $this->memo('known', fn () => $this->get('known', []));
    }

    public function setKnown(Closure $callback, bool $force = false): array
    {
        if ($force) {
            $this->forget('known');
        }

        RequestScopedCache::forget($this->memoKey('known'));

        return $this->remember('known', now()->addDay(), $callback);
    }

    public function getWhitelistedTokens(): array
    {
        return $this->get('whitelisted_tokens', []);
    }

    public function setWhitelistedTokens(Closure $callback, bool $force = false): array
    {
        if ($force) {
            $this->forget('whitelisted_tokens');
        }

        return $this->remember('whitelisted_tokens', now()->addDay(), $callback);
    }

    public function getLastBlock(string $address): array
    {
        return $this->get(sprintf('last_block/%s', $address), []);
    }

    public function setLastBlock(string $address, array $blocks): void
    {
        $this->put(sprintf('last_block/%s', $address), $blocks);
    }

    public function getPerformance(string $address): array
    {
        return $this->get(sprintf('performance/%s', $address), [true, true]);
    }

    public function setPerformance(string $address, array $value): void
    {
        $this->put(sprintf('performance/%s', $address), $value);
    }

    public function getPerformanceRound(): ?int
    {
        $round = $this->get('performance_round');

        return $round === null ? null : (int) $round;
    }

    public function setPerformanceRound(int $round): void
    {
        $this->put('performance_round', $round);
    }

    public function getProductivity(string $address): float
    {
        return (float) $this->get(sprintf('productivity/%s', $address), -1);
    }

    public function setProductivity(string $address, float $value): void
    {
        $this->put(sprintf('productivity/%s', $address), $value);
    }

    public function getResignationId(string $address): ?string
    {
        return $this->get(sprintf('resignation_id/%s', $address));
    }

    public function setResignationId(string $address, string $id): void
    {
        $this->put(sprintf('resignation_id/%s', $address), $id);
    }

    public function getVote(string $address): ?Wallet
    {
        return $this->get(sprintf('vote/%s', $address));
    }

    public function setVote(string $address, Wallet $value): void
    {
        $this->put(sprintf('vote/%s', $address), $value);
    }

    public function getValidator(string $address): ?Wallet
    {
        $key = sprintf('validator/%s', $address);

        return $this->memo($key, fn () => $this->get($key));
    }

    public function setValidator(string $address, Wallet $wallet): void
    {
        $key = sprintf('validator/%s', $address);

        RequestScopedCache::forget($this->memoKey($key));

        $this->put($key, $wallet);
    }

    public function getWalletNameByAddress(string $address): ?string
    {
        $key = sprintf('name_by_address/%s', $address);

        return $this->memo($key, fn () => $this->get($key));
    }

    public function setWalletNameByAddress(string $address, string $name): void
    {
        $key = sprintf('name_by_address/%s', $address);

        RequestScopedCache::forget($this->memoKey($key));

        $this->put($key, $name);
    }

    public function forgetWalletNameByAddress(string $address): void
    {
        $key = sprintf('name_by_address/%s', $address);

        RequestScopedCache::forget($this->memoKey($key));

        $this->forget($key);
    }

    public function getVoterCount(string $address): int
    {
        return (int) $this->get(sprintf('voter_count/%s', $address), 0);
    }

    public function setVoterCount(string $address, int $count): void
    {
        $this->put(sprintf('voter_count/%s', $address), $count);
    }

    public function getMissedBlocks(string $address): int
    {
        return (int) $this->get(sprintf('missed_blocks/%s', $address), 0);
    }

    public function setMissedBlocks(string $address, int $value): void
    {
        $this->put(sprintf('missed_blocks/%s', $address), $value);
    }

    public function getTokens(): Collection
    {
        return $this->memo('tokens', fn () => $this->get('tokens', collect()));
    }

    public function setTokens(Collection $addresses): void
    {
        RequestScopedCache::forget($this->memoKey('tokens'));

        $this->put('tokens', $addresses);
    }

    public function getToken(string $address): ?Token
    {
        return $this->getTokens()->get(strtolower($address));
    }

    /**
     * Pages read the same wallet values once per row, so keep them for the rest of the request.
     */
    private function memo(string $key, Closure $callback): mixed
    {
        return RequestScopedCache::remember($this->memoKey($key), $callback);
    }

    private function memoKey(string $key): string
    {
        return 'wallet-cache:'.$key;
    }

    public function getCache(): TaggedCache
    {
        return Cache::tags('wallet');
    }
}
