<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use App\Services\Remembered;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** The database is far away: pages may ask it once, and must still never show old data. */
class RememberedTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['name' => 'Asha', 'is_admin' => true]);
        $this->post('/login', ['email' => $this->user->email, 'password' => 'password'])->assertRedirect('/');
    }

    private function project(string $name = 'Club'): Project
    {
        $project = Project::create(['name' => $name, 'slug' => strtolower($name)]);
        $version = $project->versions()->create(['user_id' => $this->user->id, 'number' => 1, 'directory' => "d-$name", 'main_file' => 'index.html', 'files_count' => 1, 'size_bytes' => 10]);
        $project->update(['live_version_id' => $version->id]);

        return $project;
    }

    /** Every request starts fresh, as on the server: the user is not kept in memory. */
    private function open(string $url): TestResponse
    {
        Auth::forgetGuards();

        return $this->get($url);
    }

    private function questions(string $url): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->open($url)->assertOk();

        return count(DB::getQueryLog());
    }

    public function test_an_opened_page_does_not_ask_the_database_again(): void
    {
        $project = $this->project();

        foreach (['/', '/?search=club', "/projects/{$project->id}", '/projects/new'] as $url) {
            $this->open($url)->assertOk();
            $this->assertSame(0, $this->questions($url), $url);
        }
    }

    public function test_every_change_is_visible_at_once(): void
    {
        $project = $this->project();
        $names = fn () => array_column($this->open('/')->assertOk()->inertiaProps('projects'), 'name');
        $this->assertSame(['Club'], $names());

        $this->project('Gym');
        $this->assertEqualsCanonicalizing(['Club', 'Gym'], $names());

        $this->open("/projects/{$project->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('project.disabled', false)->where('versions.0.uploaded_by', 'Asha'));
        $project->update(['disabled_at' => now()]);
        $this->user->update(['name' => 'Asha P']);
        $this->open("/projects/{$project->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('project.disabled', true)->where('versions.0.uploaded_by', 'Asha P')->where('user.name', 'Asha P'));

        $project->delete();
        $this->assertSame(['Gym'], $names());
        $this->open("/projects/{$project->id}")->assertNotFound();
    }

    public function test_a_member_is_logged_out_at_once_when_the_login_is_turned_off(): void
    {
        $this->open('/')->assertOk();
        User::find($this->user->id)->update(['is_active' => false]);

        $this->open('/')->assertRedirect('/login');
    }

    public function test_a_new_password_logs_out_other_computers(): void
    {
        $this->open('/')->assertOk();
        User::find($this->user->id)->update(['password' => 'a-new-password']);

        $this->open('/')->assertRedirect('/login');
    }

    public function test_pages_work_when_the_memory_cannot_be_used(): void
    {
        // A file in place of the folder: nothing can be stored there.
        config(['cache.stores.remembered.driver' => 'file', 'cache.stores.remembered.path' => base_path('artisan')]);
        Cache::forgetDriver('remembered');
        $project = $this->project();

        $this->open('/')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('projects', 1));
        $project->update(['name' => 'New name']);
        $this->open("/projects/{$project->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('project.name', 'New name'));
    }

    public function test_an_unsaved_change_does_not_clear_the_memory_too_early(): void
    {
        $ask = fn () => Remembered::get('count', fn () => Project::count());
        $this->assertSame(0, $ask());

        DB::transaction(function () use ($ask) {
            Project::create(['name' => 'Club', 'slug' => 'club']);
            $this->assertSame(0, $ask());
        });
        $this->assertSame(1, $ask());
    }
}
