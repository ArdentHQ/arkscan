<?php

declare(strict_types=1);

namespace App\Services\Transactions;

use App\Models\Transaction;
use App\Services\Blocks\SettledBlock;
use App\Services\Cache\TransactionCache;
use App\Services\Transactions\Aggregates\LargestTransactionAggregate;
use Brick\Math\BigDecimal;

/**
 * Finds the largest transaction by keeping the largest one up to the settled block and only searching newer transactions on each call.
 */
final class LargestTransaction
{
    public function __construct(private TransactionCache $cache = new TransactionCache())
    {
    }

    public function current(): ?Transaction
    {
        $aggregate        = new LargestTransactionAggregate();
        $settledTimestamp = SettledBlock::timestamp();
        if ($settledTimestamp === null) {
            return $aggregate->aggregate();
        }

        $settled = $this->cache->getSettledLargest();

        if ($settled === null || $settled['timestamp'] > SettledBlock::tipTimestamp()) {
            $settled = $this->toSettled($aggregate->aggregate(null, $settledTimestamp), $settledTimestamp);
        } elseif ($settledTimestamp > $settled['timestamp']) {
            $settled = $this->largest(
                $settled,
                $this->toSettled($aggregate->aggregate($settled['timestamp'], $settledTimestamp), $settledTimestamp),
            );
        }

        $settled['timestamp'] = max($settled['timestamp'], $settledTimestamp);

        $this->cache->setSettledLargest($settled);

        $recent = $this->toSettled($aggregate->aggregate($settled['timestamp']), $settled['timestamp']);
        $result = $this->largest($settled, $recent);

        if ($result['hash'] === null) {
            return null;
        }

        return Transaction::find($result['hash']);
    }

    /**
     * @return array{timestamp: int, hash: ?string, amount: string}
     */
    private function toSettled(?Transaction $transaction, int $timestamp): array
    {
        return [
            'timestamp' => $timestamp,
            'hash'      => $transaction?->hash,
            'amount'    => $transaction === null ? '0' : LargestTransactionAggregate::amountOf($transaction),
        ];
    }

    /**
     * @param array{timestamp: int, hash: ?string, amount: string} $current
     * @param array{timestamp: int, hash: ?string, amount: string} $candidate
     *
     * @return array{timestamp: int, hash: ?string, amount: string}
     */
    private function largest(array $current, array $candidate): array
    {
        if ($candidate['hash'] === null) {
            return $current;
        }

        // On equal amounts the newer transaction wins, as the candidate always comes after the current one
        if ($current['hash'] === null || BigDecimal::of($candidate['amount'])->isGreaterThanOrEqualTo($current['amount'])) {
            return $candidate;
        }

        return $current;
    }
}
