<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\StoreTermsAcceptance;
use App\Models\StoreTermsVersion;
use Illuminate\Http\Request;

class StoreTermsController extends Controller
{
    public function show(Request $request)
    {
        $terms = StoreTermsVersion::requiredForExisting();
        if (! $terms || $terms->acceptedBy($request->user()->id) || ! $request->user()->isSeller()) {
            return redirect()->route('dashboard');
        }

        return view('storefront.terms', compact('terms'));
    }

    public function accept(Request $request)
    {
        $request->validate(['version_id' => ['required', 'integer'], 'accept_terms' => ['accepted']]);
        $terms = StoreTermsVersion::requiredForExisting();
        abort_unless($request->user()->isSeller() && $terms && $terms->id === $request->integer('version_id'), 409);
        StoreTermsAcceptance::firstOrCreate(
            ['user_id' => $request->user()->id, 'store_terms_version_id' => $terms->id],
            ['accepted_at' => now()],
        );

        return redirect()->route('dashboard')->with('status', 'پذیرش قوانین ثبت شد.');
    }
}
