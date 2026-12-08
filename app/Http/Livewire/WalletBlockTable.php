<?php

declare(strict_types=1);

namespace App\Http\Livewire;

use App\Facades\Wallets;
use App\Http\Livewire\Abstracts\TabbedTableComponent;
use App\Models\Block;
use App\Models\Scopes\OrderByHeightScope;
use App\ViewModels\ViewModelFactory;
use App\ViewModels\WalletViewModel;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Arr;
use Illuminate\View\View;

/** @property LengthAwarePaginator $blocks */
final class WalletBlockTable extends TabbedTableComponent
{
    public string $publicKey;

    /** @var mixed */
    protected $listeners = [
        'setBlocksReady'  => 'setIsReady',
        'currencyChanged' => '$refresh',
        'reloadBlocks'    => '$refresh',
    ];

    public function mount(WalletViewModel $wallet): void
    {
        /** @var string $publicKey */
        $publicKey = $wallet->publicKey();

        $this->publicKey = $publicKey;
    }

    public function render(): View
    {
        return view('livewire.wallet-block-table', [
            'wallet' => ViewModelFactory::make(Wallets::findByPublicKey($this->publicKey)),
            'blocks' => ViewModelFactory::paginate($this->blocks),
        ]);
    }

    public function getNoResultsMessageProperty(): ?string
    {
        if ($this->blocks->total() === 0) {
            return trans('tables.wallet.blocks.no_results');
        }

        return null;
    }

    public function getBlocksProperty(): LengthAwarePaginator
    {
        if (! $this->isReady) {
            return new LengthAwarePaginator([], 0, $this->perPage);
        }

        $page = $this->getPage();

        // COUNT(*) on blocks for a delegate is slow, so use the total tracked by core instead
        $total = (int) Arr::get(Wallets::findByPublicKey($this->publicKey)->attributes, 'delegate.producedBlocks', 0);

        $blocks = Block::where('generator_public_key', $this->publicKey)
            ->with('transactions:id,block_id,type,type_group,amount,asset')
            ->withScope(OrderByHeightScope::class)
            ->forPage($page, $this->perPage)
            ->get();

        return new LengthAwarePaginator($blocks, $total, $this->perPage, $page, [
            'path'     => Paginator::resolveCurrentPath(),
            'pageName' => 'page',
        ]);
    }
}
