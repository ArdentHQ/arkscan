<?php

declare(strict_types=1);

namespace App\Services\Transactions\Aggregates;

use App\Models\Transaction;

final class LargestTransactionAggregate
{
    public function aggregate(?int $fromTimestamp = null, ?int $toTimestamp = null): ?Transaction
    {
        return Transaction::query()
            ->when($fromTimestamp !== null, fn ($query) => $query->where('timestamp', '>', $fromTimestamp))
            ->when($toTimestamp !== null, fn ($query) => $query->where('timestamp', '<=', $toTimestamp))
            ->orderBy('value', 'desc')
            ->orderBy('timestamp', 'desc')
            ->limit(1)
            ->first();
    }

    public static function amountOf(Transaction $transaction): string
    {
        return (string) $transaction->value->valueOf()->toBigInteger();
    }
}
