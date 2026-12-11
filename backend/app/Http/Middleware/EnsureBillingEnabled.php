<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hides the billing endpoints (plans, checkout, payment confirmation,
 * provider webhooks) when billing is switched off (BILLING_ENABLED=false).
 */
class EnsureBillingEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('billing.enabled'), 404);

        return $next($request);
    }
}
