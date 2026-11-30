<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CanonicalHostMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $configuredUrl = parse_url((string) config('app.url'));
        $host = strtolower($configuredUrl['host'] ?? '');
        $scheme = strtolower($configuredUrl['scheme'] ?? '');

        // Only normalize the www alias of this installation's configured host.
        // Preserve other schools and local development addresses.
        if (
            $host !== '' &&
            ! str_starts_with($host, 'www.') &&
            in_array($scheme, ['http', 'https'], true) &&
            strtolower($request->getHost()) === 'www.'.$host
        ) {
            $port = isset($configuredUrl['port']) ? ':'.$configuredUrl['port'] : '';

            // 308 retains the HTTP method if an old bookmark posts to the alias.
            return redirect()->away($scheme.'://'.$host.$port.$request->getRequestUri(), 308);
        }

        return $next($request);
    }
}
