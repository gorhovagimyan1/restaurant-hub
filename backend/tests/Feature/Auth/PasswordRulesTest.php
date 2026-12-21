<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PasswordRulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function weakPasswords(): array
    {
        return [
            'too short' => ['Ab1!xyz'],
            'no uppercase' => ['secret-pass-1'],
            'no lowercase' => ['SECRET-PASS-1'],
            'no number' => ['Secret-Pass!'],
            'no symbol' => ['SecretPass1'],
        ];
    }

    #[DataProvider('weakPasswords')]
    public function test_registration_rejects_a_weak_password(string $password): void
    {
        $this->postJson('/api/auth/register', [
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'email' => 'ada@example.test',
            'restaurant_name' => "Ada's Bistro",
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    #[DataProvider('weakPasswords')]
    public function test_changing_to_a_weak_password_is_rejected(string $password): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'sanctum');

        $this->putJson('/api/auth/password', [
            'current_password' => 'password',
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_a_password_with_every_kind_of_character_is_accepted(): void
    {
        $this->postJson('/api/auth/register', [
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'email' => 'ada@example.test',
            'restaurant_name' => "Ada's Bistro",
            'password' => 'Secret-Pass-1',
            'password_confirmation' => 'Secret-Pass-1',
        ])->assertCreated();
    }
}
