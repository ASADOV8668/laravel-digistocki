<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WalletController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search'));
        $wallets = DB::table('store_wallets')
            ->join('seller_stores', 'seller_stores.id', '=', 'store_wallets.seller_store_id')
            ->when($search !== '', fn ($query) => $query->where('seller_stores.name', 'like', "%{$search}%"))
            ->select('store_wallets.*', 'seller_stores.name as store_name')
            ->orderByDesc('store_wallets.balance_toman')
            ->paginate(25)
            ->withQueryString();

        $summary = [
            'wallets' => DB::table('store_wallets')->count(),
            'balance' => (int) DB::table('store_wallets')->sum('balance_toman'),
            'credits' => (int) DB::table('store_wallet_transactions')->whereIn('type', ['manual_credit', 'refund', 'payment'])->sum('amount_toman'),
            'debits' => (int) DB::table('store_wallet_transactions')->whereIn('type', ['package_purchase', 'advertising_purchase', 'adjustment_debit'])->sum('amount_toman'),
        ];

        return view('admin.finance.wallets', compact('wallets', 'summary', 'search'));
    }

    public function transactions(int $wallet): View
    {
        $walletRecord = DB::table('store_wallets')->join('seller_stores', 'seller_stores.id', '=', 'store_wallets.seller_store_id')->where('store_wallets.id', $wallet)->select('store_wallets.*', 'seller_stores.name as store_name')->first();
        abort_if($walletRecord === null, 404);
        $transactions = DB::table('store_wallet_transactions')->where('store_wallet_id', $wallet)->orderByDesc('id')->paginate(50);
        return view('admin.finance.wallet-transactions', compact('walletRecord', 'transactions'));
    }
}
