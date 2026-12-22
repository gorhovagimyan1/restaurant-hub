<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Backup\DatabaseDumper;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Nightly safety copy: the whole database as a gzipped SQL file on the
 * `backups` disk (a Railway bucket in production), keeping the last
 * BACKUP_KEEP_DAYS days. Restore with app:restore-database.
 */
class BackupDatabase extends Command
{
    protected $signature = 'app:backup-database {--keep= : Days of backups to keep (default BACKUP_KEEP_DAYS or 30)}';

    protected $description = 'Export the database to the backups disk and prune old exports';

    public function handle(DatabaseDumper $dumper): int
    {
        $disk = Storage::disk('backups');
        $path = 'db/'.config('app.env').'/'.now()->utc()->format('Y-m-d_His').'.sql.gz';

        $tmp = tempnam(sys_get_temp_dir(), 'dbdump');
        $gz = gzopen($tmp, 'wb6');
        $sql = fopen('php://temp', 'w+b');

        try {
            $stats = $dumper->dump($sql);
            rewind($sql);
            while (! feof($sql)) {
                gzwrite($gz, (string) fread($sql, 1 << 20));
            }
            gzclose($gz);

            $stream = fopen($tmp, 'rb');
            $disk->writeStream($path, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
        } finally {
            if (is_resource($sql)) {
                fclose($sql);
            }
            @unlink($tmp);
        }

        $size = $disk->size($path);
        $this->info(sprintf('Backed up %d tables, %d rows to %s (%s KB).', $stats['tables'], $stats['rows'], $path, number_format($size / 1024, 1)));

        $this->prune($disk, (int) ($this->option('keep') ?: config('filesystems.backup_keep_days', 30)));

        return self::SUCCESS;
    }

    private function prune($disk, int $keepDays): void
    {
        $cutoff = now()->utc()->subDays(max(1, $keepDays))->format('Y-m-d');
        $dir = 'db/'.config('app.env');

        foreach ($disk->files($dir) as $file) {
            // Names start with the UTC date, so a string compare is enough.
            if (substr(basename($file), 0, 10) < $cutoff) {
                $disk->delete($file);
                $this->line("Pruned {$file}");
            }
        }
    }
}
