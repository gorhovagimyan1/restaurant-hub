<?php

namespace App\Providers;

use App\Enums\Role;
use App\Exceptions\BillingUnavailable;
use App\Models\PersonalAccessToken;
use App\Services\Billing\ManualGateway;
use App\Services\Billing\PaymentGateway;
use App\Services\Billing\SandboxGateway;
use App\Services\Billing\StripeGateway;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\Sanctum;
use Stripe\StripeClient;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Payment gateways this application knows how to build, keyed by the value
     * of `billing.gateway`. Add a provider here and switch the config — no
     * caller ever names a gateway directly.
     *
     * @var array<string, callable>
     */
    private const GATEWAYS = [
        'manual' => [self::class, 'makeManualGateway'],
        'stripe' => [self::class, 'makeStripeGateway'],
        // Local development only; refuses to run elsewhere.
        'sandbox' => [self::class, 'makeSandboxGateway'],
    ];

    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(PaymentGateway::class, function () {
            $name = (string) config('billing.gateway', 'manual');

            $factory = self::GATEWAYS[$name] ?? null;

            if ($factory === null) {
                throw BillingUnavailable::unknownGateway($name, array_keys(self::GATEWAYS));
            }

            return $factory();
        });
    }

    private static function makeManualGateway(): ManualGateway
    {
        return new ManualGateway(config('billing.manual_instructions'));
    }

    private static function makeSandboxGateway(): SandboxGateway
    {
        return new SandboxGateway(
            rtrim((string) config('billing.frontend_url'), '/').'/sandbox-pay',
            (string) app()->environment(),
        );
    }

    private static function makeStripeGateway(): StripeGateway
    {
        $secret = (string) config('billing.stripe.secret');

        // Failing here beats a confusing Stripe error on the first checkout.
        if ($secret === '') {
            throw BillingUnavailable::missingConfiguration(
                'BILLING_GATEWAY is "stripe" but STRIPE_SECRET is not set.',
            );
        }

        return new StripeGateway(
            new StripeClient($secret),
            (string) config('billing.stripe.success_url'),
            (string) config('billing.stripe.cancel_url'),
        );
    }

    /**
     * Bootstrap any application services.
     */
    /**
     * Named limits for the routes anyone can call. Guests at one restaurant
     * often share its Wi-Fi (one IP), so guest limits also key on the table.
     */
    private function configureRateLimits(): void
    {
        // The table's QR token (bound model or still the raw route value).
        $table = function (Request $r): string {
            $qr = $r->route('tableQrCode');

            return is_object($qr) ? (string) $qr->token : (string) $qr;
        };

        // Password guessing: per account and per address.
        RateLimiter::for('login', fn (Request $r) => [
            Limit::perMinute(5)->by('login:'.Str::lower((string) $r->input('email')).'|'.$r->ip()),
            Limit::perMinute(20)->by('login-ip:'.$r->ip()),
        ]);

        // New accounts (each creates a restaurant and may send an email).
        RateLimiter::for('register', fn (Request $r) => [
            Limit::perHour(10)->by('register:'.$r->ip()),
        ]);

        // Reset emails and reset attempts.
        RateLimiter::for('password', fn (Request $r) => [
            Limit::perMinute(3)->by('password:'.Str::lower((string) $r->input('email'))),
            Limit::perMinute(10)->by('password-ip:'.$r->ip()),
        ]);

        // Guests: reading a table (menu, bill, order tracking polls)...
        RateLimiter::for('guest', fn (Request $r) => [
            Limit::perMinute(120)->by('guest:'.$r->ip().'|'.$table($r)),
        ]);

        // ...and doing something at it (order, call the waiter, ask for the bill).
        RateLimiter::for('guest-action', fn (Request $r) => [
            Limit::perMinute(10)->by('guest-action:'.$r->ip().'|'.$table($r)),
            Limit::perMinute(30)->by('guest-action-table:'.$table($r)),
        ]);
    }

    public function boot(): void
    {
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        // Every new password (register, reset, change, invite): at least 8
        // characters with an uppercase and a lowercase letter, a number and a
        // symbol. The SPA shows the same checklist live (PasswordRules.vue).
        Password::defaults(fn () => Password::min(8)->mixedCase()->numbers()->symbols());

        $this->configureRateLimits();

        // Super Admin bypasses all permission checks.
        Gate::before(function ($user, string $ability) {
            return $user->hasRole(Role::SuperAdmin->value) ? true : null;
        });
    }
}
