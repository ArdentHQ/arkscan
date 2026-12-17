<?php

declare(strict_types=1);

namespace App\Http\Controllers\Inertia;

use App\DTO\Inertia\Transaction as TransactionDTO;
use App\DTO\Inertia\TransactionDetails;
use App\Http\Controllers\Inertia\Concerns\WithWalletRelations;
use App\Models\MultiPayment;
use App\Models\Transaction;
use Illuminate\Database\Eloquent\Collection;
use Inertia\Inertia;
use Inertia\Response;

final class ShowTransactionController
{
    use WithWalletRelations;

    public function __invoke(Transaction $transaction): Response
    {
        return Inertia::renderWithMeta('Transaction/Show', 'transaction', [
            'transaction' => function () use ($transaction) {
                $this->loadWalletRelations(new Collection([$transaction]));

                return TransactionDTO::fromModel($transaction);
            },
            'details'    => fn () => TransactionDetails::fromModel($transaction),
            'recipients' => Inertia::defer(fn () => $this->recipients($transaction)),
        ], [
            'txid' => $transaction->hash,
        ]);
    }

    /**
     * @return array<int, array{address: string, amount: string}>
     */
    private function recipients(Transaction $transaction): array
    {
        return $transaction->multiPaymentRecipients
            ->map(fn (MultiPayment $recipient) => [
                'address' => $recipient->to,
                'amount'  => (string) $recipient->amount,
            ])
            ->values()
            ->toArray();
    }
}
