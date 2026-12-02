<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Facades\Wallets;
use App\Models\Wallet;
use App\Services\Cache\WalletCache;
use ArkEcosystem\Crypto\Identities\Address;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;

final class CacheMultiSignatureAddresses extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'explorer:cache-multi-signature-addresses';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Cache all multi-signature addresses.';

    public function handle(WalletCache $cache): void
    {
        Wallets::allWithMultiSignature()
            ->cursor()
            ->each(function ($wallet) use ($cache): void {
                /** @var Wallet $wallet */
                $min        = Arr::get($wallet->attributes, 'multiSignature.min', 0);
                $publicKeys = Arr::get($wallet->attributes, 'multiSignature.publicKeys', []);

                $cache->setMultiSignatureAddress($min, $publicKeys, fn () => Address::fromMultiSignatureAsset($min, $publicKeys));
            });
    }
}
