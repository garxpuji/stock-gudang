<?php

namespace Tests\Feature;

use App\Enums\AuditFollowupStatus;
use App\Enums\AuditPresenceStatus;
use App\Enums\ToolAuditType;
use App\Enums\ToolCategory;
use App\Enums\ToolCondition;
use App\Enums\ToolStatus;
use App\Models\TechnicianTeam;
use App\Models\Tool;
use App\Models\ToolAssignment;
use App\Models\ToolAudit;
use App\Models\ToolAuditItem;
use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ToolAuditTest extends TestCase
{
    protected User $admin;

    protected User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate:fresh', ['--database' => 'mariadb']);
        $this->seed([UserSeeder::class]);
        $this->admin = User::where('email', 'admin@gayuhmedia.id')->firstOrFail();
        $this->staff = User::create([
            'name' => 'Staff Gudang Uji',
            'email' => 'staff@gayuhmedia.id',
            'password' => Hash::make('password'),
            'role' => 'staff_gudang',
            'is_active' => true,
        ]);
    }

    public function test_technician_team_crud_and_delete_guard(): void
    {
        $this->actingAs($this->admin)
            ->get(route('technician-teams.index'))
            ->assertOk()
            ->assertSee('Master Tim Teknisi');

        $this->actingAs($this->admin)
            ->post(route('technician-teams.store'), [
                'code' => 'TIM-PSB-01',
                'name' => 'Tim PSB Utara 01',
                'leader_name' => 'Rizky Saputra',
                'members' => 'Rizky, Dedi',
                'area' => 'Utara',
                'vehicle_plate' => 'B 4321 GMI',
                'phone' => '08123456789',
                'is_active' => '1',
            ])
            ->assertRedirect(route('technician-teams.index'));

        $team = TechnicianTeam::where('code', 'TIM-PSB-01')->firstOrFail();

        $this->actingAs($this->admin)
            ->put(route('technician-teams.update', $team), [
                'code' => 'TIM-PSB-01',
                'name' => 'Tim PSB Utara 01 Revisi',
                'leader_name' => 'Rizky Saputra',
                'area' => 'Utara & Timur',
                'is_active' => '1',
            ])
            ->assertRedirect(route('technician-teams.index'));

        $this->assertDatabaseHas('technician_teams', [
            'id' => $team->id,
            'name' => 'Tim PSB Utara 01 Revisi',
        ]);

        Tool::create([
            'asset_code' => 'TL-0001',
            'name' => 'Tang Potong Knipex',
            'category' => ToolCategory::HAND_TOOLS,
            'status' => ToolStatus::ASSIGNED,
            'condition' => ToolCondition::GOOD,
            'current_team_id' => $team->id,
        ]);

        // Team holding tools must not be deleted
        $this->actingAs($this->admin)
            ->delete(route('technician-teams.destroy', $team))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseHas('technician_teams', ['id' => $team->id]);
    }

    public function test_tool_lifecycle_assign_transfer_return_and_bast_pdf(): void
    {
        $teamA = TechnicianTeam::create([
            'code' => 'TIM-A',
            'name' => 'Tim Backbone A',
            'leader_name' => 'Andi',
            'is_active' => true,
        ]);

        $teamB = TechnicianTeam::create([
            'code' => 'TIM-B',
            'name' => 'Tim Maintenance B',
            'leader_name' => 'Bagus',
            'is_active' => true,
        ]);

        $this->actingAs($this->admin)
            ->post(route('tools.store'), [
                'name' => 'Fusion Splicer Fujikura 90S+',
                'category' => ToolCategory::SPLICER->value,
                'brand' => 'Fujikura',
                'model' => '90S+',
                'serial_number' => 'FJK-90S-001',
                'condition' => ToolCondition::GOOD->value,
                'current_team_id' => $teamA->id,
                'purchase_price' => 45000000,
            ])
            ->assertRedirect();

        $tool = Tool::where('serial_number', 'FJK-90S-001')->firstOrFail();
        $this->assertSame('TL-0001', $tool->asset_code);
        $this->assertSame(ToolStatus::ASSIGNED, $tool->status);
        $this->assertSame($teamA->id, $tool->current_team_id);
        $this->assertDatabaseCount('tool_assignments', 1);

        // Transfer from Tim A to Tim B
        $this->actingAs($this->staff)
            ->post(route('tools.assign', $tool), [
                'technician_team_id' => $teamB->id,
                'condition_at_handover' => ToolCondition::GOOD->value,
                'recipient_name' => 'Bagus',
                'notes' => 'Dipindah untuk pekerjaan splice backbone.',
            ])
            ->assertRedirect(route('tools.show', $tool));

        $tool->refresh();
        $this->assertSame($teamB->id, $tool->current_team_id);

        $transfer = ToolAssignment::latest('id')->firstOrFail();
        $this->assertSame($teamA->id, $transfer->from_team_id);
        $this->assertSame($teamB->id, $transfer->technician_team_id);

        // Stream BAST PDF
        $this->actingAs($this->staff)
            ->get(route('tool-assignments.print', $transfer))
            ->assertOk();

        // Return to warehouse with maintenance flag
        $this->actingAs($this->staff)
            ->post(route('tools.return', $tool), [
                'condition_at_handover' => ToolCondition::NEEDS_MAINTENANCE->value,
                'send_to_maintenance' => '1',
                'notes' => 'Elektroda perlu diganti.',
            ])
            ->assertRedirect(route('tools.show', $tool));

        $tool->refresh();
        $this->assertNull($tool->current_team_id);
        $this->assertSame(ToolStatus::MAINTENANCE, $tool->status);
        $this->assertSame(ToolCondition::NEEDS_MAINTENANCE, $tool->condition);
    }

    public function test_tool_can_only_be_deleted_from_the_edit_page_when_unheld_and_never_audited(): void
    {
        $team = TechnicianTeam::factory()->create();
        $tool = Tool::create([
            'asset_code' => 'ALT-HAPUS', 'name' => 'OPM Uji', 'category' => ToolCategory::MEASUREMENT,
            'status' => ToolStatus::ASSIGNED, 'condition' => ToolCondition::GOOD, 'current_team_id' => $team->id,
        ]);
        $this->actingAs($this->admin);

        $this->get(route('tools.edit', $tool))->assertOk()->assertDontSee('Hapus Alat')->assertSee('masih dipegang oleh tim');
        $this->delete(route('tools.destroy', $tool))->assertSessionHas('error');
        $this->assertModelExists($tool);

        $tool->update(['status' => ToolStatus::IN_WAREHOUSE, 'current_team_id' => null]);
        $audit = ToolAudit::create([
            'audit_code' => 'AUD-UJI', 'technician_team_id' => $team->id, 'audited_by_user_id' => $this->admin->id,
            'audit_type' => ToolAuditType::cases()[0], 'audited_at' => now(),
        ]);
        $auditItem = ToolAuditItem::create([
            'tool_audit_id' => $audit->id, 'tool_id' => $tool->id, 'presence_status' => AuditPresenceStatus::cases()[0],
        ]);
        $this->get(route('tools.edit', $tool))->assertOk()->assertDontSee('Hapus Alat')->assertSee('riwayat audit');
        $this->delete(route('tools.destroy', $tool))->assertSessionHas('error');
        $this->assertModelExists($tool);

        $auditItem->delete();
        $this->get(route('tools.edit', $tool))->assertOk()->assertSee('Hapus Alat');
        $this->actingAs($this->staff)->delete(route('tools.destroy', $tool))->assertForbidden();
        $this->assertModelExists($tool);
        $this->actingAs($this->admin)->delete(route('tools.destroy', $tool))->assertRedirect(route('tools.index'));
        $this->assertModelMissing($tool);
    }

    public function test_audit_requires_photo_for_damaged_or_maintenance_tools_and_syncs_status(): void
    {
        Storage::fake('local');

        $team = TechnicianTeam::create([
            'code' => 'TIM-PSB-02',
            'name' => 'Tim PSB Selatan 02',
            'leader_name' => 'Hendra',
            'is_active' => true,
        ]);

        $splicer = Tool::create([
            'asset_code' => 'TL-0010',
            'name' => 'Fusion Splicer Sumitomo',
            'category' => ToolCategory::SPLICER,
            'serial_number' => 'SMT-001',
            'status' => ToolStatus::ASSIGNED,
            'condition' => ToolCondition::GOOD,
            'current_team_id' => $team->id,
        ]);

        $cleaver = Tool::create([
            'asset_code' => 'TL-0011',
            'name' => 'Fiber Cleaver CT50',
            'category' => ToolCategory::CLEAVER,
            'status' => ToolStatus::ASSIGNED,
            'condition' => ToolCondition::GOOD,
            'current_team_id' => $team->id,
        ]);

        $pliers = Tool::create([
            'asset_code' => 'TL-0012',
            'name' => 'Tang Potong 6 Inch',
            'category' => ToolCategory::HAND_TOOLS,
            'status' => ToolStatus::ASSIGNED,
            'condition' => ToolCondition::GOOD,
            'current_team_id' => $team->id,
        ]);

        // JSON team-tools endpoint returns all 3 tools
        $this->actingAs($this->staff)
            ->getJson(route('tool-audits.team-tools', $team))
            ->assertOk()
            ->assertJsonCount(3, 'tools');

        // Reject NEEDS_MAINTENANCE without photo proof
        $this->actingAs($this->staff)
            ->post(route('tool-audits.store'), [
                'technician_team_id' => $team->id,
                'audit_type' => ToolAuditType::MONTHLY->value,
                'items' => [
                    [
                        'tool_id' => $splicer->id,
                        'presence_status' => AuditPresenceStatus::PRESENT->value,
                        'condition_status' => ToolCondition::NEEDS_MAINTENANCE->value,
                        'technical_notes' => 'Arc count tinggi',
                    ],
                ],
            ])
            ->assertSessionHasErrors(['items.0.photo_proof']);

        // Reject BROKEN without photo proof
        $this->actingAs($this->staff)
            ->post(route('tool-audits.store'), [
                'technician_team_id' => $team->id,
                'audit_type' => ToolAuditType::MONTHLY->value,
                'items' => [
                    [
                        'tool_id' => $cleaver->id,
                        'presence_status' => AuditPresenceStatus::PRESENT->value,
                        'condition_status' => ToolCondition::BROKEN->value,
                    ],
                ],
            ])
            ->assertSessionHasErrors(['items.0.photo_proof']);

        // Submit valid full audit: 1 GOOD (no photo), 1 BROKEN (with photo), 1 MISSING (no photo)
        $fakePhoto = UploadedFile::fake()->image('cleaver-rusak.jpg', 640, 480);

        $response = $this->actingAs($this->staff)
            ->post(route('tool-audits.store'), [
                'technician_team_id' => $team->id,
                'audit_type' => ToolAuditType::MONTHLY->value,
                'summary_notes' => 'Audit rutin awal bulan',
                'items' => [
                    [
                        'tool_id' => $splicer->id,
                        'presence_status' => AuditPresenceStatus::PRESENT->value,
                        'condition_status' => ToolCondition::GOOD->value,
                        'technical_notes' => 'Arc count 1.150, normal',
                    ],
                    [
                        'tool_id' => $cleaver->id,
                        'presence_status' => AuditPresenceStatus::PRESENT->value,
                        'condition_status' => ToolCondition::BROKEN->value,
                        'photo_proof' => $fakePhoto,
                        'technical_notes' => 'Tuas pemotong patah',
                    ],
                    [
                        'tool_id' => $pliers->id,
                        'presence_status' => AuditPresenceStatus::MISSING->value,
                        'technical_notes' => 'Tertinggal di lokasi pelanggan',
                    ],
                ],
            ]);

        $audit = ToolAudit::firstOrFail();
        $response->assertRedirect(route('tool-audits.show', $audit));

        $this->assertSame(3, $audit->total_tools);
        $this->assertSame(1, $audit->good_count);
        $this->assertSame(1, $audit->issue_count);
        $this->assertSame(1, $audit->missing_count);

        $splicer->refresh();
        $cleaver->refresh();
        $pliers->refresh();

        $this->assertSame(ToolStatus::ASSIGNED, $splicer->status);
        $this->assertSame(ToolStatus::DAMAGED, $cleaver->status);
        $this->assertSame(ToolCondition::BROKEN, $cleaver->condition);
        $this->assertSame(ToolStatus::LOST, $pliers->status);

        $brokenItem = ToolAuditItem::where('tool_id', $cleaver->id)->firstOrFail();
        $this->assertNotNull($brokenItem->photo_proof);
        Storage::disk('local')->assertExists($brokenItem->photo_proof);

        // Authorized photo streaming works
        $this->actingAs($this->staff)
            ->get(route('tool-audits.items.photo', $brokenItem))
            ->assertOk();

        // Staff cannot resolve finding (403)
        $this->actingAs($this->staff)
            ->post(route('tool-audits.items.resolve', $brokenItem), [
                'followup_status' => AuditFollowupStatus::RESOLVED->value,
                'followup_notes' => 'Sudah diperbaiki',
            ])
            ->assertForbidden();

        // Admin resolves finding -> tool returns to GOOD & ASSIGNED
        $this->actingAs($this->admin)
            ->post(route('tool-audits.items.resolve', $brokenItem), [
                'followup_status' => AuditFollowupStatus::RESOLVED->value,
                'followup_notes' => 'Tuas pemotong sudah diganti di vendor.',
            ])
            ->assertRedirect(route('tool-audits.show', $audit));

        $brokenItem->refresh();
        $cleaver->refresh();
        $this->assertSame(AuditFollowupStatus::RESOLVED, $brokenItem->followup_status);
        $this->assertSame(ToolStatus::ASSIGNED, $cleaver->status);
        $this->assertSame(ToolCondition::GOOD, $cleaver->condition);

        // Audit detail PDF and Excel/PDF exports work
        $this->actingAs($this->staff)->get(route('tool-audits.print', $audit))->assertOk();
        $this->actingAs($this->staff)->get(route('export.tools', ['type' => 'excel']))->assertOk();
        $this->actingAs($this->staff)->get(route('export.tools', ['type' => 'pdf']))->assertOk();
        $this->actingAs($this->staff)->get(route('export.tool-audits', ['type' => 'excel']))->assertOk();
        $this->actingAs($this->staff)->get(route('export.tool-audits', ['type' => 'pdf']))->assertOk();
    }

    public function test_rbac_blocks_staff_from_master_teams_and_tool_write_routes(): void
    {
        $this->actingAs($this->staff)->get(route('technician-teams.index'))->assertForbidden();
        $this->actingAs($this->staff)->get(route('tools.create'))->assertForbidden();
        $this->actingAs($this->staff)->get(route('tools.index'))->assertOk();
        $this->actingAs($this->staff)->get(route('tool-audits.index'))->assertOk();
        $this->actingAs($this->staff)->get(route('tool-audits.create'))->assertOk();
    }
}
