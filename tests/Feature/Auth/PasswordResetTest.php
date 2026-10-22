<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Volt\Volt;
use Tests\TestCase;

/**
 * The app sends no email, so there is no self-service reset: an Admin sets
 * a new password from the Pengguna menu and hands it over in person.
 */
class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_self_service_reset_pages_do_not_exist(): void
    {
        $this->get('/forgot-password')->assertNotFound();
        $this->get('/reset-password/some-token')->assertNotFound();
    }

    public function test_login_page_points_to_admin_for_forgotten_password(): void
    {
        $this->get('/login')->assertOk()->assertSee('Hubungi Admin untuk mereset password');
    }

    public function test_admin_can_reset_a_users_password(): void
    {
        $user = User::factory()->requester()->create(['remember_token' => 'old-token']);
        DB::table('sessions')->insert([
            'id' => 'stale-session', 'user_id' => $user->id, 'ip_address' => '127.0.0.1',
            'user_agent' => 'test', 'payload' => '', 'last_activity' => now()->timestamp,
        ]);

        $this->actingAs(User::factory()->admin()->create());

        Volt::test('pages.settings.users')
            ->call('edit', $user->id)
            ->set('password', 'password-baru-123')
            ->call('save')
            ->assertHasNoErrors();

        $user->refresh();
        $this->assertTrue(Hash::check('password-baru-123', $user->password));
        $this->assertNull($user->remember_token);

        if (config('session.driver') === 'database') {
            $this->assertDatabaseMissing('sessions', ['id' => 'stale-session']);
        }
    }

    public function test_editing_without_password_keeps_the_old_one(): void
    {
        $user = User::factory()->requester()->create();
        $hash = $user->password;

        $this->actingAs(User::factory()->admin()->create());

        Volt::test('pages.settings.users')
            ->call('edit', $user->id)
            ->set('name', 'Nama Baru')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame($hash, $user->fresh()->password);
    }

    public function test_user_can_log_in_with_password_set_by_admin(): void
    {
        $user = User::factory()->requester()->create();
        $this->actingAs(User::factory()->admin()->create());

        Volt::test('pages.settings.users')
            ->call('edit', $user->id)
            ->set('password', 'password-baru-123')
            ->call('save');

        auth()->logout();

        Volt::test('pages.auth.login')
            ->set('form.email', $user->email)
            ->set('form.password', 'password-baru-123')
            ->call('login')
            ->assertHasNoErrors();

        $this->assertAuthenticatedAs($user);
    }
}
