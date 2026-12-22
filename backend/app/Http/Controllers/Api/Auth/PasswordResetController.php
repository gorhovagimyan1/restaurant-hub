<?php

namespace App\Http\Controllers\Api\Auth;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class PasswordResetController extends Controller
{
    /**
     * Email a password reset link. Always reports success so the endpoint can't
     * be used to probe which emails are registered.
     */
    public function forgot(ForgotPasswordRequest $request): JsonResponse
    {
        Password::sendResetLink($request->only('email'));

        return ApiResponse::success(
            null,
            'If that email is registered, a password reset link has been sent.'
        );
    }

    /**
     * Reset the password using the token from the emailed link.
     */
    public function reset(ResetPasswordRequest $request): JsonResponse
    {
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                // The link reached their inbox, so the address is confirmed
                // (this is also how invited employees set their password).
                if (! $user->hasVerifiedEmail()) {
                    $user->markEmailAsVerified();
                }

                // Invalidate any existing API tokens after a password reset.
                $user->tokens()->delete();

                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PasswordReset) {
            return ApiResponse::validationError(
                // One message whether the address has no account or the link
                // is wrong/expired, so this can't be used to probe for accounts.
                ['email' => [__('This password reset link is invalid or has expired.')]],
                'Unable to reset password.'
            );
        }

        return ApiResponse::success(null, 'Your password has been reset. Please sign in.');
    }
}
