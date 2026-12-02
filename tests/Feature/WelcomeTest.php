<?php

namespace Tests\Feature;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WelcomeTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_welcome_page_renders(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Welcome')
                ->where('laravelVersion', Application::VERSION));
    }

    public function test_the_api_reports_laravels_version(): void
    {
        $this->getJson('/api/version')->assertOk()->assertExactJson(['laravel' => Application::VERSION]);
    }

    public function test_unknown_pages_render_the_error_page(): void
    {
        $this->get('/nowhere')
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Error')
                ->where('error', ['status' => 404, 'message' => 'Not Found']));
    }
}
