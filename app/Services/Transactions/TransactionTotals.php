<?php

declare(strict_types=1);

namespace App\Services\Transactions;

use App\Enums\CoreTransactionTypeEnum;
use App\Enums\StatsTransactionType;
use App\Facades\Network;
use App\Models\Scopes\DelegateRegistrationScope;
use App\Models\Scopes\DelegateResignationScope;
use App\Models\Scopes\MultiPaymentScope;
use App\Models\Scopes\TransferScope;
use App\Models\Scopes\UnvoteSingleScope;
use App\Models\Scopes\VoteCombinationScope;
use App\Models\Scopes\VoteSingleScope;
use App\Models\Transaction;
use App\Services\Blocks\SettledBlock;
use App\Services\Cache\TransactionCache;
use Brick\Math\BigDecimal;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Keeps all-time transaction and block totals per month without re-reading the full tables.
 *
 * Totals up to the settled block are stored and only extended with newly settled blocks,
 * while the most recent blocks are re-read on every call so rollbacks are reflected.
 */
final class TransactionTotals
{
    private const TYPE_SCOPES = [
        StatsTransactionType::TRANSFER              => TransferScope::class,
        StatsTransactionType::MULTIPAYMENT          => MultiPaymentScope::class,
        StatsTransactionType::VOTE                  => VoteSingleScope::class,
        StatsTransactionType::UNVOTE                => UnvoteSingleScope::class,
        StatsTransactionType::SWITCH_VOTE           => VoteCombinationScope::class,
        StatsTransactionType::DELEGATE_REGISTRATION => DelegateRegistrationScope::class,
        StatsTransactionType::DELEGATE_RESIGNATION  => DelegateResignationScope::class,
    ];

    public function __construct(private TransactionCache $cache = new TransactionCache())
    {
    }

    /**
     * @return array{timestamp: ?int, months: array<string, array{count: int, amount: string, fee: string, multipayment: string, blocks: int}>, types: array<string, int>}
     */
    public function current(): array
    {
        $settledTimestamp = SettledBlock::timestamp();
        if ($settledTimestamp === null) {
            return $this->addRange($this->emptyTotals(), null, null);
        }

        $settled = $this->cache->getSettledTotals();

        if ($settled === null || $settled['timestamp'] === null || $settled['timestamp'] > SettledBlock::tipTimestamp()) {
            $settled = $this->addRange($this->emptyTotals(), null, $settledTimestamp);
        } elseif ($settledTimestamp > $settled['timestamp']) {
            $settled = $this->addRange($settled, $settled['timestamp'], $settledTimestamp);
        }

        $this->cache->setSettledTotals($settled);

        return $this->addRange($settled, $settled['timestamp'], null);
    }

    /**
     * @param array{timestamp: ?int, months: array<string, array{count: int, amount: string, fee: string, multipayment: string, blocks: int}>, types: array<string, int>} $totals
     *
     * @return array{timestamp: ?int, months: array<string, array{count: int, amount: string, fee: string, multipayment: string, blocks: int}>, types: array<string, int>}
     */
    private function addRange(array $totals, ?int $from, ?int $to): array
    {
        $totals['timestamp'] = $to;

        $transactions = $this->inRange(DB::connection('explorer')->table('transactions'), $from, $to)
            ->select(DB::raw(sprintf('%s as month, COUNT(*) as count, SUM(amount) as amount, SUM(fee) as fee', $this->month('timestamp'))))
            ->groupBy('month')
            ->get();

        foreach ($transactions as $row) {
            $month = $this->monthTotals($totals, $row->month);

            $month['count'] += (int) $row->count;
            $month['amount'] = $this->add($month['amount'], $row->amount);
            $month['fee']    = $this->add($month['fee'], $row->fee);

            $totals['months'][$row->month] = $month;
        }

        $multipayments = $this->inRange(
            DB::connection('explorer')
                ->query()
                ->fromRaw('transactions, jsonb_array_elements(transactions.asset->\'payments\') as payment')
                ->where('transactions.type', CoreTransactionTypeEnum::MULTI_PAYMENT),
            $from,
            $to,
            'transactions.timestamp'
        )
            ->select(DB::raw(sprintf('%s as month, SUM((payment->>\'amount\')::numeric) as amount', $this->month('transactions.timestamp'))))
            ->groupBy('month')
            ->get();

        foreach ($multipayments as $row) {
            $month = $this->monthTotals($totals, $row->month);

            $month['multipayment'] = $this->add($month['multipayment'], $row->amount);

            $totals['months'][$row->month] = $month;
        }

        $blocks = $this->inRange(DB::connection('explorer')->table('blocks'), $from, $to)
            ->select(DB::raw(sprintf('%s as month, COUNT(*) as count', $this->month('timestamp'))))
            ->groupBy('month')
            ->get();

        foreach ($blocks as $row) {
            $month = $this->monthTotals($totals, $row->month);

            $month['blocks'] += (int) $row->count;

            $totals['months'][$row->month] = $month;
        }

        foreach (self::TYPE_SCOPES as $type => $scope) {
            $count = $this->inRange(Transaction::withScope($scope)->toBase(), $from, $to)->count();

            $totals['types'][$type] = ($totals['types'][$type] ?? 0) + $count;
        }

        ksort($totals['months']);

        return $totals;
    }

    private function inRange(Builder $query, ?int $from, ?int $to, string $column = 'timestamp'): Builder
    {
        if ($from !== null) {
            $query->where($column, '>', $from);
        }

        if ($to !== null) {
            $query->where($column, '<=', $to);
        }

        return $query;
    }

    private function month(string $column): string
    {
        return sprintf("to_char(to_timestamp(%d + %s) AT TIME ZONE 'UTC', 'YYYY-MM')", Network::epoch()->timestamp, $column);
    }

    /**
     * @param array{timestamp: ?int, months: array<string, array{count: int, amount: string, fee: string, multipayment: string, blocks: int}>, types: array<string, int>} $totals
     *
     * @return array{count: int, amount: string, fee: string, multipayment: string, blocks: int}
     */
    private function monthTotals(array $totals, string $month): array
    {
        return $totals['months'][$month] ?? [
            'count'        => 0,
            'amount'       => '0',
            'fee'          => '0',
            'multipayment' => '0',
            'blocks'       => 0,
        ];
    }

    /**
     * @return array{timestamp: ?int, months: array<string, array{count: int, amount: string, fee: string, multipayment: string, blocks: int}>, types: array<string, int>}
     */
    private function emptyTotals(): array
    {
        return [
            'timestamp' => null,
            'months'    => [],
            'types'     => [],
        ];
    }

    private function add(string $current, int|string|null $value): string
    {
        return (string) BigDecimal::of($current)->plus(BigDecimal::of((string) ($value ?? 0)))->toBigInteger();
    }
}
