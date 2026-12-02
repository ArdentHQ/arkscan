<?php

declare(strict_types=1);

namespace App\Services\Transactions\Aggregates;

use App\Enums\CoreTransactionTypeEnum;
use App\Models\Transaction;
use Brick\Math\BigDecimal;
use Illuminate\Support\Arr;

final class LargestTransactionAggregate
{
    public function aggregate(?int $fromTimestamp = null, ?int $toTimestamp = null): ?Transaction
    {
        $transfer = Transaction::where('type', CoreTransactionTypeEnum::TRANSFER)
            ->when($fromTimestamp !== null, fn ($query) => $query->where('timestamp', '>', $fromTimestamp))
            ->when($toTimestamp !== null, fn ($query) => $query->where('timestamp', '<=', $toTimestamp))
            ->orderBy('amount', 'desc')
            ->limit(1)
            ->first();

        $multipayment = Transaction::query()->select('*')->from(function ($query) use ($fromTimestamp, $toTimestamp) {
            $query->from('transactions', 't')
                ->select([
                    't.*',
                    'multipayment_amount' => function ($query) {
                        $query->selectRaw('SUM(MP_AMOUNT)')
                            ->from(function ($query) {
                                $query->selectRaw('(jsonb_array_elements(mpt.asset->\'payments\')->>\'amount\')::numeric as MP_AMOUNT')
                                    ->from('transactions', 'mpt')
                                    ->whereColumn('mpt.id', 't.id');
                            }, 'b');
                    },
                ])
                ->where('t.type', CoreTransactionTypeEnum::MULTI_PAYMENT)
                ->when($fromTimestamp !== null, fn ($query) => $query->where('t.timestamp', '>', $fromTimestamp))
                ->when($toTimestamp !== null, fn ($query) => $query->where('t.timestamp', '<=', $toTimestamp));
        }, 't')
        ->orderBy('multipayment_amount', 'desc')
        ->limit(1)
        ->first();

        if ($multipayment === null) {
            return $transfer; // Will return either a value or null
        }

        if ($transfer === null) {
            return $multipayment;
        }

        if (BigDecimal::of(self::amountOf($transfer))->isGreaterThanOrEqualTo(self::amountOf($multipayment))) {
            return $transfer;
        }

        return $multipayment;
    }

    public static function amountOf(Transaction $transaction): string
    {
        if ($transaction->type !== CoreTransactionTypeEnum::MULTI_PAYMENT) {
            return (string) $transaction->amount->valueOf()->toBigInteger();
        }

        $total = BigDecimal::zero();
        foreach (Arr::get($transaction->asset ?? [], 'payments', []) as $payment) {
            $total = $total->plus(BigDecimal::of((string) Arr::get($payment, 'amount', 0)));
        }

        return (string) $total->toBigInteger();
    }
}
