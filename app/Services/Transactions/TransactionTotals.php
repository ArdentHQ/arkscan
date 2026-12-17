<?php

declare(strict_types=1);

namespace App\Services\Transactions;

use App\Enums\StatsTransactionType;
use App\Models\Scopes\MultiPaymentScope;
use App\Models\Scopes\TransferScope;
use App\Models\Scopes\UnvoteScope;
use App\Models\Scopes\UsernameRegistrationScope;
use App\Models\Scopes\UsernameResignationScope;
use App\Models\Scopes\ValidatorRegistrationScope;
use App\Models\Scopes\ValidatorResignationScope;
use App\Models\Scopes\ValidatorUpdateScope;
use App\Models\Scopes\VoteScope;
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
 *
 * Amounts and fees are kept in wei. `amount` holds the value of non-multipayment transactions
 * and `multipayment` the amounts paid out to multipayment recipients.
 */
final class TransactionTotals
{
    private const TYPE_SCOPES = [
        StatsTransactionType::TRANSFER               => TransferScope::class,
        StatsTransactionType::MULTIPAYMENT           => MultiPaymentScope::class,
        StatsTransactionType::VOTE                   => VoteScope::class,
        StatsTransactionType::UNVOTE                 => UnvoteScope::class,
        StatsTransactionType::VALIDATOR_REGISTRATION => ValidatorRegistrationScope::class,
        StatsTransactionType::VALIDATOR_RESIGNATION  => ValidatorResignationScope::class,
        StatsTransactionType::VALIDATOR_UPDATE       => ValidatorUpdateScope::class,
        StatsTransactionType::USERNAME_REGISTRATION  => UsernameRegistrationScope::class,
        StatsTransactionType::USERNAME_RESIGNATION   => UsernameResignationScope::class,
    ];

    private const EMPTY_MONTH = [
        'count'        => 0,
        'amount'       => '0',
        'fee'          => '0',
        'multipayment' => '0',
        'blocks'       => 0,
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

        $transactions = $this->inRange(DB::connection('explorer')->table('transactions'), $from, $to, 'transactions.timestamp')
            ->selectRaw(self::month('transactions.timestamp').' as month')
            ->selectRaw('COUNT(*) as count')
            ->selectRaw('SUM(transactions.value) FILTER (WHERE NOT EXISTS (SELECT 1 FROM multi_payments WHERE multi_payments.hash = transactions.hash)) as amount')
            ->selectRaw('SUM(transactions.gas_price * COALESCE(transactions.gas_used, 0)) as fee')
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
                ->table('multi_payments')
                ->join('transactions', 'transactions.hash', '=', 'multi_payments.hash'),
            $from,
            $to,
            'transactions.timestamp'
        )
            ->selectRaw(self::month('transactions.timestamp').' as month')
            ->selectRaw('SUM(multi_payments.amount) as amount')
            ->groupBy('month')
            ->get();

        foreach ($multipayments as $row) {
            $month = $this->monthTotals($totals, $row->month);

            $month['multipayment'] = $this->add($month['multipayment'], $row->amount);

            $totals['months'][$row->month] = $month;
        }

        $blocks = $this->inRange(DB::connection('explorer')->table('blocks'), $from, $to, 'blocks.timestamp')
            ->selectRaw(self::month('blocks.timestamp').' as month')
            ->selectRaw('COUNT(*) as count')
            ->groupBy('month')
            ->get();

        foreach ($blocks as $row) {
            $month = $this->monthTotals($totals, $row->month);

            $month['blocks'] += (int) $row->count;

            $totals['months'][$row->month] = $month;
        }

        foreach (self::TYPE_SCOPES as $type => $scope) {
            $count = $this->inRange(Transaction::withScope($scope)->toBase(), $from, $to, 'transactions.timestamp')->count();

            $totals['types'][$type] = ($totals['types'][$type] ?? 0) + $count;
        }

        ksort($totals['months']);

        return $totals;
    }

    private function inRange(Builder $query, ?int $from, ?int $to, string $column): Builder
    {
        if ($from !== null) {
            $query->where($column, '>', $from);
        }

        if ($to !== null) {
            $query->where($column, '<=', $to);
        }

        return $query;
    }

    /**
     * @param literal-string $column
     *
     * @return literal-string
     */
    private static function month(string $column): string
    {
        return 'to_char(to_timestamp('.$column." / 1000) AT TIME ZONE 'UTC', 'YYYY-MM')";
    }

    /**
     * @param array{timestamp: ?int, months: array<string, array{count: int, amount: string, fee: string, multipayment: string, blocks: int}>, types: array<string, int>} $totals
     *
     * @return array{count: int, amount: string, fee: string, multipayment: string, blocks: int}
     */
    private function monthTotals(array $totals, string $month): array
    {
        return $totals['months'][$month] ?? self::EMPTY_MONTH;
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

    private function add(string $current, int|float|string|null $value): string
    {
        return (string) BigDecimal::of($current)->plus(BigDecimal::of((string) ($value ?? 0)))->toBigInteger();
    }
}
