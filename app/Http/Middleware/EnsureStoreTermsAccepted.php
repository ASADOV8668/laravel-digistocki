<?php

namespace App\Http\Middleware;

use App\Models\StoreTermsVersion;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureStoreTermsAccepted
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || $request->routeIs('admin.*', 'store-terms.*', 'logout') || $user->isAdmin() || ! $user->isSeller()) {
            return $next($request);
        }

        $terms = StoreTermsVersion::requiredForExisting();
        if (! $terms || $terms->acceptedBy($user->id)) {
            return $next($request);
        }

        if ($request->expectsJson() || ! $request->isMethod('GET')) {
            return response('پذیرش نسخه جدید قوانین فروشگاه ضروری است.', 409);
        }

        return redirect()->route('store-terms.show');
    }
}
