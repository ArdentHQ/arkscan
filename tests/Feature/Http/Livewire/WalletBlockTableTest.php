<?php

declare(strict_types=1);

use App\Facades\Network;
use App\Http\Livewire\WalletBlockTable;
use App\Models\Block;
use App\Models\Wallet;
use App\Services\NumberFormatter;
use App\ViewModels\ViewModelFactory;
use Livewire\Livewire;
use function Tests\fakeArkPricing;

beforeEach(function () {
    fakeArkPricing();

    $this->subject = Wallet::factory()->create();
});

it('should list all blocks for the given public key', function () {
    $blocks = Block::factory(10)->create([
        'generator_public_key' => $this->subject->public_key,
    ]);

    $component = Livewire::test(WalletBlockTable::class, [ViewModelFactory::make($this->subject)])
        ->call('setIsReady');

    foreach (ViewModelFactory::collection($blocks) as $block) {
        $component->assertSee($block->id());
        $component->assertSee($block->timestamp());
        $component->assertSee(NumberFormatter::number($block->height()));
        $component->assertSee(NumberFormatter::number($block->transactionCount()));
        $component->assertSeeInOrder([
            Network::currency(),
            number_format($block->amount()),
        ]);
        $component->assertSeeInOrder([
            Network::currency(),
            number_format($block->totalReward()),
        ]);
        $component->assertSeeInOrder([
            Network::currency(),
            $block->totalRewardFiat(),
        ]);
    }
});

it('should show no data if not ready', function () {
    $block = Block::factory()->create([
        'generator_public_key' => $this->subject->public_key,
    ]);

    Livewire::test(WalletBlockTable::class, [ViewModelFactory::make($this->subject)])
        ->assertDontSee($block->id)
        ->call('setIsReady')
        ->assertSee($block->id);
});

it('should use the produced blocks attribute as total', function () {
    $wallet             = Wallet::factory()->activeDelegate()->create();
    $wallet->attributes = [
        ...$wallet->attributes,
        'delegate' => [
            ...$wallet->attributes['delegate'],
            'producedBlocks' => 1234,
        ],
    ];
    $wallet->save();

    Block::factory(3)->create([
        'generator_public_key' => $wallet->public_key,
    ]);

    $component = Livewire::test(WalletBlockTable::class, [ViewModelFactory::make($wallet)])
        ->call('setIsReady');

    expect($component->instance()->blocks->total())->toBe(1234);
    expect($component->instance()->blocks->count())->toBe(3);
});

it('should show no results message if wallet has no produced blocks', function () {
    $wallet = Wallet::factory()->create([
        'attributes' => [],
    ]);

    Livewire::test(WalletBlockTable::class, [ViewModelFactory::make($wallet)])
        ->call('setIsReady')
        ->assertSee(trans('tables.wallet.blocks.no_results'));
});
