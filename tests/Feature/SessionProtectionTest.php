<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SessionProtectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_initial_install_creates_only_one_superadmin_and_leaves_existing_users_alone(): void
    {
        $this->app['env'] = 'production';
        try {
            (new UserSeeder)->run('NewAdminPassword123');
            $user = User::sole();
            $this->assertTrue($user->isSuperAdmin());
            $this->assertTrue(Hash::check('NewAdminPassword123', $user->password));
            $user->update(['email' => 'renamed@example.com']);
            (new UserSeeder)->run();
            $this->assertSame($user->id, User::sole()->id);
        } finally {
            $this->app['env'] = 'testing';
        }
    }

    public function test_each_response_authorizes_its_own_script_nonce(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin_gudang']));
        $previous = null;
        foreach (['stock-in.create', 'returns.create', 'tool-audits.create'] as $route) {
            $response = $this->get(route($route))->assertOk();
            $policy = $response->headers->get('Content-Security-Policy');
            $this->assertSame(1, preg_match("/script-src [^;]*'nonce-([^']+)'/", $policy, $matches));
            $this->assertNotSame($previous, $matches[1]);
            $this->assertStringContainsString("script-src-attr 'none'", $policy);
            $this->assertDoesNotMatchRegularExpression("/script-src [^;]*'unsafe-inline'/", $policy);
            $response->assertSee('<script nonce="'.$matches[1].'">', false);
            $previous = $matches[1];
        }
    }

    public function test_administrative_writes_share_a_limit_without_blocking_reads(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'superadmin']));
        for ($i = 0; $i < 10; $i++) {
            $this->post(route('users.store'))->assertSessionHasErrors('current_password');
        }
        $this->put(route('telegram.update'))->assertTooManyRequests();
        $this->get(route('users.index'))->assertOk();
    }

    public function test_only_regular_login_is_available_and_private_responses_are_not_cached(): void
    {
        $this->assertFalse(app('router')->has('quick-login'));
        $this->post('/quick-login')->assertNotFound();
        $this->assertGuest();
        $this->post(route('login'), ['email' => [], 'password' => 'test'])->assertSessionHasErrors('email');

        $login = $this->get(route('login'))->assertOk();
        $this->assertTrue($login->headers->hasCacheControlDirective('no-store'));

        $admin = User::factory()->create(['role' => 'superadmin']);
        $users = $this->actingAs($admin)->get(route('users.index'))->assertOk();
        $this->assertTrue($users->headers->hasCacheControlDirective('no-store'));
    }

    public function test_old_session_is_rejected_after_password_reset(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin']);
        $this->post(route('login'), ['email' => $admin->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard'));
        $admin->update(['password' => Hash::make('UpdatedPassword123')]);
        $this->app['auth']->forgetGuards();

        $this->get(route('users.index'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_confirmed_password_change_preserves_only_the_current_session(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin']);
        DB::table('sessions')->insert([
            'id' => 'other-session', 'user_id' => $admin->id, 'payload' => 'e30=', 'last_activity' => time(),
        ]);
        $this->post(route('login'), ['email' => $admin->email, 'password' => 'password']);
        $this->put(route('users.update', $admin), $admin->only('name', 'role', 'email', 'is_active') + [
            'password' => 'UpdatedPassword123',
            'password_confirmation' => 'UpdatedPassword123',
            'current_password' => 'password',
        ])->assertSessionHasNoErrors()->assertRedirect(route('users.index'));

        $this->assertDatabaseMissing('sessions', ['id' => 'other-session']);
        $this->assertNotSame($admin->remember_token, $admin->fresh()->remember_token);
        $this->assertTrue(Hash::check('UpdatedPassword123', $admin->fresh()->password));
        $this->app['auth']->forgetGuards();
        $this->get(route('users.index'))->assertOk();
    }

    public function test_email_deletion_and_telegram_changes_need_superadmin_confirmation(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin']);
        $staff = User::factory()->create(['role' => 'staff_gudang']);
        $this->actingAs($admin)->get(route('users.index'))->assertSee('name="current_password"', false);
        $this->put(route('users.update', $staff), $staff->only('name', 'role', 'is_active') + [
            'email' => 'changed@example.com',
        ])->assertSessionHasErrors('current_password');
        $this->delete(route('users.destroy', $staff), ['current_password' => 'incorrect'])
            ->assertSessionHasErrors('current_password');
        $this->assertSame($staff->email, $staff->fresh()->email);

        $this->put(route('telegram.update'), [
            'chat_id' => '-100456', 'bot_token' => '123:token_test', 'current_password' => 'incorrect',
        ])->assertSessionHasErrors('current_password');
        $this->assertDatabaseCount('telegram_settings', 0);
        $this->assertNull(session()->getOldInput('current_password'));
        $this->assertNull(session()->getOldInput('bot_token'));
    }

    public function test_blocked_self_deactivation_does_not_flash_any_password(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin']);
        $this->actingAs($admin)->put(route('users.update', $admin), $admin->only('name', 'role', 'email') + [
            'is_active' => '0', 'current_password' => 'password',
            'password' => 'UpdatedPassword123', 'password_confirmation' => 'UpdatedPassword123',
        ])->assertSessionHas('error');
        foreach (['password', 'password_confirmation', 'current_password'] as $field) {
            $this->assertNull(session()->getOldInput($field));
        }
        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_bcrypt_password_limit_applies_to_bytes(): void
    {
        config(['hashing.driver' => 'bcrypt']);
        $admin = User::factory()->create(['role' => 'superadmin']);
        $long = str_repeat('é', 36).'1';
        $this->actingAs($admin)->put(route('users.update', $admin), $admin->only('name', 'role', 'email') + [
            'current_password' => 'password', 'password' => $long, 'password_confirmation' => $long,
        ])->assertSessionHasErrors('password');
        $this->assertSame($admin->password, $admin->fresh()->password);
    }
}
