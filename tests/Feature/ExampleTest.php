<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_root_sends_guests_to_login_and_users_to_dashboard(): void
    {
        $this->get('/')->assertRedirect('/login');

        $this->actingAs(User::factory()->requester()->create())
            ->get('/login')
            ->assertRedirect(route('dashboard'));
    }

    /**
     * Only what the brief asks for: no self-registration (Admin creates
     * accounts) and no email-based flows (the app sends no email).
     */
    public function test_pages_outside_the_brief_do_not_exist(): void
    {
        foreach (['/register', '/forgot-password', '/verify-email', '/confirm-password'] as $path) {
            $this->get($path)->assertNotFound();
        }
    }
}
