<?php

declare(strict_types=1);

use App\Models\Configuration;
use App\Models\State;
use App\Services\BigNumber;
use App\Services\Blockchain\Network;
use ArkEcosystem\Crypto\Networks\Mainnet;
use ArkEcosystem\Crypto\Networks\Testnet;
use BitWasp\Bitcoin\Network\Network as Bitwasp;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use function Tests\fakeKnownWallets;

it('should have all required properties', function (array $config) {
    fakeKnownWallets();

    $nethash = config('arkscan.networks.production.nethash');
    if ($config['alias'] === 'devnet') {
        $nethash = config('arkscan.networks.development.nethash');
    }

    $config['nethash'] = $nethash;

    $subject = new Network($config);

    expect($subject->name())->toBe($config['name']);
    expect($subject->alias())->toBe($config['alias']);
    expect($subject->api())->toBe($config['api']);
    expect($subject->explorerTitle())->toBe(config('app.name'));
    expect($subject->mainnetExplorerUrl())->toBe($config['mainnetExplorerUrl']);
    expect($subject->testnetExplorerUrl())->toBe($config['testnetExplorerUrl']);
    expect($subject->legacyExplorerUrl())->toBe($config['legacyExplorerUrl']);
    expect($subject->currency())->toBe($config['currency']);
    expect($subject->currencySymbol())->toBe($config['currencySymbol']);
    expect($subject->confirmations())->toBe($config['confirmations']);
    expect($subject->knownWallets())->toBeArray();
    expect($subject->whitelistedTokensUrl())->toBe($config['whitelistedTokens'] ?? null);
    expect($subject->knownContracts())->toBeArray();
    expect($subject->canBeExchanged())->toBe($config['canBeExchanged']);
    expect($subject->epoch())->toBeInstanceOf(Carbon::class);
    expect($subject->validatorCount())->toBe($config['validatorCountFallback']);
    expect($subject->blockTime())->toBe($config['blockTime']);
    expect($subject->blockReward())->toBe($config['blockReward']);
    expect($subject->config())->toBeInstanceOf(Bitwasp::class);
    expect($subject->nethash())->toBe($config['nethash']);
})->with([
    [[
        'name'                   => 'ARK Public Network',
        'alias'                  => 'mainnet',
        'currency'               => 'ARK',
        'api'                    => 'https://wallets.ark.io/api',
        'currencySymbol'         => 'Ѧ',
        'confirmations'          => 51,
        'knownWallets'           => 'https://raw.githubusercontent.com/ArkEcosystem/common/master/mainnet/known-wallets-extended.json',
        'canBeExchanged'         => true,
        'epoch'                  => Mainnet::new()->epoch(),
        'validatorCountFallback' => 47,
        'blockTime'              => 8,
        'blockReward'            => 2,
        'base58Prefix'           => 23,
        'mainnetExplorerUrl'     => 'https://mainnet.ark.io/',
        'testnetExplorerUrl'     => 'https://testnet.ark.io/',
        'legacyExplorerUrl'      => 'https://legacy.ark.io/',
        'contract_addresses'     => [],
    ]],
    [[
        'name'                   => 'ARK Development Network',
        'alias'                  => 'devnet',
        'api'                    => 'https://dwallets.ark.io/api',
        'currency'               => 'DARK',
        'currencySymbol'         => 'DѦ',
        'confirmations'          => 51,
        'canBeExchanged'         => false,
        'epoch'                  => Testnet::new()->epoch(),
        'validatorCountFallback' => 47,
        'blockTime'              => 8,
        'blockReward'            => 2,
        'base58Prefix'           => 30,
        'mainnetExplorerUrl'     => 'https://mainnet.dark.io/',
        'testnetExplorerUrl'     => 'https://testnet.dark.io/',
        'legacyExplorerUrl'      => 'https://legacy.dark.io/',
        'contract_addresses'     => [],
    ]],
]);

it('should take the validator count from the network configuration', function () {
    Configuration::factory()->roundValidators(51)->create();

    $subject = new Network(['validatorCountFallback' => 47]);

    expect($subject->validatorCount())->toBe(51);
});

it('should fall back to the configured validator count if the network has none', function (array $attributes) {
    Configuration::factory()->create($attributes);

    $subject = new Network(['validatorCountFallback' => 47]);

    expect($subject->validatorCount())->toBe(47);
})->with([
    'no milestones'   => [['active_milestones' => []]],
    'zero validators' => [['active_milestones' => ['roundValidators' => 0]]],
]);

