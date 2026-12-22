<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        config(['auth.verification.required' => true, 'app.frontend_url' => 'https://spa.test']);
        Notification::fake();
    }

    private function register(string $email = 'ada@example.test'): User
    {
        $this->postJson('/api/auth/register', [
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'email' => $email,
            'restaurant_name' => "Ada's Bistro",
            'password' => 'Super-Secret-1',
            'password_confirmation' => 'Super-Secret-1',
        ])->assertCreated()
            ->assertJsonPath('data.user.email_verified', false)
            ->assertJsonPath('data.user.features.email_verification', true);

        return User::where('email', $email)->firstOrFail();
    }

    private function verificationUrl(User $user, ?string $hash = null, int $minutes = 60): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addMinutes($minutes), [
            'id' => $user->uuid,
            'hash' => $hash ?? sha1($user->email),
        ]);
    }

    public function test_registration_emails_a_confirmation_link(): void
    {
        $user = $this->register();

        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, VerifyEmailNotification::class);
    }

    public function test_unverified_user_can_sign_in_but_not_use_the_dashboard(): void
    {
        $user = $this->register();

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'Super-Secret-1'])
            ->assertOk();

        $this->actingAs($user, 'sanctum');
        $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.email_verified', false);
        $this->getJson('/api/dashboard/restaurant')
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'email_unverified');
    }

    public function test_the_emailed_link_verifies_the_address_and_opens_the_spa(): void
    {
        $user = $this->register();

        $this->get($this->verificationUrl($user))
            ->assertRedirect('https://spa.test/verify-email?status=verified');

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->actingAs($user->fresh(), 'sanctum');
        $this->getJson('/api/dashboard/restaurant')->assertOk();
    }

    public function test_an_expired_or_tampered_link_does_not_verify(): void
    {
        $user = $this->register();

        $expired = $this->verificationUrl($user, minutes: -1);
        $this->get($expired)->assertRedirect('https://spa.test/verify-email?status=expired');

        $this->get($this->verificationUrl($user).'x')
            ->assertRedirect('https://spa.test/verify-email?status=expired');

        $this->get($this->verificationUrl($user, hash: sha1('someone@else.test')))
            ->assertRedirect('https://spa.test/verify-email?status=invalid');

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_the_confirmation_email_can_be_sent_again(): void
    {
        $user = $this->register();
        $this->actingAs($user, 'sanctum');

        $this->postJson('/api/auth/email/verification-notification')->assertOk();

        Notification::assertSentToTimes($user, VerifyEmailNotification::class, 2);
    }

    public function test_changing_the_email_asks_to_confirm_the_new_one(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'sanctum');

        $this->putJson('/api/auth/profile', [
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'email' => 'new-address@example.test',
            'current_password' => 'password',
        ])->assertOk()->assertJsonPath('data.email_verified', false);

        Notification::assertSentTo($user, VerifyEmailNotification::class);
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_resetting_the_password_confirms_the_email(): void
    {
        $user = User::factory()->unverified()->create();
        $token = Password::createToken($user);

        $this->postJson('/api/auth/reset-password', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'Brand-New-Secret-1',
            'password_confirmation' => 'Brand-New-Secret-1',
        ])->assertOk();

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_with_verification_switched_off_nothing_is_sent_or_blocked(): void
    {
        config(['auth.verification.required' => false]);

        $this->postJson('/api/auth/register', [
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'email' => 'ada@example.test',
            'restaurant_name' => "Ada's Bistro",
            'password' => 'Super-Secret-1',
            'password_confirmation' => 'Super-Secret-1',
        ])->assertCreated()->assertJsonPath('data.user.features.email_verification', false);

        $user = User::where('email', 'ada@example.test')->firstOrFail();
        Notification::assertNothingSent();

        $this->actingAs($user, 'sanctum');
        $this->getJson('/api/dashboard/restaurant')->assertOk();
    }
}
