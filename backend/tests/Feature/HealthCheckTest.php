<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PDOException;
use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_answers_ok_while_the_database_works(): void
    {
        $this->getJson('/api/health')->assertOk()->assertJson(['ok' => true]);
    }

    public function test_it_fails_when_the_database_does(): void
    {
        DB::shouldReceive('select')->once()->andThrow(
            new QueryException('mysql', 'select 1', [], new PDOException('SQLSTATE[HY000] [2002] Connection refused')),
        );

        $this->getJson('/api/health')->assertServerError();
    }
}
