<?php

namespace App\Http\Controllers\Api\Auth;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EmailVerificationController extends Controller
{
    /**
     * The link from the email. The URL signature proves it came from us and
     * hasn't expired; the hash ties it to the address it was sent to, so it
     * stops working if the email has changed since. Always ends in the SPA,
     * which shows the outcome (checked here rather than by the `signed`
     * middleware, which would answer a bare 403 in the browser).
     */
    public function verify(Request $request, string $id, string $hash): RedirectResponse
    {
        if (! $request->hasValidSignature()) {
            return $this->toSpa('expired');
        }

        $user = User::where('uuid', $id)->first();

        if (! $user || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return $this->toSpa('invalid');
        }

        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        return $this->toSpa('verified');
    }

    /**
     * Send the confirmation email again (from the "check your inbox" screen).
     */
    public function resend(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return ApiResponse::success(null, 'Your email address is already verified.');
        }

        try {
            $user->sendEmailVerificationNotification();
        } catch (\Throwable $e) {
            report($e);

            return ApiResponse::error('We could not send the email right now. Please try again in a few minutes.', [], 503);
        }

        return ApiResponse::success(null, 'A new confirmation link has been sent to your email address.');
    }

    private function toSpa(string $status): RedirectResponse
    {
        $frontend = rtrim((string) config('app.frontend_url'), '/');

        return redirect()->away("{$frontend}/verify-email?status={$status}");
    }
}
