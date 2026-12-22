<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TeamAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_login(): void
    {
        foreach (['/', '/projects/new', '/team', '/password'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
        $this->postJson('/uploads/inspect')->assertUnauthorized();
        $this->get('/login')->assertOk();
    }

    public function test_login_and_logout(): void
    {
        $user = User::factory()->create(['email' => 'team@veltrox.example']);

        $this->post('/login', ['email' => 'Team@Veltrox.example', 'password' => 'password'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->get('/')->assertOk();
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_wrong_passwords_are_blocked_after_five_tries(): void
    {
        User::factory()->create(['email' => 'team@veltrox.example']);

        foreach (range(1, 5) as $try) {
            $this->post('/login', ['email' => 'team@veltrox.example', 'password' => 'wrong'])->assertSessionHasErrors(['email' => 'Email or password is not correct.']);
        }
        $this->post('/login', ['email' => 'team@veltrox.example', 'password' => 'password']);
        $this->assertGuest();
    }

    public function test_a_member_whose_login_is_off_is_blocked_everywhere(): void
    {
        $user = User::factory()->create(['is_active' => false])->fresh();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->actingAs($user)->get('/')->assertRedirect('/login');
        $this->actingAs($user)->postJson('/uploads/inspect')->assertUnauthorized();
    }

    public function test_only_admins_manage_the_team_and_delete_projects(): void
    {
        $member = User::factory()->create();
        $project = Project::create(['name' => 'Club', 'slug' => 'club']);

        $this->actingAs($member)->get('/team')->assertForbidden();
        $this->actingAs($member)->post('/team', [])->assertForbidden();
        $this->actingAs($member)->patch("/team/{$member->id}", ['is_admin' => true])->assertForbidden();
        $this->actingAs($member)->delete("/projects/{$project->id}")->assertForbidden();
        $this->assertModelExists($project);
        $this->assertFalse($member->fresh()->is_admin);
    }

    public function test_admin_adds_a_member_and_turns_login_off(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/team')->assertOk();
        $this->actingAs($admin)->post('/team', ['name' => 'Asha', 'email' => 'Asha@Veltrox.example', 'password' => 'long-enough'])->assertSessionHasNoErrors();

        $asha = User::where('email', 'asha@veltrox.example')->firstOrFail();
        $this->assertFalse($asha->is_admin);
        $this->assertTrue(Hash::check('long-enough', $asha->password));

        $this->actingAs($admin)->patch("/team/{$asha->id}", ['is_active' => false]);
        $this->assertFalse($asha->fresh()->is_active);
        $this->actingAs($admin)->patch("/team/{$admin->id}", ['is_admin' => false])->assertSessionHasErrors('member');
        $this->assertTrue($admin->fresh()->is_admin);
        $this->actingAs($admin)->post('/team', ['name' => 'Again', 'email' => 'asha@veltrox.example', 'password' => 'long-enough'])->assertSessionHasErrors('email');
    }

    public function test_changing_the_own_password_needs_the_current_one(): void
    {
        $user = User::factory()->create();
        $new = ['password' => 'new-password', 'password_confirmation' => 'new-password'];

        $this->actingAs($user)->put('/password', ['current_password' => 'wrong', ...$new])->assertSessionHasErrors('current_password');
        $this->actingAs($user)->put('/password', ['current_password' => 'password', ...$new])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('new-password', $user->fresh()->password));
    }

    public function test_the_first_admin_is_created_from_the_command_line(): void
    {
        $this->artisan('team:admin')
            ->expectsQuestion('Name', 'Owner')
            ->expectsQuestion('Email', 'Owner@Veltrox.example')
            ->expectsQuestion('Password (at least 8 characters, hidden while you type)', 'long-enough')
            ->assertSuccessful();

        $this->assertTrue(User::where('email', 'owner@veltrox.example')->firstOrFail()->is_admin);
    }
}
