<?php

namespace App\Services;

use App\Models\SellerStore;
use App\Models\StoreWallet;
use App\Models\StoreWalletTransaction;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use RuntimeException;

class StoreWalletService
{
    public function __construct(private readonly DatabaseManager $database) {}

    public function credit(
        SellerStore $store,
        int $amountToman,
        string $type,
        ?string $description = null,
        ?Model $source = null,
        ?int $createdBy = null,
    ): StoreWalletTransaction {
        return $this->record($store, $amountToman, $type, $description, $source, $createdBy, false);
    }

    public function debit(
        SellerStore $store,
        int $amountToman,
        string $type,
        ?string $description = null,
        ?Model $source = null,
        ?int $createdBy = null,
    ): StoreWalletTransaction {
        return $this->record($store, $amountToman, $type, $description, $source, $createdBy, true);
    }

    private function record(
        SellerStore $store,
        int $amountToman,
        string $type,
        ?string $description,
        ?Model $source,
        ?int $createdBy,
        bool $debit,
    ): StoreWalletTransaction {
        if ($amountToman <= 0) {
            throw new RuntimeException('Wallet transaction amount must be positive.');
        }

        return $this->database->transaction(function () use ($store, $amountToman, $type, $description, $source, $createdBy, $debit): StoreWalletTransaction {
            $wallet = StoreWallet::query()->firstOrCreate(['seller_store_id' => $store->getKey()], ['balance_toman' => 0]);
            $wallet = StoreWallet::query()->whereKey($wallet->getKey())->lockForUpdate()->firstOrFail();
            $before = (int) $wallet->balance_toman;
            $after = $debit ? $before - $amountToman : $before + $amountToman;

            if ($after < 0) {
                throw new RuntimeException('Insufficient wallet balance.');
            }

            $wallet->forceFill(['balance_toman' => $after])->save();

            return $wallet->transactions()->create([
                'reference' => (string) Str::uuid(),
                'type' => $type,
                'amount_toman' => $amountToman,
                'balance_before_toman' => $before,
                'balance_after_toman' => $after,
                'description' => $description,
                'source_type' => $source?->getMorphClass(),
                'source_id' => $source?->getKey(),
                'created_by' => $createdBy,
            ]);
        });
    }
}
