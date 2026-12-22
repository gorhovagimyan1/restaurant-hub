<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DatabaseBackupTest extends TestCase
{
    // Restoring drops and recreates tables, which can't run inside the
    // transaction RefreshDatabase wraps each test in.
    use DatabaseMigrations;

    public function test_a_backup_can_be_restored(): void
    {
        Storage::fake('backups');

        $ada = User::factory()->create([
            'first_name' => "Ada; DROP TABLE users; --\nLovelace",
            'email' => 'ada@example.test',
        ]);

        $this->artisan('app:backup-database')->assertSuccessful();

        $files = Storage::disk('backups')->files('db/testing');
        $this->assertCount(1, $files);
        $this->assertStringContainsString('-- End of backup', gzdecode(Storage::disk('backups')->get($files[0])));

        // Things go wrong after the backup...
        $ada->update(['first_name' => 'Changed']);
        User::factory()->create(['email' => 'later@example.test']);

        $this->artisan('app:restore-database', ['path' => 'latest', '--force' => true])->assertSuccessful();

        // ...and the restore brings back exactly what was saved.
        $this->assertSame("Ada; DROP TABLE users; --\nLovelace", $ada->fresh()->first_name);
        $this->assertDatabaseMissing('users', ['email' => 'later@example.test']);
        $this->assertTrue(Schema::hasTable('migrations'));
    }

    public function test_old_backups_are_pruned(): void
    {
        Storage::fake('backups');
        $disk = Storage::disk('backups');
        $disk->put('db/testing/2020-01-01_030000.sql.gz', 'old');
        $recent = 'db/testing/'.now()->utc()->subDays(2)->format('Y-m-d').'_030000.sql.gz';
        $disk->put($recent, 'recent');

        $this->artisan('app:backup-database', ['--keep' => 30])->assertSuccessful();

        $this->assertFalse($disk->exists('db/testing/2020-01-01_030000.sql.gz'));
        $this->assertTrue($disk->exists($recent));
        $this->assertCount(2, $disk->files('db/testing'));
    }

    public function test_a_damaged_backup_changes_nothing(): void
    {
        Storage::fake('backups');
        Storage::disk('backups')->put('db/testing/2026-01-01_000000.sql.gz', gzencode('DROP TABLE users;'));
        User::factory()->create(['email' => 'keep@example.test']);

        $this->artisan('app:restore-database', ['path' => 'latest', '--force' => true])->assertFailed();

        $this->assertDatabaseHas('users', ['email' => 'keep@example.test']);
    }
}
