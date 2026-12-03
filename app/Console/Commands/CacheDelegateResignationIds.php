<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Scopes\DelegateResignationScope;
use App\Models\Transaction;
use App\Services\Cache\WalletCache;
use Illuminate\Console\Command;

final class CacheDelegateResignationIds extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'explorer:cache-delegate-resignation-ids';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Cache all transaction IDs for delegate resignations.';

    public function handle(WalletCache $cache): void
    {
        Transaction::query()
            ->select('sender_public_key', 'id')
            ->withScope(DelegateResignationScope::class)
            ->cursor()
            ->each(function ($transaction) use ($cache): void {
                // @phpstan-ignore-next-line
                $cache->setResignationId($transaction->sender_public_key, (string) $transaction->id);
            });
    }
}
