<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\WebhookEvents;
use App\Http\Controllers\Concerns\HandlesBlockWebhooks;
use App\Http\Controllers\Concerns\HandlesTransactionWebhooks;
use App\Http\Controllers\Concerns\HandlesWalletWebhooks;

final class WebhooksController
{
    use HandlesBlockWebhooks;
    use HandlesTransactionWebhooks;
    use HandlesWalletWebhooks;

    public function __invoke(): void
    {
        // Webhooks registered with --target are signed without the host, so Core can call a node directly
        // @phpstan-ignore-next-line
        if (! request()->hasValidSignature() && ! request()->hasValidRelativeSignature()) {
            abort(401);
        }

        $event = request()->input('event');

        if ($event === WebhookEvents::BlockApplied->value) {
            $this->handleBlockApplied();

            return;
        }

        if ($event === WebhookEvents::TransactionApplied->value) {
            $this->handleTransactionApplied();

            return;
        }

        if ($event === WebhookEvents::WalletVote->value) {
            $this->handleWalletVotes();

            return;
        }
    }
}
