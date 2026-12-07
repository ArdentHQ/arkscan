<?php

declare(strict_types=1);

namespace App\Services\Wallets\Aggregates;

use App\Models\Wallet;
use stdClass;

final class UniqueVotersAggregate
{
    /**
     * @return array{most: array{public_key: string, voter_count: int}, least: array{public_key: string, voter_count: int}}|null
     */
    public function aggregate(): ?array
    {
        $results = Wallet::query()
            ->toBase()
            ->selectRaw('attributes->>\'vote\' as public_key, COUNT(*) as voter_count')
            ->where('balance', '>=', 1 * 1e8)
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
     * @return array{public_key: string, voter_count: int}
     */
    private function format(stdClass $result): array
    {
        return [
            'public_key'  => $result->public_key,
            'voter_count' => (int) $result->voter_count,
        ];
    }
}
