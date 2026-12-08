<?php

declare(strict_types=1);

namespace App\ViewModels\Concerns\Block;

use App\DTO\MemoryWallet;

trait HasDelegate
{
    private ?MemoryWallet $delegateWallet = null;

    public function delegate(): MemoryWallet
    {
        return $this->delegateWallet ??= MemoryWallet::fromPublicKey($this->block->generator_public_key);
    }

    public function address(): string
    {
        return $this->delegate()->address();
    }

    public function username(): string
    {
        return $this->delegate()->username() ?? 'Genesis';
    }
}
