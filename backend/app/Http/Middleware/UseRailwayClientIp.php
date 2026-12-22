<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Railway's edge puts the visitor's address in X-Real-Ip and reaches the app
 * from its private network. Without this, $request->ip() is one of Railway's
 * own addresses, so per-IP rate limits would lump unrelated visitors together
 * (or split one visitor across proxies).
 *
 * Only a request that really comes from a private/internal address (the
 * proxy) may set the client IP this way; anything else keeps its own address.
 * Runs before TrustProxies, which then reads the rewritten X-Forwarded-For.
 */
class UseRailwayClientIp
{
    private const PRIVATE_RANGES = ['10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '127.0.0.0/8', 'fc00::/7', '::1/128', '100.64.0.0/10'];

    public function handle(Request $request, Closure $next): Response
    {
        $peer = (string) $request->server('REMOTE_ADDR');
        $real = trim((string) $request->headers->get('X-Real-Ip'));

        if ($real !== '' && filter_var($real, FILTER_VALIDATE_IP) && IpUtils::checkIp($peer, self::PRIVATE_RANGES)) {
            $request->headers->set('X-Forwarded-For', $real);
        }

        return $next($request);
    }
}
