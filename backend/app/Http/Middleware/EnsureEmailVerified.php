<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps accounts that haven't confirmed their email out of the dashboard and
 * admin area, when verification is switched on (auth.verification.required).
 * Answers 403 with `errors.code = email_unverified`, which the SPA turns into
 * a redirect to its "check your inbox" screen.
 */
class EnsureEmailVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! config('auth.verification.required') || $user === null || $user->hasVerifiedEmail()) {
            return $next($request);
        }

        return response()->json([
            'success' => false,
            'message' => __('Please confirm your email address to continue.'),
            'errors' => ['code' => 'email_unverified'],
        ], Response::HTTP_FORBIDDEN);
    }
}
