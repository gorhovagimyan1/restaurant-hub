<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps the staff of a suspended (or closed) restaurant out of its dashboard
 * and live boards. Suspending already signs them out; this also stops any
 * token that is still around. Platform staff are not tenants and pass.
 *
 * Answers 403 with `errors.code = restaurant_suspended`, which the SPA turns
 * into "signed out" plus the message on the login screen.
 */
class EnsureRestaurantActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || $user->hasRole(Role::SuperAdmin->value)) {
            return $next($request);
        }

        $restaurant = $user->restaurants()->first();

        if ($restaurant === null || $restaurant->is_active) {
            return $next($request);
        }

        return response()->json([
            'success' => false,
            'message' => __('This restaurant has been suspended. Please contact support.'),
            'errors' => ['code' => 'restaurant_suspended'],
        ], Response::HTTP_FORBIDDEN);
    }
}
