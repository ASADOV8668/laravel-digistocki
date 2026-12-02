<?php

namespace Tests\Unit;

use App\Models\SellerStore;
use App\Models\StoreWallet;
use App\Services\StoreWalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class StoreWalletServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_credit_and_debit_keep_a_traceable_balance(): void
    {
        $store = SellerStore::create([
            'user_id' => \App\Models\User::factory()->create()->id,
            'slug' => 'wallet-store',
            'name' => 'Wallet Store',
        ]);
        $service = app(StoreWalletService::class);

        $credit = $service->credit($store, 100000, 'manual_credit', 'Initial credit');
        $debit = $service->debit($store, 25000, 'package_purchase', 'Package purchase');

        $this->assertSame(0, $credit->balance_before_toman);
        $this->assertSame(100000, $credit->balance_after_toman);
        $this->assertSame(100000, $debit->balance_before_toman);
        $this->assertSame(75000, $debit->balance_after_toman);
        $this->assertSame(75000, StoreWallet::query()->firstOrFail()->balance_toman);
    }

    public function test_debit_cannot_overdraw_wallet(): void
    {
        $store = SellerStore::create([
            'user_id' => \App\Models\User::factory()->create()->id,
            'slug' => 'wallet-store-2',
            'name' => 'Wallet Store 2',
        ]);
        $this->expectException(RuntimeException::class);

        app(StoreWalletService::class)->debit($store, 1, 'package_purchase');
    }
}
