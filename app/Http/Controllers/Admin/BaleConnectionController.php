<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\BaleBot;
use App\Support\MobileNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class BaleConnectionController extends Controller
{
    public function show(Request $request, BaleBot $bot)
    {
        abort_unless($bot->enabled(), 404);

        $connection = DB::table('bale_admin_connections')->where('user_id', $request->user()->id)->first();
        $eligible = $bot->allowsAdmin($request->user());

        return view('admin.bale', [
            'connected' => $connection !== null,
            'verified' => $eligible && $connection?->verified_at !== null
                && $bot->senderForAdmin($request->user()) === $connection->bale_user_id,
            'eligible' => $eligible,
        ]);
    }

    public function store(Request $request, BaleBot $bot)
    {
        abort_unless($bot->enabled(), 404);
        abort_unless($bot->allowsAdmin($request->user()), 403);
        $validated = $request->validate([
            'code' => ['required', 'string', 'regex:/\A[a-f0-9]{32}\z/i'],
            'mobile' => ['required', 'string', 'max:30'],
            'password' => ['required', 'string', 'max:4096'],
        ]);
        $hash = hash('sha256', strtolower($validated['code']));

        DB::transaction(function () use ($request, $hash, $bot, $validated) {
            $user = User::query()->lockForUpdate()->find($request->user()->id);
            $sender = $bot->senderForAdmin($user);
            abort_unless($sender !== null, 403);
            if (MobileNumber::normalize($validated['mobile']) !== MobileNumber::normalize($user->mobile)
                || ! Hash::check($validated['password'], $user->getAuthPassword())) {
                throw ValidationException::withMessages(['mobile' => 'شماره موبایل یا رمز عبور پنل صحیح نیست.']);
            }

            $connections = DB::table('bale_admin_connections');
            if ((clone $connections)->where('user_id', $user->id)->exists()) {
                throw ValidationException::withMessages(['code' => 'ابتدا اتصال فعلی را قطع کنید.']);
            }

            $linked = $connections->where('bale_user_id', $sender)
                ->where('code_hash', $hash)->whereNull('user_id')
                ->where('code_expires_at', '>', now())
                ->update(['user_id' => $user->id, 'code_hash' => null, 'code_expires_at' => null, 'verified_at' => now()]);

            if ($linked !== 1) {
                throw ValidationException::withMessages(['code' => 'کد معتبر نیست یا منقضی شده است. در ربات /start را بفرستید.']);
            }
        });

        return back()->with('status', 'حساب بله متصل شد. در ربات /start را بفرستید.');
    }

    public function destroy(Request $request)
    {
        DB::transaction(function () use ($request) {
            User::query()->lockForUpdate()->find($request->user()->id);
            DB::table('bale_admin_connections')->where('user_id', $request->user()->id)->delete();
        });

        return back()->with('status', 'اتصال حساب بله قطع شد.');
    }
}
