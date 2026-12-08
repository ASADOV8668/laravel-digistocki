<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RememberListingView
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($request->query('view') !== null) {
            $response->withCookie(cookie(
                'listing_view',
                'list',
                60 * 24 * 365,
                '/',
                null,
                $request->isSecure(),
                false,
                false,
                'lax',
            ));
        }

        return $response;
    }
}
