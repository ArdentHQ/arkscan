<?php

declare(strict_types=1);

namespace App\Services\Addresses\Aggregates;

use App\Enums\CoreTransactionTypeEnum;
use App\Facades\Network;
use App\Models\Transaction;
use App\Models\Wallet;
use App\Services\Cache\StatisticsCache;
use ARKEcosystem\Foundation\UserInterface\Support\DateFormat;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class LatestWalletAggregate
{
    /**
     * Find the newest wallet (by its first received transaction) among the transactions since the previous check.
     *
     * Returns null when no wallet received its first transaction since then.
     */
    public function aggregate(): ?Wallet
    {
        $cache = new StatisticsCache();

        $toTimestamp = Transaction::max('timestamp');
        if ($toTimestamp === null) {
            return null;
        }

        $toTimestamp   = (int) $toTimestamp;
        $fromTimestamp = $cache->getNewestAddressCheckedTimestamp();
        if ($fromTimestamp !== null && $fromTimestamp >= $toTimestamp) {
            return null;
        }

        $newest = $this->findNewest($fromTimestamp, $toTimestamp);

        $cache->setNewestAddressCheckedTimestamp($toTimestamp);

        if ($newest === null) {
            return null;
        }

        $cache->setNewestAddress([
            'address'   => $newest->address,
            'timestamp' => $newest->timestamp,
            'value'     => Carbon::createFromTimestamp((int) $newest->timestamp + (int) Network::epoch()->timestamp)->format(DateFormat::DATE),
        ]);

        return $newest;
    }

    private function findNewest(?int $fromTimestamp, int $toTimestamp): ?Wallet
    {
        $query = Wallet::query()
            ->select('wallets.address', DB::raw('MIN(recipients.timestamp) as timestamp'))
            ->joinSub($this->recipients($fromTimestamp, $toTimestamp), 'recipients', 'recipients.recipient', '=', 'wallets.address')
            ->groupBy('wallets.address')
            ->orderBy('timestamp', 'desc');

        // Without a previous check every recipient's first transaction is in range
        if ($fromTimestamp === null) {
            return $query->first();
        }

        foreach ($query->get() as $candidate) {
            if (! $this->receivedBefore($candidate->address, $fromTimestamp)) {
                return $candidate;
            }
        }

        return null;
    }

    private function recipients(?int $fromTimestamp, int $toTimestamp): Builder
    {
        $standard = DB::connection('explorer')
            ->table('transactions')
            ->select(['recipient_id as recipient', 'timestamp'])
            ->where('type', '!=', CoreTransactionTypeEnum::MULTI_PAYMENT)
            ->whereNotNull('recipient_id')
            ->whereNotNull('sender_public_key')
            ->when($fromTimestamp !== null, fn ($query) => $query->where('timestamp', '>', $fromTimestamp))
            ->where('timestamp', '<=', $toTimestamp);

        $multipayments = DB::connection('explorer')
            ->query()
            ->selectRaw('payment->>\'recipientId\' as recipient, transactions.timestamp')
            ->fromRaw('transactions, jsonb_array_elements(transactions.asset->\'payments\') as payment')
            ->where('transactions.type', CoreTransactionTypeEnum::MULTI_PAYMENT)
            ->when($fromTimestamp !== null, fn ($query) => $query->where('transactions.timestamp', '>', $fromTimestamp))
            ->where('transactions.timestamp', '<=', $toTimestamp);

        return $standard->unionAll($multipayments);
    }

    private function receivedBefore(string $address, int $timestamp): bool
    {
        $hasStandard = Transaction::query()
            ->where('recipient_id', $address)
            ->where('type', '!=', CoreTransactionTypeEnum::MULTI_PAYMENT)
            ->whereNotNull('sender_public_key')
            ->where('timestamp', '<=', $timestamp)
            ->exists();

        if ($hasStandard) {
            return true;
        }

        return Transaction::query()
            ->where('type', CoreTransactionTypeEnum::MULTI_PAYMENT)
            ->where('timestamp', '<=', $timestamp)
            ->whereRaw('asset->\'payments\' @> ?::jsonb', [json_encode([['recipientId' => $address]])])
            ->exists();
    }
}
