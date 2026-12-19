<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * When the website server (Nuxt BFF) runs on another host than Laravel (e.g. Cloudflare Workers),
 * proxy headers cannot be trusted by IP range. The BFF instead sends the visitor IP in
 * X-TK-Client-IP together with a shared secret (TK_BFF_SECRET). Only then is that IP used, so rate
 * limits and lockouts see real visitors; anyone else sending the header is ignored.
 */
class TrustBffClientIp
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('ticketkatun.bff_secret');
        $given = (string) $request->headers->get('X-TK-BFF', '');
        $ip = (string) $request->headers->get('X-TK-Client-IP', '');
        $request->headers->remove('X-TK-BFF');
        if ($secret !== '' && $given !== '' && hash_equals($secret, $given) && filter_var($ip, FILTER_VALIDATE_IP)) {
            $request->server->set('REMOTE_ADDR', $ip);
            $request->headers->remove('X-Forwarded-For');
        }

        return $next($request);
    }
}
