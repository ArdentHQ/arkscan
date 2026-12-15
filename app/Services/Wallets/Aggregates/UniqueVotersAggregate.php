<?php

declare(strict_types=1);

namespace App\Services\Wallets\Aggregates;

use App\Models\Wallet;
use stdClass;

final class UniqueVotersAggregate
{
    /**
     * @return array{most: array{address: string, voter_count: int}, least: array{address: string, voter_count: int}}|null
     */
    public function aggregate(): ?array
    {
        $results = Wallet::query()
            ->toBase()
            ->selectRaw('attributes->>\'vote\' as address, COUNT(*) as voter_count')
            ->where('balance', '>=', 1 * config('currencies.notation.crypto', 1e18))
            ->whereRaw('attributes->>\'vote\' IS NOT NULL')
            ->groupByRaw('attributes->>\'vote\'')
            ->orderBy('voter_count', 'desc')
            ->get();

        if ($results->isEmpty()) {
            return null;
        }

        return [
            'most'  => $this->format($results->first()),
            'least' => $this->format($results->last()),
        ];
    }

    /**
     * @return array{address: string, voter_count: int}
     */
    private function format(stdClass $result): array
    {
        return [
            'address'     => $result->address,
            'voter_count' => (int) $result->voter_count,
        ];
    }
}
