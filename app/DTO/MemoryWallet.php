<?php

declare(strict_types=1);

namespace App\DTO;

use App\Services\Cache\WalletCache;
use App\Services\Identity;

final class MemoryWallet
{
    private false|string|null $username = false;

    private function __construct(public string $address, public ?string $publicKey)
    {
    }

    public static function fromAddress(string $address): self
    {
        return new static($address, null);
    }

    public static function fromPublicKey(string $publicKey): self
    {
        return new static(Identity::address($publicKey), $publicKey);
    }

    public function address(): string
    {
        return $this->address;
    }

    public function publicKey(): ?string
    {
        return $this->publicKey;
    }

    public function username(): ?string
    {
        if ($this->username === false) {
            $this->username = (new WalletCache())->getUsernameByAddress($this->address);
        }

        return $this->username;
    }

    public function isDelegate(): bool
    {
        return ! is_null($this->username());
    }
}