it('should fall back to the configured validator count if there is no network configuration', function () {
    $subject = new Network(['validatorCountFallback' => 47]);

    expect($subject->validatorCount())->toBe(47);
});

it('should cache the validator count', function () {
    $configuration = Configuration::factory()->roundValidators(51)->create();

    $subject = new Network(['validatorCountFallback' => 47]);

    expect($subject->validatorCount())->toBe(51);

    $configuration->update(['active_milestones' => ['roundValidators' => 25]]);

    expect($subject->validatorCount())->toBe(51);
});

it('should cast a cached string validator count to an integer', function () {
    Cache::put('network:validator_count', '51');

    $subject = new Network(['validatorCountFallback' => 47]);

    expect($subject->validatorCount())->toBe(51);
});

it('should return supply from first state', function () {
    State::factory()->create(['supply' => BigNumber::new(123 * 1e18)]);

    $subject = new Network([]);

    expect($subject->supply())->toBeInstanceOf(BigNumber::class);

    expect($subject->supply()->__toString())->toBe('123000000000000000000');
});

it('should return 0 as supply if no state', function () {
    $subject = new Network([]);

    expect($subject->supply())->toBeInstanceOf(BigNumber::class);

    expect($subject->supply()->toInt())->toBe(0);
});

it('should return network data as an array', function (array $config) {
    fakeKnownWallets();

    $nethash = config('arkscan.networks.production.nethash');
    if ($config['alias'] === 'devnet') {
        $nethash = config('arkscan.networks.development.nethash');
    }

    $config['nethash'] = $nethash;

    $subject = new Network($config);

    expect($subject->toArray())->toEqual($config);
})->with([
    [[
        'name'                => 'ARK Public Network',
        'alias'               => 'mainnet',
        'currency'            => 'ARK',
        'api'                 => 'https://wallets.ark.io/api',
        'currencySymbol'      => 'Ѧ',
        'confirmations'       => 51,
        'knownWallets'        => 'https://raw.githubusercontent.com/ArkEcosystem/common/master/mainnet/known-wallets-extended.json',
        'canBeExchanged'      => true,
        'epoch'               => Mainnet::new()->epoch(),
        'blockTime'           => 8,
        'blockReward'         => 2,
        'base58Prefix'        => 23,
        'mainnetExplorerUrl'  => 'https://mainnet.ark.io/',
        'testnetExplorerUrl'  => 'https://testnet.ark.io/',
        'legacyExplorerUrl'   => 'https://legacy.ark.io/',
        'contract_addresses'  => [],
    ]],
    [[
        'name'                => 'ARK Development Network',
        'alias'               => 'devnet',
        'api'                 => 'https://dwallets.ark.io/api',
        'currency'            => 'DARK',
        'currencySymbol'      => 'DѦ',
        'confirmations'       => 51,
        'canBeExchanged'      => false,
        'epoch'               => Testnet::new()->epoch(),
        'blockTime'           => 8,
        'blockReward'         => 2,
        'base58Prefix'        => 30,
        'mainnetExplorerUrl'  => 'https://mainnet.dark.io/',
        'testnetExplorerUrl'  => 'https://testnet.dark.io/',
        'legacyExplorerUrl'   => 'https://legacy.dark.io/',
        'contract_addresses'  => [],
    ]],
]);

it('should return contract method from config', function () {
    $config = [
        'contract_methods' => [
            'transfer' => 'transfer(address,uint256)',
            'approve'  => 'approve(address,uint256)',
        ],
    ];

    $subject = new Network($config);

    expect($subject->contractMethod('transfer', 'default'))->toBe('transfer(address,uint256)');
    expect($subject->contractMethod('approve', 'default'))->toBe('approve(address,uint256)');
});

it('should return default contract method if not found', function () {
    $config = [
        'contract_methods' => [
            'transfer' => 'transfer(address,uint256)',
        ],
    ];

    $subject = new Network($config);

    expect($subject->contractMethod('nonexistent', 'fallback'))->toBe('fallback');
});

it('should return known contract by name', function () {
    $config = [
        'contract_addresses' => [
            'USDX' => '0x123abc',
            'BTC'  => '0x456def',
        ],
    ];

    $subject = new Network($config);

    expect($subject->knownContract('USDX'))->toBe('0x123abc');
    expect($subject->knownContract('BTC'))->toBe('0x456def');
    expect($subject->knownContract('unknown'))->toBeNull();
});
