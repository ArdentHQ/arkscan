<?php

declare(strict_types=1);

namespace App\DTO;

use App\Services\Cache\WalletCache;
use App\Services\ExchangeRate;

final class Payment
{
    private float $amount;

    private string $address;

    private false|string|null $username = false;

    public function __construct(private int $timestamp, array $payment)
    {
        $this->amount      = $payment['amount'] / 1e8;
        $this->address     = $payment['recipientId'];
    }

    public function amount(): float
    {
        return $this->amount;
    }

    public function amountFiat(): string
    {
        return ExchangeRate::convert($this->amount, $this->timestamp);
    }

    public function address(): string
    {
        return $this->address;
    }

    public function username(): ?string
    {
        if ($this->username === false) {
            $this->username = (new WalletCache())->getUsernameByAddress($this->address);
        }

        return $this->username;
    }

    public function recipient(): self
    {
        return $this;
    }
}
