<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class UserControllerTest extends TestCase
{
    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate:fresh', ['--database' => 'mariadb']);
        $this->seed([UserSeeder::class]);
        $this->admin = User::where('email', 'tegar@gayuhmedia.id')->firstOrFail();
    }

    public function test_users_index_renders_successfully(): void
    {
        $response = $this->actingAs($this->admin)->get(route('users.index'));
        $response->assertStatus(200);
        $response->assertSee('Kelola Pengguna Sistem');
        $response->assertSee($this->admin->name);
        $response->assertSee('Total Akun');
    }

    public function test_users_create_form_renders_successfully(): void
    {
        $response = $this->actingAs($this->admin)->get(route('users.create'));
        $response->assertStatus(200);
        $response->assertSee('Tambah Pengguna Baru');
        $response->assertSee('Alamat Email (Login)');
        $response->assertSee('Konfirmasi Kata Sandi Superadmin Anda');
    }

    public function test_user_can_be_stored(): void
    {
        $payload = [
            'name' => 'Teknisi Baru',
            'email' => 'teknisi@gayuhmedia.id',
            'phone' => '089912345678',
            'role' => 'admin_gudang',
            'password' => 'Secret12345',
            'password_confirmation' => 'Secret12345',
            'is_active' => '1',
            'current_password' => 'password',
        ];

        $response = $this->actingAs($this->admin)->post(route('users.store'), $payload);
        $response->assertRedirect(route('users.index'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('users', [
            'email' => 'teknisi@gayuhmedia.id',
            'name' => 'Teknisi Baru',
            'role' => 'admin_gudang',
            'is_active' => 1,
        ]);
    }

    public function test_user_edit_form_renders_successfully(): void
    {
        $targetUser = User::where('email', 'gudang@gayuhmedia.id')->firstOrFail();

        $response = $this->actingAs($this->admin)->get(route('users.edit', $targetUser));
        $response->assertStatus(200);
        $response->assertSee('Edit Data Pengguna');
        $response->assertSee($targetUser->email);
    }

    public function test_user_can_be_updated(): void
    {
        $targetUser = User::where('email', 'gudang@gayuhmedia.id')->firstOrFail();

        $payload = [
            'name' => 'Aris Munandar Senior',
            'email' => 'aris.senior@gayuhmedia.id',
            'phone' => '081377889911',
            'role' => 'superadmin',
            'password' => '',
            'password_confirmation' => '',
            'is_active' => '1',
            'current_password' => 'password',
        ];

        $response = $this->actingAs($this->admin)->put(route('users.update', $targetUser), $payload);
        $response->assertRedirect(route('users.index'));
        $response->assertSessionHas('success');

        $targetUser->refresh();
        $this->assertEquals('Aris Munandar Senior', $targetUser->name);
        $this->assertEquals('aris.senior@gayuhmedia.id', $targetUser->email);
        $this->assertEquals('superadmin', $targetUser->role);
    }

    public function test_cannot_delete_logged_in_user(): void
    {
        $response = $this->actingAs($this->admin)->delete(route('users.destroy', $this->admin));
        $response->assertSessionHas('error');

        $this->assertDatabaseHas('users', [
            'id' => $this->admin->id,
        ]);
    }

    public function test_user_can_be_deleted(): void
    {
        $targetUser = User::where('email', 'gudang@gayuhmedia.id')->firstOrFail();

        $response = $this->actingAs($this->admin)->delete(route('users.destroy', $targetUser), [
            'current_password' => 'password',
        ]);
        $response->assertRedirect(route('users.index'));
        $response->assertSessionHas('success');

        $this->assertDatabaseMissing('users', [
            'id' => $targetUser->id,
        ]);
    }

    public function test_inactive_user_cannot_login(): void
    {
        $targetUser = User::where('email', 'gudang@gayuhmedia.id')->firstOrFail();
        $targetUser->update(['is_active' => false]);

        $response = $this->post(route('login'), [
            'email' => $targetUser->email,
            'password' => 'password',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_non_admin_user_cannot_access_user_management(): void
    {
        $adminGudang = User::where('email', 'admin@gayuhmedia.id')->firstOrFail();

        $this->actingAs($adminGudang)->get(route('users.index'))->assertStatus(403);
        $this->actingAs($adminGudang)->post(route('users.store'), [])->assertStatus(403);

        $staff = User::create([
            'name' => 'Staff Biasa',
            'email' => 'staff@gayuhmedia.id',
            'role' => 'staff_gudang',
            'password' => Hash::make('Password1234'),
            'is_active' => true,
        ]);

        $this->actingAs($staff)->get(route('users.index'))->assertStatus(403);
    }

    public function test_user_password_enforces_complexity_and_length_bounds(): void
    {
        // Terlalu pendek (< 10)
        $this->actingAs($this->admin)->post(route('users.store'), [
            'name' => 'Staff Password Pendek',
            'email' => 'short@gayuhmedia.id',
            'role' => 'staff_gudang',
            'password' => 'Short123',
            'password_confirmation' => 'Short123',
            'is_active' => '1',
            'current_password' => 'password',
        ])->assertSessionHasErrors('password');

        // Tanpa angka
        $this->actingAs($this->admin)->post(route('users.store'), [
            'name' => 'Staff Tanpa Angka',
            'email' => 'no-digit@gayuhmedia.id',
            'role' => 'staff_gudang',
            'password' => 'OnlyLettersPass',
            'password_confirmation' => 'OnlyLettersPass',
            'is_active' => '1',
            'current_password' => 'password',
        ])->assertSessionHasErrors('password');

        // Terlalu panjang (> 128)
        $tooLong = str_repeat('a1', 65);
        $this->actingAs($this->admin)->post(route('users.store'), [
            'name' => 'Staff Terlalu Panjang',
            'email' => 'long@gayuhmedia.id',
            'role' => 'staff_gudang',
            'password' => $tooLong,
            'password_confirmation' => $tooLong,
            'is_active' => '1',
            'current_password' => 'password',
        ])->assertSessionHasErrors('password');

        $this->assertDatabaseMissing('users', ['email' => 'short@gayuhmedia.id']);
        $this->assertDatabaseMissing('users', ['email' => 'no-digit@gayuhmedia.id']);
        $this->assertDatabaseMissing('users', ['email' => 'long@gayuhmedia.id']);
    }

    public function test_user_management_requires_valid_current_password_for_sensitive_changes(): void
    {
        $responseStore = $this->actingAs($this->admin)->post(route('users.store'), [
            'name' => 'Tanpa Verifikasi',
            'email' => 'noverify@gayuhmedia.id',
            'role' => 'staff_gudang',
            'password' => 'Secret12345',
            'password_confirmation' => 'Secret12345',
            'is_active' => '1',
            'current_password' => 'wrong-password',
        ]);

        $responseStore->assertSessionHasErrors('current_password');
        $this->assertDatabaseMissing('users', ['email' => 'noverify@gayuhmedia.id']);

        $targetUser = User::where('email', 'gudang@gayuhmedia.id')->firstOrFail();

        $responseUpdate = $this->actingAs($this->admin)->put(route('users.update', $targetUser), [
            'name' => $targetUser->name,
            'email' => $targetUser->email,
            'role' => 'superadmin',
            'is_active' => '1',
            'current_password' => 'wrong-password',
        ]);

        $responseUpdate->assertSessionHasErrors('current_password');
        $this->assertEquals('admin_gudang', $targetUser->fresh()->role);
    }

    #[TestWith(['auditor', 'field.index'])]
    #[TestWith(['supervisor', 'field.index'])]
    #[TestWith(['manajemen', 'field.index'])]
    #[TestWith(['admin_integrasi', 'field-master.index'])]
    public function test_field_roles_land_on_their_own_screen_and_cannot_use_warehouse_routes(string $role, string $home): void
    {
        $user = User::factory()->create(['role' => $role]);
        $this->withSession(['url.intended' => route('products.index')])->post(route('login'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirectToRoute($home)->assertSessionMissing('url.intended');

        $this->get(route('login'))->assertRedirectToRoute($home);
        $this->get(route('dashboard'))->assertRedirectToRoute($home);
        $this->get('/dashboard')->assertRedirectToRoute($home);
        $this->get(route('products.index'))->assertForbidden();
        $this->post(route('stock-requests.store'))->assertForbidden();
        $this->post(route('field-master.groups.store'))->assertForbidden();
        $this->post(route('users.store'))->assertForbidden();

        $response = $this->get(route($home))->assertOk()
            ->assertDontSee(route('products.index'))->assertDontSee(route('stock-in.create'))
            ->assertDontSee(route('stock-requests.index'))->assertDontSee(route('returns.index'))
            ->assertDontSee('Dashboard Logistik')->assertSee(route('logout'));

        if ($role === 'admin_integrasi') {
            $response->assertSee('Teknisi dan limit')->assertDontSee('Saldo dan pemakaian')->assertDontSee('Audit Barang');
            $this->get(route('field.index'))->assertForbidden();
            $this->get(route('field-audits.index'))->assertForbidden();
        } else {
            $response->assertSee('Saldo dan pemakaian')->assertSee('Audit Barang')->assertDontSee('Teknisi dan limit');
            $this->get(route('field-master.index'))->assertForbidden();
            $this->get(route('field-audits.index'))->assertOk();
        }
    }

    public function test_staff_see_recoveries_but_not_audit_or_limit_management(): void
    {
        $staff = User::factory()->create(['role' => 'staff_gudang']);
        $this->actingAs($staff)->get(route('dashboard'))->assertOk()
            ->assertSee(route('field.recoveries'))->assertDontSee(route('field-audits.index'))
            ->assertDontSee(route('field-master.index'));
        $this->get(route('field-audits.index'))->assertForbidden();
        $this->get(route('field-master.index'))->assertForbidden();
        $this->get(route('field.index'))->assertForbidden();
    }

    public function test_superadmin_can_grant_and_change_field_roles_with_auditable_history(): void
    {
        $this->actingAs($this->admin);
        $form = $this->get(route('users.create'))->assertOk();
        foreach (['auditor', 'supervisor', 'manajemen', 'admin_integrasi'] as $role) {
            $form->assertSee('value="'.$role.'"', false);
            $this->post(route('users.store'), [
                'name' => 'Pengguna '.$role,
                'email' => $role.'@example.com',
                'role' => $role,
                'password' => 'Secret12345',
                'password_confirmation' => 'Secret12345',
                'current_password' => 'password',
            ])->assertSessionHasNoErrors()->assertRedirectToRoute('users.index');
            $this->assertDatabaseHas('users', ['email' => $role.'@example.com', 'role' => $role]);
        }
        $this->get(route('users.index', ['role' => 'auditor']))->assertSee('auditor@example.com')->assertDontSee('supervisor@example.com');
        $target = User::where('email', 'auditor@example.com')->firstOrFail();
        $payload = ['name' => $target->name, 'email' => $target->email, 'role' => 'supervisor'];
        $this->put(route('users.update', $target), $payload)->assertSessionHasErrors('current_password');
        $this->assertSame('auditor', $target->fresh()->role);
        $this->put(route('users.update', $target), $payload + ['current_password' => 'password'])->assertSessionHasNoErrors();
        $this->assertSame('supervisor', $target->fresh()->role);

        $entries = DB::table('field_logs')->where('actor_id', $this->admin->id)
            ->where('action', 'ROLE_CHANGED')->orderBy('id')->pluck('details');
        $this->assertCount(5, $entries);
        $change = json_decode($entries->last(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($target->id, $change['target_user_id']);
        $this->assertSame('auditor', $change['old_role']);
        $this->assertSame('supervisor', $change['new_role']);
        $this->assertStringNotContainsString('password', $entries->implode(''));
    }

    public function test_an_account_with_field_activity_is_deactivated_instead_of_deleted(): void
    {
        $auditor = User::factory()->create(['role' => 'auditor']);
        DB::table('field_logs')->insert(['actor_id' => $auditor->id, 'action' => 'EXPORT', 'details' => '{}']);
        $this->actingAs($this->admin)->delete(route('users.destroy', $auditor), [
            'current_password' => 'password',
        ])->assertRedirectToRoute('users.index');
        $this->assertFalse($auditor->fresh()->is_active);
        $this->assertDatabaseHas('field_logs', ['actor_id' => $auditor->id, 'action' => 'EXPORT']);
        $this->assertDatabaseHas('field_logs', ['actor_id' => $this->admin->id, 'action' => 'ACCOUNT_STATUS_CHANGED']);
    }

    public function test_superadmin_can_create_staff_gudang_user(): void
    {
        $response = $this->actingAs($this->admin)->post(route('users.store'), [
            'name' => 'Staf Loket',
            'email' => 'staf.loket@gayuhmedia.id',
            'role' => 'staff_gudang',
            'password' => 'Secret12345',
            'password_confirmation' => 'Secret12345',
            'is_active' => '1',
            'current_password' => 'password',
        ]);

        $response->assertRedirect(route('users.index'));
        $this->assertDatabaseHas('users', [
            'email' => 'staf.loket@gayuhmedia.id',
            'role' => 'staff_gudang',
        ]);
    }
}
