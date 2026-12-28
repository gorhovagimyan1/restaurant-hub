<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Loads a backup made by app:backup-database, replacing every table in the
 * current database. Without a path it lists what's available.
 */
class RestoreDatabase extends Command
{
    protected $signature = 'app:restore-database
        {path? : Backup file on the backups disk, or "latest"}
        {--env-dir= : Folder of another environment\'s backups (e.g. production)}
        {--force : Skip the confirmation}';

    protected $description = 'Replace the database with a backup from the backups disk';

    public function handle(): int
    {
        $disk = Storage::disk('backups');
        $dir = 'db/'.($this->option('env-dir') ?: config('app.env'));
        $files = collect($disk->files($dir))->filter(fn ($f) => str_ends_with($f, '.sql.gz'))->sort()->values();

        $path = $this->argument('path');
        if (! $path) {
            $this->table(['Backups in '.$dir], $files->map(fn ($f) => [$f])->all());

            return self::SUCCESS;
        }
        if ($path === 'latest') {
            $path = $files->last();
        }
        if (! $path || ! $disk->exists($path)) {
            $this->error('Backup not found.');

            return self::FAILURE;
        }

        $database = DB::connection()->getDatabaseName();
        if (! $this->option('force') && ! $this->confirm("Replace ALL data in database '{$database}' with {$path}?")) {
            return self::FAILURE;
        }

        $sql = gzdecode((string) $disk->get($path));
        if ($sql === false || ! str_contains($sql, '-- End of backup')) {
            $this->error('The backup file is damaged or incomplete; nothing was changed.');

            return self::FAILURE;
        }

        // One statement at a time, so any error stops the restore loudly
        // (a single multi-statement call can skip errors after the first).
        // Statements end with ";\n" in our dumps; quoted values never contain
        // a raw newline (PDO::quote escapes it), so splitting there is safe.
        $statements = preg_split('/;\n/', $sql);
        $run = 0;
        // Backups up to 2026-12-28 don't name their time zone; they were made
        // on Railway, which runs in UTC. Newer ones set it themselves.
        $timeZone = DB::scalar('SELECT @@session.time_zone');
        DB::statement("SET time_zone = '+00:00'");
        try {
            foreach ($statements as $statement) {
                $statement = trim(preg_replace('/^--.*$/m', '', $statement));
                if ($statement === '') {
                    continue;
                }
                DB::unprepared($statement);
                $run++;
            }
        } finally {
            DB::statement('SET time_zone = ?', [$timeZone]);
        }
        $this->info("Restored {$path} into '{$database}' ({$run} statements).");

        return self::SUCCESS;
    }
}
