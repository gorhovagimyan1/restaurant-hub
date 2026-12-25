<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PDOException;
use Tests\TestCase;

/**
 * A slow or unreachable database: fewer writes per request, and one alert
 * instead of hundreds.
 */
class DatabaseOutageTest extends TestCase
{
    use RefreshDatabase;

    private function queryError(string $message): QueryException
    {
        return new QueryException('mysql', 'select 1', [], new PDOException($message));
    }

    public function test_an_unreachable_database_is_reported_once_per_ten_minutes(): void
    {
        $handler = $this->app->make(ExceptionHandler::class);
        $down = 'SQLSTATE[HY000] [2002] Connection refused';

        $this->assertTrue($handler->shouldReport($this->queryError($down)));
        $this->assertFalse($handler->shouldReport($this->queryError($down)));

        $this->travel(11)->minutes();
        $this->assertTrue($handler->shouldReport($this->queryError($down)));
    }

    public function test_other_query_errors_are_always_reported(): void
    {
        $handler = $this->app->make(ExceptionHandler::class);
        $bug = "SQLSTATE[42S22]: Column not found: 1054 Unknown column 'nope'";

        $this->assertTrue($handler->shouldReport($this->queryError($bug)));
        $this->assertTrue($handler->shouldReport($this->queryError($bug)));
    }

    public function test_token_use_is_stamped_at_most_every_five_minutes(): void
    {
        $this->freezeSecond();
        $token = User::factory()->create()->createToken('test');
        $lastUsed = fn () => PersonalAccessToken::sole()->last_used_at;
        $request = function () use ($token): void {
            $this->app['auth']->forgetGuards();
            $this->withToken($token->plainTextToken)->getJson('/api/auth/me')->assertOk();
        };

        $request();
        $first = $lastUsed();
        $this->assertNotNull($first);

        $this->travel(2)->minutes();
        $request();
        $this->assertTrue($first->equalTo($lastUsed()));

        $this->travel(4)->minutes();
        $request();
        $this->assertTrue($lastUsed()->equalTo(now()));
    }

    public function test_other_token_changes_are_still_saved(): void
    {
        $token = User::factory()->create()->createToken('test')->accessToken;
        $token->forceFill(['last_used_at' => now()])->save();

        $token->forceFill(['last_used_at' => now()->addSecond(), 'name' => 'renamed'])->save();

        $this->assertSame('renamed', PersonalAccessToken::sole()->name);
    }
}
