<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Asked in a loop by docker/start.sh until the database answers.
 *
 * Not `db:show`: that reads table sizes, which makes MySQL save fresh
 * statistics. On 2026-12-25 that one write hung on a slow disk, the release
 * never became healthy and the site went down. This only reads.
 */
class DatabaseReady extends Command
{
    protected $signature = 'app:database-ready';

    protected $description = 'Exit 0 once the database accepts queries (never writes)';

    public function handle(): int
    {
        try {
            DB::select('select 1');
        } catch (\Throwable) {
            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
