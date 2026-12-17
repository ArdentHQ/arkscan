<?php

declare(strict_types=1);

namespace App\Services\Cache;

use App\Contracts\Cache as Contract;
use App\Services\Cache\Concerns\ManagesCache;
use App\Services\Cache\Concerns\ManagesChart;
use Illuminate\Cache\TaggedCache;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

final class TransactionCache implements Contract
{
    use ManagesCache;
    use ManagesChart;

    public function getHistorical(string $period): array
    {
        return $this->get(sprintf('historical/%s', $period), []);
    }

    public function setHistorical(string $period, Collection $data): void
    {
        $this->put(sprintf('historical/%s', $period), $this->chartjs($data));
    }

    public function getHistoricalByType(string $type): int
    {
        return (int) $this->get(sprintf('type/historical/%s', $type), 0);
    }

    public function setHistoricalByType(string $type, int $count): void
    {
        $this->put(sprintf('type/historical/%s', $type), $count);
    }

    /**
     * @return array{count: int, amount: int, fee: float}
     */
    public function getHistoricalAverages(): array
    {
        return $this->get('averages', [
            'count'  => 0,
            'amount' => 0,
            'fee'    => 0,
        ]);
    }

    /**
     * @param array{count: int, amount: int, fee: float} $averages
     */
    public function setHistoricalAverages(array $averages): void
    {
        $this->put('averages', $averages);
    }

    public function getLargestIdByAmount(): ?string
    {
        return $this->get('largest/amount');
    }

    public function setLargestIdByAmount(string $id): void
    {
        $this->put('largest/amount', $id);
    }

    /**
     * @return array{timestamp: ?int, months: array<string, array{count: int, amount: string, fee: string, multipayment: string, blocks: int}>, types: array<string, int>}|null
     */
    public function getSettledTotals(): ?array
    {
        return $this->get('settled_totals');
    }

    /**
     * @param array{timestamp: ?int, months: array<string, array{count: int, amount: string, fee: string, multipayment: string, blocks: int}>, types: array<string, int>} $totals
     */
    public function setSettledTotals(array $totals): void
    {
        $this->put('settled_totals', $totals);
    }

    /**
     * @return array{timestamp: int, hash: ?string, amount: string}|null
     */
    public function getSettledLargest(): ?array
    {
        return $this->get('settled_largest');
    }

    /**
     * @param array{timestamp: int, hash: ?string, amount: string} $largest
     */
    public function setSettledLargest(array $largest): void
    {
        $this->put('settled_largest', $largest);
    }

    public function getCache(): TaggedCache
    {
        return Cache::tags('transaction');
    }
}
