<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/** Here a second small database plays the part of Neon. */
class NeonCopyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.pgsql' => [...config('database.connections.sqlite'), 'database' => ':memory:']]);
        DB::purge('pgsql');
    }

    private function fill(): void
    {
        $user = User::factory()->create(['name' => 'Asha', 'is_admin' => true]);
        $project = Project::create(['name' => 'Club', 'slug' => 'club', 'left_out' => ['src/'], 'disabled_at' => now()]);
        $version = $project->versions()->create(['user_id' => $user->id, 'number' => 1, 'directory' => 'd1', 'main_file' => 'index.html', 'files_count' => 1, 'size_bytes' => 9000000000]);
        $project->update(['live_version_id' => $version->id]);
    }

    private function everything(string $connection): array
    {
        return array_map(fn ($table) => DB::connection($connection)->table($table)->orderBy('id')->get()->toArray(), ['users', 'projects', 'versions']);
    }

    public function test_neon_becomes_an_exact_copy_again_and_again(): void
    {
        $this->fill();
        $this->artisan('neon:backup')->expectsOutputToContain('1 members, 1 projects, 1 versions')->assertSuccessful();
        $this->assertEquals($this->everything('sqlite'), $this->everything('pgsql'));

        Project::first()->delete();
        User::factory()->create();
        $this->artisan('neon:backup')->assertSuccessful();
        $this->assertEquals($this->everything('sqlite'), $this->everything('pgsql'));
    }

    public function test_an_empty_database_never_replaces_the_copy_in_neon(): void
    {
        $this->fill();
        $this->artisan('neon:backup')->assertSuccessful();
        $saved = $this->everything('pgsql');
        DB::table('versions')->delete();
        DB::table('projects')->delete();
        DB::table('users')->delete();

        try {
            $this->artisan('neon:backup')->run();
            $this->fail('An empty database was copied.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('no members', $error->getMessage());
        }

        $this->assertEquals($saved, $this->everything('pgsql'));
        $this->artisan('neon:restore')->assertSuccessful();
        $this->assertEquals($saved, $this->everything('sqlite'));
    }

    public function test_data_on_this_server_is_only_replaced_when_asked(): void
    {
        $this->fill();
        $this->artisan('neon:backup')->assertSuccessful();
        Project::first()->update(['name' => 'Newer name']);

        $this->artisan('neon:restore')->expectsOutputToContain('already data')->assertFailed();
        $this->assertSame('Newer name', Project::first()->name);

        $this->artisan('neon:restore --replace')->assertSuccessful();
        $this->assertSame('Club', Project::first()->name);
    }

    public function test_no_backup_while_the_site_works_directly_on_neon(): void
    {
        config(['database.default' => 'pgsql']);

        $this->artisan('neon:backup')->expectsOutputToContain('directly on Neon')->assertFailed();
    }
}
