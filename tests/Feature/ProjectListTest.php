<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProjectListTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    private function add(string ...$names): void
    {
        foreach ($names as $name) {
            Project::create(['name' => $name, 'slug' => str($name)->slug()]);
        }
    }

    /** @return array<int, string> */
    private function names(string $query): array
    {
        return array_column($this->get("/?$query")->assertOk()->inertiaProps('projects'), 'name');
    }

    public function test_projects_are_split_in_pages_with_the_newest_first(): void
    {
        $this->add(...array_map(fn ($n) => "Club $n", range(1, 30)));

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->has('projects', 12)
            ->where('projects.0.name', 'Club 30')
            ->where('pages', ['current' => 1, 'last' => 3, 'from' => 1, 'to' => 12, 'total' => 30]));

        $all = [...$this->names('page=1'), ...$this->names('page=2'), ...$this->names('page=3')];
        $this->assertCount(30, array_unique($all));
        $this->assertSame('Club 1', end($all));
    }

    public function test_search_finds_words_in_any_order_and_ignores_capital_letters(): void
    {
        $this->add('Piyush Club Badminton', 'Krisha Badminton', 'Nova Gym');

        $this->assertSame(['Piyush Club Badminton'], $this->names('search=BADMINTON+piyush'));
        $this->assertSame(['Krisha Badminton', 'Piyush Club Badminton'], $this->names('search=badm'));
        $this->assertSame(['Krisha Badminton'], $this->names('search=krisha-bad'));
        $this->assertSame(['Krisha Badminton'], $this->names('search='.urlencode('https://veltroxprojects.com/krisha-badminton/')));
        $this->assertSame([], $this->names('search=tennis'));
        $this->assertCount(3, $this->names('search='.urlencode('  ')));
    }

    public function test_special_characters_are_not_wildcards(): void
    {
        $this->add('Nova Gym', "Raj's 100% Court");

        $this->assertSame(["Raj's 100% Court"], $this->names('search='.urlencode('100%')));
        $this->assertSame([], $this->names('search='.urlencode('z_%')));
        $this->assertSame(["Raj's 100% Court"], $this->names('search='.urlencode("raj's")));
        $this->get('/?search[]=x')->assertOk();
    }

    public function test_search_and_pages_work_together(): void
    {
        $this->add('Nova Gym', ...array_map(fn ($n) => "Court $n", range(1, 14)));

        $this->assertCount(2, $this->names('search=court&page=2'));
        $this->get('/?search=court&page=9')->assertRedirect('/?search=court&page=2');
        $this->get('/?search=nothing&page=3')->assertRedirect('/?search=nothing&page=1');
    }
}
