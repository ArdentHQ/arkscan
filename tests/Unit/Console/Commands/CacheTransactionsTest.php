<?php

declare(strict_types=1);

use App\Contracts\Network as NetworkContract;
use App\Enums\StatsPeriods;
use App\Enums\StatsTransactionType;
use App\Events\Statistics\TransactionDetails;
use App\Facades\Network;
use App\Models\MultiPayment;
use App\Models\Transaction;
use App\Services\BigNumber;
use App\Services\Cache\TransactionCache;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Tests\Stubs\NetworkStub;

function stubNetwork(): void
{
    $networkStub = new NetworkStub(
        true,
        Carbon::parse('2024-04-06 15:22:19'),
    );

    app()->singleton(NetworkContract::class, fn () => $networkStub);

    Network::swap($networkStub);
}

it('should cache data', function (): void {
    Event::fake();

    $this->travelTo(Carbon::parse('2024-04-08 15:22:19'));

    stubNetwork();

    $cache = new TransactionCache();

    Transaction::factory(2)
        ->validatorRegistration('5c038505a35f9D20435EDafa79A4F8Bbc643BB86')
        ->create([
            'value'     => 0,
            'gas_price' => 9,
            'status'    => true,
        ]);

    Transaction::factory(3)
        ->transfer()
        ->create([
            'value'     => 2000 * 1e18,
            'gas_price' => 10,
            'status'    => true,
        ]);

    Transaction::factory(4)
        ->multiPayment(['0x5c038505a35f9D20435EDafa79A4F8Bbc643BB86'], [BigNumber::new(3000 * 1e18)])
        ->create([
            'value'     => 0,
            'gas_price' => 11,
            'status'    => true,
        ])
        ->each(function (Transaction $transaction) {
            MultiPayment::factory()
                ->create([
                    'to'     => '0x5c038505a35f9D20435EDafa79A4F8Bbc643BB86',
                    'from'   => $transaction->from,
                    'hash'   => $transaction->hash,
                    'amount' => BigNumber::new(3000 * 1e18),
                ]);
        });

    $largestTransaction = Transaction::factory()
        ->transfer()
        ->create([
            'value'     => 9000 * 1e18,
            'gas_price' => 10,
            'status'    => true,
        ]);

    expect(Transaction::count())->toBe(10);

    $transactionCount = (int) round(10 / 2);
    $totalAmount      = (int) round(((3 * 2000) + 9000 + (4 * 3000)) / 2);
    $totalFees        = (float) round(((9 * 2) + (10 * 3) + (11 * 4) + 10) * 21000) / 2 / 1e18;

    Artisan::call('explorer:cache-transactions');

    expect($cache->getHistoricalByType(StatsTransactionType::TRANSFER))->toBe(4);
    expect($cache->getHistoricalByType(StatsTransactionType::MULTIPAYMENT))->toBe(4);
    expect($cache->getHistoricalByType(StatsTransactionType::VALIDATOR_REGISTRATION))->toBe(2);
    expect($cache->getHistoricalByType(StatsTransactionType::VALIDATOR_RESIGNATION))->toBe(0);
    expect($cache->getHistoricalByType(StatsTransactionType::VALIDATOR_UPDATE))->toBe(0);
    expect($cache->getHistoricalByType(StatsTransactionType::UNVOTE))->toBe(0);
    expect($cache->getHistoricalByType(StatsTransactionType::VOTE))->toBe(0);

    expect($cache->getHistorical(StatsPeriods::DAY))->toEqual([
        'labels' => [
            0  => '16',
            1  => '17',
            2  => '18',
            3  => '19',
            4  => '20',
            5  => '21',
            6  => '22',
            7  => '23',
            8  => '00',
            9  => '01',
            10 => '02',
            11 => '03',
            12 => '04',
            13 => '05',
            14 => '06',
            15 => '07',
            16 => '08',
            17 => '09',
            18 => '10',
            19 => '11',
            20 => '12',
            21 => '13',
            22 => '14',
            23 => '15',
        ],
        'datasets' => [
            0  => 0,
            1  => 0,
            2  => 0,
            3  => 0,
            4  => 0,
            5  => 0,
            6  => 0,
            7  => 0,
            8  => 0,
            9  => 0,
            10 => 0,
            11 => 0,
            12 => 0,
            13 => 0,
            14 => 0,
            15 => 0,
            16 => 0,
            17 => 0,
            18 => 0,
            19 => 0,
            20 => 0,
            21 => 0,
            22 => 0,
            23 => 0,
        ],
    ]);

    expect($cache->getHistoricalAverages())->toBe([
        'count'  => $transactionCount,
        'amount' => $totalAmount,
        'fee'    => $totalFees,
    ]);
    expect($cache->getLargestIdByAmount())->toBe($largestTransaction->hash);

    Event::assertDispatchedTimes(TransactionDetails::class, 1);
});

