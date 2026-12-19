<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StoreTermsAcceptance;
use App\Models\StoreTermsVersion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StoreTermsController extends Controller
{
    public function index()
    {
        return view('admin.store-terms.index', [
            'versions' => StoreTermsVersion::query()->orderByDesc('version')->get(),
            'draft' => StoreTermsVersion::query()->whereNull('published_at')->orderByDesc('version')->first(),
            'current' => StoreTermsVersion::current(),
            'acceptances' => StoreTermsAcceptance::query()->with(['user', 'version'])->orderByDesc('accepted_at')->paginate(30),
        ]);
    }

    public function saveDraft(Request $request)
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:255'], 'body' => ['required', 'string', 'max:60000'], 'reaccept_required' => ['required', 'boolean']]);
        DB::transaction(function () use ($data, $request): void {
            $latest = StoreTermsVersion::query()->orderByDesc('version')->lockForUpdate()->first();
            $draft = StoreTermsVersion::query()->whereNull('published_at')->orderByDesc('version')->first();
            if ($draft) {
                $draft->update($data);
            } else {
                StoreTermsVersion::create($data + ['version' => ($latest?->version ?? 0) + 1, 'created_by' => $request->user()->id]);
            }
        });

        return back()->with('status', 'پیش‌نویس ذخیره شد.');
    }

    public function publish(Request $request)
    {
        $request->validate(['confirm' => ['accepted'], 'version_id' => ['required', 'integer']]);
        DB::transaction(function () use ($request): void {
            $draft = StoreTermsVersion::query()->whereNull('published_at')->lockForUpdate()->findOrFail($request->integer('version_id'));
            $draft->update(['published_at' => now()]);
        });

        return back()->with('status', 'نسخه قوانین منتشر شد.');
    }
}
