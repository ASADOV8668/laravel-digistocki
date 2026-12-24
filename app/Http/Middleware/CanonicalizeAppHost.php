<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CanonicalizeAppHost
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! app()->environment('production')) {
            return $next($request);
        }

        $appUrl = (string) config('app.url');
        $canonicalHost = parse_url($appUrl, PHP_URL_HOST);
        $requestHost = strtolower($request->getHost());

        if (! is_string($canonicalHost) || $canonicalHost === '') {
            return $next($request);
        }

        $canonicalHost = strtolower($canonicalHost);
        $wwwHost = str_starts_with($canonicalHost, 'www.')
            ? substr($canonicalHost, 4)
            : 'www.'.$canonicalHost;

        if ($requestHost !== $canonicalHost && $requestHost !== $wwwHost) {
            return $next($request);
        }

        if ($requestHost === $canonicalHost) {
            return $next($request);
        }

        $scheme = parse_url($appUrl, PHP_URL_SCHEME) ?: $request->getScheme();
        $port = parse_url($appUrl, PHP_URL_PORT);
        $authority = $canonicalHost.($port ? ':'.$port : '');

        return redirect()->away($scheme.'://'.$authority.$request->getRequestUri());
    }
}
