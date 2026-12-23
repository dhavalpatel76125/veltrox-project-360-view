<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use App\Services\LiveSites;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class PublishTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['name' => 'Asha']);
        $this->actingAs($this->user);
    }

    private function fileList(array $files): array
    {
        return array_map(fn ($path, $content) => ['path' => $path, 'size' => strlen($content)], array_keys($files), $files);
    }

    private function start(array $files, array $target): TestResponse
    {
        return $this->postJson('/uploads', ['files' => $this->fileList($files), ...$target]);
    }

    private function send(string $token, int $index, string $body, int $offset = 0): TestResponse
    {
        return $this->call('PUT', "/uploads/$token/files/$index?offset=$offset", server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/octet-stream'], content: $body);
    }

    private function publish(array $files, array $target): TestResponse
    {
        $upload = $this->start($files, $target)->assertCreated()->json();
        foreach ($upload['files'] as $index) {
            if (($body = array_values($files)[$index]) !== '') {
                $this->send($upload['token'], $index, $body)->assertOk();
            }
        }

        return $this->postJson("/uploads/{$upload['token']}/finish");
    }

    private function live(string $path): ?string
    {
        clearstatcache();

        return is_file("{$this->sites}/live/$path") ? file_get_contents("{$this->sites}/live/$path") : null;
    }

    public function test_a_new_folder_gets_a_link_and_the_html_file_is_renamed(): void
    {
        $files = [
            'club/court-final.html' => '<a href="court-final.html#top">Home</a><a href="about.html">About</a>',
            'club/about.html' => '<a href="./Court-Final.html">Back</a> <p>court-final.html</p>',
            'club/css/style.css' => 'body{}',
            'club/empty.txt' => '',
            'club/.git/config' => 'secret',
            'club/shell.php' => '<?php',
        ];
        $this->publish($files, ['name' => ' Piyush Club  Badminton ', 'main' => 'court-final.html'])->assertOk();
        $project = Project::sole();

        $this->assertSame('piyush-club-badminton', $project->slug);
        $this->assertSame('<a href="index.html#top">Home</a><a href="about.html">About</a>', $this->live('piyush-club-badminton/index.html'));
        $this->assertSame('<a href="./index.html">Back</a> <p>court-final.html</p>', $this->live('piyush-club-badminton/about.html'));
        $this->assertSame('body{}', $this->live('piyush-club-badminton/css/style.css'));
        $this->assertSame('', $this->live('piyush-club-badminton/empty.txt'));
        $this->assertNull($this->live('piyush-club-badminton/.git/config'));
        $this->assertNull($this->live('piyush-club-badminton/shell.php'));
        $this->assertSame([], glob($this->sites.'/uploads/*'));
        $this->get('/')->assertOk()->assertSee('piyush-club-badminton');
        $this->get("/projects/{$project->id}")->assertOk()->assertSee('Asha');
    }

    public function test_left_out_files_do_not_go_online(): void
    {
        $files = ['a/README.md' => 'notes', 'a/index.html' => 'page', 'a/src/hall.js' => 'source', 'a/src/viewer.html' => 'viewer', 'a/style.css' => 'css'];
        $this->publish($files, ['name' => 'Club', 'main' => 'index.html', 'leave_out' => [2, 3]])->assertOk();

        $this->assertSame('page', $this->live('club/index.html'));
        $this->assertSame('css', $this->live('club/style.css'));
        $this->assertDirectoryDoesNotExist("{$this->sites}/live/club/src");
        $version = Project::sole()->liveVersion()->sole();
        $this->assertSame([2, 7], [$version->files_count, $version->size_bytes]);

        // The main page is in a folder. It moves to the top when nothing else is left.
        $this->publish(['a/notes.txt' => 'x', 'a/dist/index.html' => 'built', 'a/dist/app.js' => 'app'], ['name' => 'Dist', 'main' => 'dist/index.html', 'leave_out' => [0]])->assertOk();
        $this->assertSame('built', $this->live('dist/index.html'));
        $this->assertSame('app', $this->live('dist/app.js'));
        $this->assertNull($this->live('dist/notes.txt'));
    }

    public function test_unticked_files_are_remembered_for_the_next_folder(): void
    {
        $list = fn (string ...$paths) => array_fill_keys(array_map(fn ($path) => "a/$path", $paths), 'x');
        $this->publish($list('index.html', 'src/hall.js', 'src/viewer.html'), ['name' => 'Club', 'main' => 'index.html', 'leave_out' => [1, 2]])->assertOk();
        $project = Project::sole();
        $check = fn (array $files, ?int $id) => $this->postJson('/uploads/inspect', ['files' => $this->fileList($files), 'project_id' => $id])->assertOk();
        $this->assertSame(['src/'], $project->left_out);

        // A folder without src does not make the project forget it.
        $this->publish($list('index.html'), ['project_id' => $project->id, 'main' => 'index.html'])->assertOk();
        $next = $list('index.html', 'src/hall.js', 'src/new.js', 'style.css');
        $check($next, $project->id)->assertJson(['main' => 'index.html'])->assertJsonPath('left_out', [1, 2]);
        $check($next, null)->assertJsonPath('left_out', []);

        // Ticked again: goes online and is not left out next time.
        $this->publish($next, ['project_id' => $project->id, 'main' => 'index.html', 'leave_out' => []])->assertOk();
        $this->assertSame('x', $this->live('club/src/hall.js'));
        $check($next, $project->id)->assertJsonPath('left_out', []);
        $check($next, 999999)->assertJsonPath('left_out', []);
    }

    public function test_leaving_out_the_main_page_is_not_possible(): void
    {
        $files = ['a/one.html' => 'one', 'a/two.html' => 'two!'];
        $start = fn (string $main, mixed $leaveOut) => $this->start($files, ['name' => 'Club', 'main' => $main, 'leave_out' => $leaveOut]);

        $start('one.html', [0])->assertJsonValidationErrorFor('main');
        $start('one.html', 'all')->assertJsonValidationErrorFor('leave_out');
        $start('one.html', [1, 99, 'x', null, [0]])->assertCreated()->assertJsonPath('files', [0]);
        $start('one.html', [])->assertCreated()->assertJsonPath('files', [0, 1]);
    }

    public function test_replace_keeps_the_link_and_old_versions_can_come_back(): void
    {
        $this->publish(['a/index.html' => 'one', 'a/old.css' => 'x'], ['name' => 'Krisha Badminton', 'main' => 'index.html'])->assertOk();
        $project = Project::sole();
        $this->publish(['b/new.html' => 'two'], ['project_id' => $project->id, 'main' => 'new.html'])->assertOk();

        $this->assertSame(1, Project::count());
        $this->assertSame('two', $this->live('krisha-badminton/index.html'));
        $this->assertNull($this->live('krisha-badminton/old.css'));

        $first = $project->versions()->where('number', 1)->sole();
        $this->post("/projects/{$project->id}/versions/{$first->id}/live")->assertRedirect();
        $this->assertSame('one', $this->live('krisha-badminton/index.html'));
        $this->assertSame($first->id, $project->fresh()->live_version_id);
    }

    public function test_a_version_of_another_project_cannot_be_made_live(): void
    {
        $this->publish(['a/index.html' => 'one'], ['name' => 'One', 'main' => 'index.html']);
        $this->publish(['a/index.html' => 'two'], ['name' => 'Two', 'main' => 'index.html']);
        [$one, $two] = Project::orderBy('id')->get()->all();

        $this->post("/projects/{$one->id}/versions/{$two->live_version_id}/live")->assertNotFound();
        $this->assertSame('one', $this->live('one/index.html'));
    }

    public function test_only_the_last_versions_are_kept_and_the_live_one_is_never_removed(): void
    {
        config(['veltrox.keep_versions' => 3]);
        $this->publish(['a/index.html' => 'v1'], ['name' => 'Club', 'main' => 'index.html']);
        foreach (range(2, 5) as $n) {
            $this->publish(['a/index.html' => "v$n"], ['project_id' => Project::sole()->id, 'main' => 'index.html'])->assertOk();
        }

        $this->assertSame([3, 4, 5], Project::sole()->versions()->orderBy('number')->pluck('number')->all());
        $this->assertCount(3, glob($this->sites.'/versions/*'));
        $this->assertSame('v5', $this->live('club/index.html'));
    }

    public function test_big_files_arrive_in_pieces_and_can_resume(): void
    {
        config(['veltrox.chunk_bytes' => 4]);
        $files = ['a/index.html' => '0123456789'];
        $token = $this->start($files, ['name' => 'Club', 'main' => 'index.html'])->json('token');

        $this->send($token, 0, '0123')->assertJson(['stored' => 4]);
        $this->postJson("/uploads/$token/finish")->assertConflict();
        $this->send($token, 0, '0123')->assertJson(['stored' => 4]);
        $this->send($token, 0, '4567', 4)->assertJson(['stored' => 8]);
        $this->send($token, 0, '89XX', 8)->assertJson(['stored' => 10]);
        $this->postJson("/uploads/$token/finish")->assertOk();
        $this->assertSame('0123456789', $this->live('club/index.html'));
    }

    public function test_compressed_pieces_are_stored_unpacked(): void
    {
        config(['veltrox.chunk_bytes' => 1000]);
        $page = '<h1>Club</h1>'.str_repeat('0123456789', 150);
        $token = $this->start(['club/index.html' => $page], ['name' => 'Club', 'main' => 'index.html'])->json('token');
        $packed = fn (string $body, int $offset) => $this->call('PUT', "/uploads/$token/files/0?offset=$offset", server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_CONTENT_ENCODING' => 'gzip'], content: gzencode($body));

        $packed(substr($page, 0, 1000), 0)->assertJson(['stored' => 1000]);
        // More than announced is cut off, so a tiny file cannot fill the disk.
        $packed(substr($page, 1000).str_repeat('x', 500000), 1000)->assertJson(['stored' => strlen($page)]);
        $this->postJson("/uploads/$token/finish")->assertOk();

        $this->assertSame($page, $this->live('club/index.html'));
    }

    public function test_names_that_cannot_be_used(): void
    {
        $this->publish(['a/index.html' => 'one'], ['name' => 'Club', 'main' => 'index.html']);

        foreach (['CLUB!', 'admin', '???', ''] as $name) {
            $this->start(['a/index.html' => 'x'], ['name' => $name, 'main' => 'index.html'])->assertJsonValidationErrorFor('name');
        }
        $this->getJson('/uploads/check-name?name=club')->assertJson(['existing_id' => Project::sole()->id, 'error' => 'This link is already used by Club.']);
        $this->getJson("/uploads/check-name?name=Raj's+Court+%26+Gym")->assertJson(['url' => 'https://veltroxprojects.com/rajs-court-and-gym', 'error' => null]);
    }

    public function test_two_people_taking_the_same_name_at_once(): void
    {
        $token = $this->start(['a/index.html' => 'mine'], ['name' => 'Club', 'main' => 'index.html'])->json('token');
        $this->send($token, 0, 'mine');
        $this->publish(['a/index.html' => 'first'], ['name' => 'Club', 'main' => 'index.html'])->assertOk();

        $this->postJson("/uploads/$token/finish")->assertJsonValidationErrorFor('name');
        $this->assertSame('first', $this->live('club/index.html'));
        $this->assertCount(1, glob($this->sites.'/versions/*'));
    }

    public function test_folder_problems_are_explained_before_uploading(): void
    {
        $inspect = fn (array $files) => $this->postJson('/uploads/inspect', ['files' => $files]);

        $inspect([])->assertJsonValidationErrorFor('files');
        $inspect([['path' => 'a/pic.png', 'size' => 5]])->assertJsonPath('errors.files.0', 'No HTML file found. Choose the folder that has your HTML file inside.');
        $inspect([['path' => 'a/index.html', 'size' => 600 * 1024 * 1024]])->assertJsonPath('errors.files.0', 'This folder is too big. The limit is 500 MB.');
        $inspect([['path' => 'a/index.html', 'size' => -5]])->assertUnprocessable();
        $inspect([['path' => 'a/index.html', 'size' => 5], ['path' => 'a/x.php', 'size' => 5]])->assertOk()
            ->assertJson(['main' => 'index.html', 'accepted' => [['index' => 0, 'path' => 'index.html', 'size' => 5]], 'skipped' => ['x.php'], 'needs_choice' => false]);
        $this->start(['a/index.html' => 'x'], ['name' => 'Club', 'main' => '../../x.html'])->assertJsonValidationErrorFor('main');
    }

    public function test_an_upload_belongs_to_the_person_who_started_it(): void
    {
        $token = $this->start(['a/index.html' => 'x'], ['name' => 'Club', 'main' => 'index.html'])->json('token');

        $this->send($token, 7, 'x')->assertNotFound();
        $this->send(str_repeat('a', 40), 0, 'x')->assertNotFound();
        $this->flushSession()->actingAs(User::factory()->create());
        $this->send($token, 0, 'x')->assertNotFound();
        $this->postJson("/uploads/$token/finish")->assertNotFound();
    }

    public function test_main_page_in_a_subfolder_opens_from_the_link(): void
    {
        $this->publish(['a/pages/court.html' => 'court', 'a/images/a.svg' => '<svg/>'], ['name' => 'Club', 'main' => 'pages/court.html'])->assertOk();

        $this->assertStringContainsString('url=pages/index.html', $this->live('club/index.html'));
        $this->assertSame('court', $this->live('club/pages/index.html'));
        $this->assertSame('<svg/>', $this->live('club/images/a.svg'));
    }

    public function test_if_going_online_fails_the_old_version_stays_live(): void
    {
        $this->publish(['a/index.html' => 'one'], ['name' => 'Club', 'main' => 'index.html'])->assertOk();
        $this->partialMock(LiveSites::class, fn (MockInterface $mock) => $mock->shouldReceive('point')->once()->andThrow(new RuntimeException('no')));

        $this->publish(['a/index.html' => 'two'], ['project_id' => Project::sole()->id, 'main' => 'index.html'])->assertServerError();
        $this->assertSame('one', $this->live('club/index.html'));
        $this->assertSame(1, Project::sole()->versions()->count());
        $this->assertCount(1, glob($this->sites.'/versions/*'));
    }

    public function test_disable_takes_the_link_offline_and_enable_brings_it_back(): void
    {
        $this->publish(['a/index.html' => 'one'], ['name' => 'Club', 'main' => 'index.html']);
        $project = Project::sole();
        $changed = $project->updated_at;

        $this->travel(1)->hours();
        $this->post("/projects/{$project->id}/disable")->assertRedirect();
        $this->assertNull($this->live('club/index.html'));
        $this->assertCount(1, glob($this->sites.'/versions/*'));
        $this->assertTrue($project->fresh()->isDisabled());
        $this->assertEquals($changed, $project->fresh()->updated_at);
        $this->post("/projects/{$project->id}/disable")->assertRedirect();

        $this->post("/projects/{$project->id}/enable")->assertRedirect();
        $this->assertSame('one', $this->live('club/index.html'));
        $this->assertFalse($project->fresh()->isDisabled());
    }

    public function test_a_disabled_project_stays_offline_until_it_is_enabled(): void
    {
        $this->publish(['a/index.html' => 'one'], ['name' => 'Club', 'main' => 'index.html']);
        $project = Project::sole();
        $first = $project->live_version_id;
        $this->post("/projects/{$project->id}/disable");

        $this->publish(['a/index.html' => 'two'], ['project_id' => $project->id, 'main' => 'index.html'])->assertOk();
        $this->assertNull($this->live('club/index.html'));
        $this->post("/projects/{$project->id}/enable");
        $this->assertSame('two', $this->live('club/index.html'));

        $this->post("/projects/{$project->id}/disable");
        $this->post("/projects/{$project->id}/versions/$first/live");
        $this->assertNull($this->live('club/index.html'));
        $this->post("/projects/{$project->id}/enable");
        $this->assertSame('one', $this->live('club/index.html'));
        $this->start(['a/index.html' => 'x'], ['name' => 'Club', 'main' => 'index.html'])->assertJsonValidationErrorFor('name');
    }

    public function test_if_disable_fails_the_link_keeps_working(): void
    {
        $this->publish(['a/index.html' => 'one'], ['name' => 'Club', 'main' => 'index.html']);
        $project = Project::sole();
        Project::updated(fn () => throw new RuntimeException('no'));

        $this->post("/projects/{$project->id}/disable")->assertServerError();
        $this->assertSame('one', $this->live('club/index.html'));
        $this->assertFalse($project->fresh()->isDisabled());
    }

    public function test_delete_works_for_a_disabled_project(): void
    {
        $this->publish(['a/index.html' => 'one'], ['name' => 'Club', 'main' => 'index.html']);
        $project = Project::sole();
        $this->post("/projects/{$project->id}/disable");
        $this->flushSession()->actingAs(User::factory()->admin()->create());

        $this->from("/projects/{$project->id}")->delete("/projects/{$project->id}")->assertRedirect('/');
        $this->assertModelMissing($project);
        $this->assertSame([], glob($this->sites.'/versions/*'));
    }

    public function test_deleting_from_the_list_keeps_the_search_and_page(): void
    {
        $this->publish(['a/index.html' => 'one'], ['name' => 'Club', 'main' => 'index.html']);
        $this->flushSession()->actingAs(User::factory()->admin()->create());

        $this->from('/?search=club&page=2')->delete('/projects/'.Project::sole()->id)->assertRedirect('/?search=club&page=2');
    }

    public function test_delete_removes_the_link_and_all_files(): void
    {
        $this->publish(['a/index.html' => 'one'], ['name' => 'Club', 'main' => 'index.html']);
        $this->publish(['a/index.html' => 'other'], ['name' => 'Other', 'main' => 'index.html']);
        $this->flushSession()->actingAs(User::factory()->admin()->create());

        $this->delete('/projects/'.Project::where('slug', 'club')->sole()->id)->assertRedirect();
        $this->assertNull($this->live('club/index.html'));
        $this->assertSame('other', $this->live('other/index.html'));
        $this->assertCount(1, glob($this->sites.'/versions/*'));
    }

    public function test_abandoned_uploads_are_cleaned_after_a_day(): void
    {
        $token = $this->start(['a/index.html' => 'x'], ['name' => 'Old', 'main' => 'index.html'])->json('token');
        touch("{$this->sites}/uploads/$token", time() - 90000);
        $this->start(['a/index.html' => 'x'], ['name' => 'New', 'main' => 'index.html'])->assertCreated();

        $this->assertFalse(File::exists("{$this->sites}/uploads/$token"));
    }
}
