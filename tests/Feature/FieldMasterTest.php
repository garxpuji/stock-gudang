<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\TechnicianTeam;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FieldMasterTest extends TestCase
{
    use RefreshDatabase;

    public function test_roles_separate_technicians_limits_and_account_mapping(): void
    {
        $index = route('field-master.index');
        $this->get($index)->assertRedirect(route('login'));
        foreach (['staff_gudang', 'auditor', 'supervisor', 'manajemen'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get($index)->assertForbidden();
        }
        $this->actingAs(User::factory()->create(['role' => 'admin_gudang']))->get($index)->assertOk()->assertSee('Tambah teknisi');
        $this->get($index.'?tab=accounts')->assertForbidden();
        $this->post(route('field-master.accounts.store'))->assertForbidden();
        $this->post(route('field-master.accounts.retire', 1))->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'admin_integrasi']))->get($index)->assertOk()->assertSee('Hubungkan akun');
        $this->get($index.'?tab=groups')->assertForbidden();
        $this->get($index.'?tab=technicians')->assertForbidden();
        $this->post(route('field-master.technicians.store'))->assertForbidden();
        $this->post(route('field-master.groups.store'))->assertForbidden();
        $this->put(route('field-master.groups.update', 1))->assertForbidden();
    }

    public function test_technician_versions_preserve_identity_and_employee_link(): void
    {
        $admin = User::factory()->create(['role' => 'admin_gudang']);
        $this->actingAs($admin);
        $team = TechnicianTeam::create(['name' => 'Tim uji', 'code' => 'T1', 'leader_name' => 'Koordinator']);
        $new = ['code' => 'A1', 'name' => 'Nama awal', 'user_id' => $admin->id, 'technician_team_id' => $team->id];
        $this->post(route('field-master.technicians.store'), $new)->assertSessionHasErrors('reason');
        $this->post(route('field-master.technicians.store'), $new + ['reason' => 'Registrasi'])->assertSessionHasNoErrors();
        $id = DB::table('field_technicians')->sole()->id;
        $this->get(route('field-master.index', ['edit' => $id]))->assertOk()->assertSee('Nama awal');
        $update = route('field-master.technicians.update', $id);
        $changes = ['name' => 'Nama baru', 'technician_team_id' => null, 'reason' => 'Perubahan data'];
        $this->put($update, $changes + ['user_id' => null])->assertSessionHasErrors('user_id');
        $this->put($update, $changes + ['code' => 'Lain'])->assertSessionHasErrors('code');
        $this->put($update, $changes)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('field_technicians', ['id' => $id, 'user_id' => $admin->id, 'code' => 'A1', 'technician_team_id' => null]);
        $this->get(route('field-master.index', ['tab' => 'history']))->assertOk()->assertSee('Nama awal')->assertSee('Nama baru')->assertSee('Perubahan data');
        $this->actingAs(User::factory()->create(['role' => 'admin_integrasi']))
            ->get(route('field-master.index', ['tab' => 'history']))->assertOk()->assertDontSee('Perubahan data');
    }

    public function test_account_periods_are_disjoint_and_case_sensitive_for_same_name_technicians(): void
    {
        $this->freezeSecond();
        $this->actingAs(User::factory()->create(['role' => 'superadmin']));
        $first = DB::table('field_technicians')->insertGetId(['code' => 'A', 'name' => 'Nama sama']);
        $second = DB::table('field_technicians')->insertGetId(['code' => 'B', 'name' => 'Nama sama']);
        $url = route('field-master.accounts.store');
        $mapping = ['source' => 'PSB', 'instance' => 'Branch', 'external_id' => 'Ab1', 'technician_id' => $first, 'reason' => 'Tautkan akun'];
        $this->post($url, $mapping + ['valid_from' => now()->subHour()->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
        $account = DB::table('field_accounts')->sole();
        $replace = ['technician_id' => $second] + $mapping;
        $this->post($url, $replace)->assertSessionHasErrors('external_id');
        $this->post($url, ['instance' => 'branch'] + $replace)->assertSessionHasNoErrors();
        $this->post($url, ['external_id' => 'ab1'] + $replace)->assertSessionHasNoErrors();
        $this->post($url, ['source' => 'MTC'] + $mapping)->assertSessionHasNoErrors();
        $this->get(route('field-master.index', ['tab' => 'accounts', 'edit' => $account->id]))->assertOk()->assertSee('Akhiri pemetaan');
        $this->post(route('field-master.accounts.retire', $account->id), ['reason' => 'Pergantian akun'])->assertSessionHasNoErrors();
        $this->post($url, $replace + ['valid_from' => now()->subMinute()->toDateTimeString()])->assertSessionHasErrors('external_id');
        $this->post($url, $replace)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('field_accounts', ['id' => $account->id, 'technician_id' => $first, 'active_key' => null, 'valid_until' => now()]);
        $this->assertDatabaseHas('field_accounts', ['technician_id' => $second, 'active_key' => $account->active_key, 'valid_from' => now()]);
        $this->assertDatabaseCount('field_accounts', 5);
        $this->get(route('field-master.index', ['tab' => 'history']))->assertOk()->assertSee('Pergantian akun');
    }

    public function test_group_members_are_additive_unique_and_share_one_unit_with_audited_limits(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin_gudang']));
        $category = Category::create(['code' => 'FO', 'name' => 'Kabel']);
        $meter = Unit::create(['name' => 'Meter', 'abbreviation' => 'm']);
        $roll = Unit::create(['name' => 'Rol', 'abbreviation' => 'rol']);
        $product = fn ($sku, $unit) => Product::create(['sku' => $sku, 'name' => $sku, 'unit_id' => $unit->id, 'category_id' => $category->id])->id;
        $a = $product('FO-A', $meter);
        $b = $product('FO-B', $meter);
        $c = $product('FO-C', $roll);
        $create = route('field-master.groups.store');
        $group = ['code' => 'FO', 'limit_qty' => '25.50', 'unit_id' => $meter->id, 'reason' => 'Batas pertama'];
        $this->post($create, $group)->assertSessionHasErrors('product_ids');
        $this->post($create, $group + ['product_ids' => [$a, $c]])->assertSessionHasErrors('product_ids');
        $this->post($create, $group + ['product_ids' => [$a]])->assertSessionHasNoErrors();
        $id = DB::table('field_groups')->sole()->id;
        $this->get(route('field-master.index', ['tab' => 'groups', 'edit' => $id]))->assertOk()->assertSee('FO-A')->assertSee('FO-B');
        $this->post($create, ['code' => 'Duplikat', 'product_ids' => [$a]] + $group)->assertSessionHasErrors('product_ids');
        $this->assertDatabaseCount('field_groups', 1);
        $update = route('field-master.groups.update', $id);
        $change = ['limit_qty' => '28', 'reason' => 'Ubah batas'];
        $this->put($update, $change + ['unit_id' => $roll->id])->assertSessionHasErrors('unit_id');
        $this->put($update, $change + ['product_ids' => [$c]])->assertSessionHasErrors('product_ids');
        $this->put($update, $change + ['product_ids' => [$b]])->assertSessionHasNoErrors();
        $this->put($update, ['limit_qty' => '30'] + $change)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('field_groups', ['id' => $id, 'limit_qty' => 30]);
        $this->assertDatabaseHas('field_group_products', ['group_id' => $id, 'product_id' => $a]);
        $this->assertDatabaseHas('field_group_products', ['group_id' => $id, 'product_id' => $b]);
        $this->assertDatabaseCount('field_logs', 3);
        $this->get(route('field-master.index', ['tab' => 'history']))->assertOk()->assertSee('Batas pertama')->assertSee('FO-A, FO-B');
    }
}
