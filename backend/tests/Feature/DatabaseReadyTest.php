<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseReadyTest extends TestCase
{
    public function test_it_only_asks_a_trivial_question(): void
    {
        DB::enableQueryLog();

        $this->artisan('app:database-ready')->assertExitCode(0);

        $this->assertSame(['select 1'], array_column(DB::getQueryLog(), 'query'));
    }

    public function test_it_fails_quietly_while_the_database_is_unreachable(): void
    {
        config([
            'database.connections.unreachable' => [
                ...config('database.connections.mysql'), 'url' => null, 'host' => '127.0.0.1', 'port' => 1,
            ],
            'database.default' => 'unreachable',
        ]);

        $this->artisan('app:database-ready')->assertExitCode(1);
    }
}