it('should not trigger event if nothing changed', function (): void {
    Event::fake();

    $this->travelTo(Carbon::parse('2024-04-08 15:22:19'));

    stubNetwork();

    Transaction::factory(2)->validatorRegistration('5c038505a35f9D20435EDafa79A4F8Bbc643BB86')->create([
        'value'     => 0,
        'gas_price' => 9 * 1e8,
    ]);

    Transaction::factory(3)->transfer()->create([
        'value'     => 2000 * 1e8,
        'gas_price' => 10 * 1e8,
    ]);

    Transaction::factory(4)
        ->multiPayment(['0x5c038505a35f9D20435EDafa79A4F8Bbc643BB86'], [BigNumber::new(3000 * 1e8)])
        ->create([
            'value'     => 0,
            'gas_price' => 11 * 1e8,
        ])
        ->each(function (Transaction $transaction) {
            MultiPayment::factory()
                ->create([
                    'to'     => '0x5c038505a35f9D20435EDafa79A4F8Bbc643BB86',
                    'from'   => $transaction->from,
                    'hash'   => $transaction->hash,
                    'amount' => BigNumber::new(3000 * 1e18),
                ]);
        });

    Transaction::factory()
        ->transfer()
        ->create([
            'value'     => 9000 * 1e8,
            'gas_price' => 10 * 1e8,
        ]);

    Artisan::call('explorer:cache-transactions');

    Event::assertDispatchedTimes(TransactionDetails::class, 1);

    Event::fake();

    Artisan::call('explorer:cache-transactions');

    Event::assertDispatchedTimes(TransactionDetails::class, 0);
});

it('should trigger event if largest transaction has changed', function (): void {
    Event::fake();

    $this->travelTo(Carbon::parse('2024-04-08 15:22:19'));

    stubNetwork();

    $cache = new TransactionCache();

    Transaction::factory(2)->validatorRegistration('5c038505a35f9D20435EDafa79A4F8Bbc643BB86')->create([
        'value'     => 0,
        'gas_price' => 9 * 1e8,
    ]);

    Transaction::factory(3)->transfer()->create([
        'value'     => 2000 * 1e8,
        'gas_price' => 10 * 1e8,
    ]);

    Transaction::factory(4)
        ->multiPayment(['0x5c038505a35f9D20435EDafa79A4F8Bbc643BB86'], [BigNumber::new(3000 * 1e8)])
        ->create([
            'value'     => 0,
            'gas_price' => 11 * 1e8,
        ])
        ->each(function (Transaction $transaction) {
            MultiPayment::factory()
                ->create([
                    'to'     => '0x5c038505a35f9D20435EDafa79A4F8Bbc643BB86',
                    'from'   => $transaction->from,
                    'hash'   => $transaction->hash,
                    'amount' => BigNumber::new(3000 * 1e18),
                ]);
        });

    $largest = Transaction::factory()
        ->transfer()
        ->create([
            'value'     => 9000 * 1e8,
            'gas_price' => 10 * 1e8,
        ]);

    Artisan::call('explorer:cache-transactions');

    expect($cache->getLargestIdByAmount())->toBe($largest->hash);

    Event::assertDispatchedTimes(TransactionDetails::class, 1);

    Event::fake();

    Transaction::factory()
        ->transfer()
        ->create([
            'value'     => 10000 * 1e8,
            'gas_price' => 10 * 1e8,
        ]);

    Artisan::call('explorer:cache-transactions');

    Event::assertDispatchedTimes(TransactionDetails::class, 1);
});

it('should cache the all time chart per month', function (): void {
    Event::fake();

    $this->travelTo(Carbon::parse('2024-04-08 15:22:19'));

    stubNetwork();

    Transaction::factory(2)->transfer()->create([
        'timestamp' => Carbon::parse('2024-02-29 23:59:59', 'UTC')->getTimestampMs(),
    ]);

    Transaction::factory(3)->transfer()->create([
        'timestamp' => Carbon::parse('2024-03-01 00:00:00', 'UTC')->getTimestampMs(),
    ]);

    Artisan::call('explorer:cache-transactions');

    $chart = (new TransactionCache())->getHistorical(StatsPeriods::ALL);

    $datasets = array_combine($chart['labels'], $chart['datasets']);

    expect($datasets['2024-02'])->toBe(2);
    expect($datasets['2024-03'])->toBe(3);
});

it('should not divide by zero on the day of the network epoch', function (): void {
    Event::fake();

    $this->travelTo(Carbon::parse('2024-04-08 15:22:19'));

    $networkStub = new NetworkStub(true, Carbon::now()->subHour());

    app()->singleton(NetworkContract::class, fn () => $networkStub);

    Network::swap($networkStub);

    Transaction::factory(3)->transfer()->create([
        'value'     => 10 * 1e18,
        'gas_price' => 10,
        'gas_used'  => 21000,
    ]);

    Artisan::call('explorer:cache-transactions');

    expect((new TransactionCache())->getHistoricalAverages())->toBe([
        'count'  => 3,
        'amount' => 30,
        'fee'    => (float) (3 * 10 * 21000) / 1e18,
    ]);
});

it('should cache zero averages without transactions', function (): void {
    Event::fake();

    stubNetwork();

    Artisan::call('explorer:cache-transactions');

    expect((new TransactionCache())->getHistoricalAverages())->toBe([
        'count'  => 0,
        'amount' => 0,
        'fee'    => 0,
    ]);
});
