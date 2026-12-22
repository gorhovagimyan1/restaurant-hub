<?php

namespace Tests\Feature;

use App\Enums\TableStatus;
use App\Models\Restaurant;
use App\Models\RestaurantSettings;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RateLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_login_is_limited_per_account(): void
    {
        User::factory()->create(['email' => 'owner@example.test']);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', ['email' => 'owner@example.test', 'password' => 'wrong'])
                ->assertStatus(422);
        }

        $this->postJson('/api/auth/login', ['email' => 'owner@example.test', 'password' => 'wrong'])
            ->assertStatus(429)
            ->assertJsonPath('success', false);

        // Another account from the same address is still allowed.
        $this->postJson('/api/auth/login', ['email' => 'someone-else@example.test', 'password' => 'wrong'])
            ->assertStatus(422);
    }

    public function test_forgot_password_is_limited_per_email(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/auth/forgot-password', ['email' => 'victim@example.test'])->assertStatus(200);
        }

        $this->postJson('/api/auth/forgot-password', ['email' => 'victim@example.test'])->assertStatus(429);
    }

    public function test_registration_is_limited_per_address(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/auth/register', [])->assertStatus(422);
        }

        $this->postJson('/api/auth/register', [])->assertStatus(429);
    }

    public function test_guest_actions_at_a_table_are_limited(): void
    {
        $restaurant = Restaurant::factory()->create(['is_active' => true]);
        RestaurantSettings::create([
            'restaurant_id' => $restaurant->id, 'currency' => 'AMD',
            'allow_guest_orders' => true, 'enable_waiter_call' => true, 'enable_bill_request' => true,
        ]);
        $table = $restaurant->tables()->create(['name' => 'T1', 'capacity' => 2, 'status' => TableStatus::Available]);
        $qr = $table->qrCode()->create([]);

        for ($i = 0; $i < 10; $i++) {
            $this->postJson("/api/public/tables/{$qr->token}/session")->assertSuccessful();
        }

        $this->postJson("/api/public/tables/{$qr->token}/session")->assertStatus(429);

        // Reading the table (menu, bill polling) has its own, larger budget.
        $this->getJson("/api/public/tables/{$qr->token}")->assertSuccessful();
    }

    public function test_client_ip_comes_from_railway_only_via_the_private_network(): void
    {
        Route::middleware('api')->get('/api/__test/ip', fn () => response()->json(['ip' => request()->ip()]));

        // From Railway's proxy (private address): the edge's X-Real-Ip wins over
        // anything the visitor put in X-Forwarded-For.
        $this->withServerVariables(['REMOTE_ADDR' => '10.1.2.3'])
            ->withHeaders(['X-Real-Ip' => '5.6.7.8', 'X-Forwarded-For' => '1.1.1.1, 10.1.2.3'])
            ->getJson('/api/__test/ip')
            ->assertJsonPath('ip', '5.6.7.8');

        // From a public address, X-Real-Ip is ignored.
        $this->withServerVariables(['REMOTE_ADDR' => '9.9.9.9'])
            ->withHeaders(['X-Real-Ip' => '5.6.7.8', 'X-Forwarded-For' => ''])
            ->getJson('/api/__test/ip')
            ->assertJsonPath('ip', '9.9.9.9');
    }
}
