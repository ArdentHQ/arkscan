<?php

declare(strict_types=1);

use App\Console\Commands\CacheValidatorProductivity;
use App\Facades\Network;
use App\Models\ForgingStats;
use App\Models\Wallet;
use App\Services\Cache\WalletCache;
use function Tests\createRoundEntry;

beforeEach(function () {
    $this->wallets = Wallet::factory(Network::validatorCount())->create();
    $this->address = $this->wallets->first()->address;

    createRoundEntry(112168, 112168 * Network::validatorCount(), $this->wallets);
});

function createForgingStat(string $address, int $timestamp, bool $forged): void
{
    ForgingStats::factory()->create([
        'address'       => $address,
        'timestamp'     => $timestamp,
        'forged'        => $forged,
        'missed_height' => $forged ? null : $timestamp,
    ]);
}

it('should cache the productivity for every validator in the current round', function () {
    (new CacheValidatorProductivity())->handle(new WalletCache());

    $this->wallets->each(function (Wallet $wallet) {
        expect((new WalletCache())->getCache()->has(md5("productivity/$wallet->address")))->toBeTrue();
    });
});

it('should cache zero productivity when no forging stats exist', function () {
    (new CacheValidatorProductivity())->handle(new WalletCache());

    expect((new WalletCache())->getMissedBlocks($this->address))->toBe(0)
        ->and((new WalletCache())->getProductivity($this->address))->toBe(0.0);
});

it('should cache missed blocks and mixed productivity values', function () {
    createForgingStat($this->address, 1, true);
    createForgingStat($this->address, 2, true);
    createForgingStat($this->address, 3, true);
    createForgingStat($this->address, 4, false);

    createForgingStat($this->wallets->get(1)->address, 5, false);

    (new CacheValidatorProductivity())->handle(new WalletCache());

    expect((new WalletCache())->getMissedBlocks($this->address))->toBe(1)
        ->and((new WalletCache())->getProductivity($this->address))->toBe(75.0)
        ->and((new WalletCache())->getMissedBlocks($this->wallets->get(1)->address))->toBe(1)
        ->and((new WalletCache())->getProductivity($this->wallets->get(1)->address))->toBe(0.0);
});

it('should ignore validators outside the current round', function () {
    $outside = Wallet::factory()->create()->address;

    createForgingStat($outside, 1, false);

    (new CacheValidatorProductivity())->handle(new WalletCache());

    expect((new WalletCache())->getCache()->has(md5("productivity/$outside")))->toBeFalse();
});

it('should refresh cached productivity when the forging stats change', function () {
    createForgingStat($this->address, 1, true);

    (new CacheValidatorProductivity())->handle(new WalletCache());

    expect((new WalletCache())->getMissedBlocks($this->address))->toBe(0)
        ->and((new WalletCache())->getProductivity($this->address))->toBe(100.0);

    createForgingStat($this->address, 2, false);

    (new CacheValidatorProductivity())->handle(new WalletCache());

    expect((new WalletCache())->getMissedBlocks($this->address))->toBe(1)
        ->and((new WalletCache())->getProductivity($this->address))->toBe(50.0);
});
