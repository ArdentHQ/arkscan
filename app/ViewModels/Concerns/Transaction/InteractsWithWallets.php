<?php

declare(strict_types=1);

namespace App\ViewModels\Concerns\Transaction;

use App\DTO\MemoryWallet;

trait InteractsWithWallets
{
    private ?MemoryWallet $senderWallet = null;

    private ?MemoryWallet $recipientWallet = null;

    public function sender(): ?MemoryWallet
    {
        return $this->senderWallet ??= MemoryWallet::fromPublicKey($this->transaction->sender_public_key);
    }

    public function recipient(): ?MemoryWallet
    {
        if (is_null($this->transaction->recipient_id)) {
            return $this->sender();
        }

        return $this->recipientWallet ??= MemoryWallet::fromAddress($this->transaction->recipient_id);
    }
}
