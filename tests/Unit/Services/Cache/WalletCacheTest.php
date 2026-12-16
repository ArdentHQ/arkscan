<?php

declare(strict_types=1);

use App\Models\Wallet;
use App\Services\Cache\WalletCache;
use Illuminate\Support\Facades\Cache;

beforeEach(fn () => $this->subject = new WalletCache());

it('should get and set the known wallets', function () {
    expect($this->subject->getKnown())->toBeArray();

    $this->subject->setKnown(fn () => [1, 2, 3]);

    expect($this->subject->getKnown())->toBeArray();
});

it('should get and set the last block', function () {
    expect($this->subject->getLastBlock('address'))->toBeArray();

    $this->subject->setLastBlock('address', [1, 2, 3]);

    expect($this->subject->getLastBlock('address'))->toBeArray();
});

it('should get and set the performance', function () {
    expect($this->subject->getPerformance('address'))->toBeArray();

    $this->subject->setPerformance('address', [1, 2, 3]);

    expect($this->subject->getPerformance('address'))->toBeArray();
});

it('should get and set the productivity', function () {
    expect($this->subject->getProductivity('address'))->toBe(-1.0);

    $this->subject->setProductivity('address', 10);

    expect($this->subject->getProductivity('address'))->toBe(10.0);
});

it('should get and set the resignation id', function () {
    expect($this->subject->getResignationId('address'))->toBeNull();

    $this->subject->setResignationId('address', 'id');

    expect($this->subject->getResignationId('address'))->toBeString();
});

it('should get and set the vote', function () {
    expect($this->subject->getVote('address'))->toBeNull();

    $this->subject->setVote('address', Wallet::factory()->create());

    expect($this->subject->getVote('address'))->toBeInstanceOf(Wallet::class);
});

it('should get and set the username by address', function () {
    expect($this->subject->getWalletNameByAddress('address'))->toBeNull();

    $this->subject->setWalletNameByAddress('address', 'username');

    expect($this->subject->getWalletNameByAddress('address'))->toBeString();
});

it('should get and set the whitelisted tokens', function () {
    expect($this->subject->getWhitelistedTokens())->toBe([]);

    $this->subject->setWhitelistedTokens(fn () => ['0xaaa', '0xbbb']);

    expect($this->subject->getWhitelistedTokens())->toBe(['0xaaa', '0xbbb']);
});

it('should force refresh whitelisted tokens', function () {
    $this->subject->setWhitelistedTokens(fn () => ['0xold']);

    expect($this->subject->getWhitelistedTokens())->toBe(['0xold']);

    $this->subject->setWhitelistedTokens(fn () => ['0xnew'], true);

    expect($this->subject->getWhitelistedTokens())->toBe(['0xnew']);
});

it('should get and set the missed blocks by address', function () {
    expect($this->subject->getMissedBlocks('address'))->toBe(0);

    $this->subject->setMissedBlocks('address', 1);

    expect($this->subject->getMissedBlocks('address'))->toBe(1);
});

it('should keep the read values for the rest of the request', function () {
    $wallet = Wallet::factory()->create();

    $this->subject->setKnown(fn () => [['address' => 'known']]);
    $this->subject->setTokens(collect(['token' => 'value']));
    $this->subject->setValidator('address', $wallet);
    $this->subject->setWalletNameByAddress('address', 'name');

    expect($this->subject->getKnown())->toBe([['address' => 'known']]);
    expect($this->subject->getTokens()->all())->toBe(['token' => 'value']);
    expect($this->subject->getValidator('address')->address)->toBe($wallet->address);
    expect($this->subject->getWalletNameByAddress('address'))->toBe('name');
    expect($this->subject->getWalletNameByAddress('other'))->toBeNull();

    Cache::flush();
    Cache::tags('wallet')->put(md5('name_by_address/other'), 'other name');

    expect($this->subject->getKnown())->toBe([['address' => 'known']]);
    expect($this->subject->getTokens()->all())->toBe(['token' => 'value']);
    expect($this->subject->getValidator('address')->address)->toBe($wallet->address);
    expect($this->subject->getWalletNameByAddress('address'))->toBe('name');
    expect($this->subject->getWalletNameByAddress('other'))->toBeNull();

    app()->forgetScopedInstances();

    expect($this->subject->getKnown())->toBe([]);
    expect($this->subject->getTokens()->all())->toBe([]);
    expect($this->subject->getValidator('address'))->toBeNull();
    expect($this->subject->getWalletNameByAddress('address'))->toBeNull();
    expect($this->subject->getWalletNameByAddress('other'))->toBe('other name');
});

it('should return the new values after setting them in the same request', function () {
    $first  = Wallet::factory()->create();
    $second = Wallet::factory()->create();

    expect($this->subject->getKnown())->toBe([]);
    expect($this->subject->getTokens()->all())->toBe([]);
    expect($this->subject->getValidator('address'))->toBeNull();
    expect($this->subject->getWalletNameByAddress('address'))->toBeNull();

    $this->subject->setKnown(fn () => [['address' => 'known']]);
    $this->subject->setTokens(collect(['token' => 'value']));
    $this->subject->setValidator('address', $first);
    $this->subject->setWalletNameByAddress('address', 'name');

    expect($this->subject->getKnown())->toBe([['address' => 'known']]);
    expect($this->subject->getTokens()->all())->toBe(['token' => 'value']);
    expect($this->subject->getValidator('address')->address)->toBe($first->address);
    expect($this->subject->getWalletNameByAddress('address'))->toBe('name');

    $this->subject->setKnown(fn () => [['address' => 'forced']], force: true);
    $this->subject->setValidator('address', $second);
    $this->subject->forgetWalletNameByAddress('address');

    expect($this->subject->getKnown())->toBe([['address' => 'forced']]);
    expect($this->subject->getValidator('address')->address)->toBe($second->address);
    expect($this->subject->getWalletNameByAddress('address'))->toBeNull();
});
