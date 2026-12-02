<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_can_view_the_register_and_login_pages(): void
    {
        $this->get('/register')->assertInertia(fn (Assert $page) => $page
            ->component('Auth/Register')
            ->where('auth.user', null));
        $this->get('/login')->assertInertia(fn (Assert $page) => $page->component('Auth/Login'));
    }

    public function test_people_can_register(): void
    {
        $this->post('/register', [
            'name' => 'Ada Lovelace',
            'email' => 'Ada@Example.com',
            'password' => 'correct-horse-battery',
            'password_confirmation' => 'correct-horse-battery',
        ])->assertRedirect('/galleries');

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['name' => 'Ada Lovelace', 'email' => 'ada@example.com']);
    }

    public function test_registration_requires_a_confirmed_password_and_a_unique_email(): void
    {
        $existing = User::factory()->create();

        $this->post('/register', [
            'name' => 'Ada Lovelace',
            'email' => $existing->email,
            'password' => 'correct-horse-battery',
            'password_confirmation' => 'something-else',
        ])->assertInvalid(['email', 'password']);

        $this->assertGuest();
    }

    public function test_users_can_log_in(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/galleries');

        $this->assertAuthenticatedAs($user);
    }

    public function test_users_can_ask_to_be_remembered(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => true])
            ->assertRedirect('/galleries')
            ->assertCookie(Auth::guard()->getRecallerName());
    }

    public function test_users_cannot_log_in_with_the_wrong_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'not-the-password'])->assertInvalid('email');

        $this->assertGuest();
    }

    public function test_repeated_failed_logins_are_throttled(): void
    {
        $user = User::factory()->create();

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'not-the-password'])
                ->assertInvalid(['email' => 'do not match']);
        }

        $login = ['email' => $user->email, 'password' => 'password'];
        $this->post('/login', $login)->assertInvalid(['email' => 'Too many login attempts']);
        $this->assertGuest();

        $this->travel(61)->seconds();
        $this->post('/login', $login);
        $this->assertAuthenticatedAs($user);
    }

    public function test_logged_in_users_are_sent_away_from_the_login_page(): void
    {
        $this->actingAs(User::factory()->create())->get('/login')->assertRedirect('/galleries');
    }

    public function test_users_can_log_out(): void
    {
        $this->actingAs(User::factory()->create())->delete('/logout')->assertRedirect('/');

        $this->assertGuest();
    }
}
