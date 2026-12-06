<?php

namespace App\Actions;

use App\Enums\AuditFollowupStatus;
use App\Enums\AuditPresenceStatus;
use App\Enums\ToolAuditType;
use App\Enums\ToolCondition;
use App\Enums\ToolStatus;
use App\Models\TechnicianTeam;
use App\Models\Tool;
use App\Models\ToolAudit;
use App\Models\ToolAuditItem;
use App\Services\TransactionCodeGenerator;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class RecordToolAuditAction
{
    public function execute(array $data, array $photoPaths, int $auditorId): ToolAudit
    {
        return DB::transaction(function () use ($data, $photoPaths, $auditorId): ToolAudit {
            $team = TechnicianTeam::whereKey((int) $data['technician_team_id'])->firstOrFail();

            if (! $team->is_active) {
                throw new \DomainException("Tim '{$team->name}' berstatus nonaktif dan tidak dapat diaudit.");
            }

            $rawItems = $data['items'] ?? [];
            if (empty($rawItems)) {
                throw new \DomainException('Minimal satu peralatan harus diperiksa dalam sesi audit.');
            }

            $toolIds = collect($rawItems)->pluck('tool_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
            $lockedTools = Tool::whereIn('id', $toolIds)->lockForUpdate()->get()->keyBy('id');

            foreach ($toolIds as $toolId) {
                $tool = $lockedTools->get($toolId);
                if (! $tool || $tool->current_team_id !== $team->id) {
                    throw new \DomainException('Terdapat peralatan yang tidak terdaftar di bawah tanggung jawab tim ini.');
                }
            }

            $auditedAt = ! empty($data['audited_at']) ? Carbon::parse($data['audited_at']) : now();
            $codePrefix = 'AUD-'.$auditedAt->format('Ym').'-';
            $auditCode = TransactionCodeGenerator::next($codePrefix, 'tool_audits', 'audit_code');

            $audit = ToolAudit::create([
                'audit_code' => $auditCode,
                'technician_team_id' => $team->id,
                'audited_by_user_id' => $auditorId,
                'audited_at' => $auditedAt,
                'audit_type' => ToolAuditType::from($data['audit_type']),
                'summary_notes' => $data['summary_notes'] ?? null,
            ]);

            $goodCount = 0;
            $issueCount = 0;
            $missingCount = 0;

            foreach ($rawItems as $index => $itemData) {
                $tool = $lockedTools->get((int) $itemData['tool_id']);
                $presence = AuditPresenceStatus::from($itemData['presence_status']);
                $condition = $presence === AuditPresenceStatus::MISSING
                    ? null
                    : ToolCondition::from($itemData['condition_status']);

                if ($presence === AuditPresenceStatus::MISSING) {
                    $followup = AuditFollowupStatus::OPEN;
                    $missingCount++;
                } elseif ($presence !== AuditPresenceStatus::PRESENT || $condition !== ToolCondition::GOOD) {
                    $followup = AuditFollowupStatus::OPEN;
                    $issueCount++;
                } else {
                    $followup = AuditFollowupStatus::NONE;
                    $goodCount++;
                }

                ToolAuditItem::create([
                    'tool_audit_id' => $audit->id,
                    'tool_id' => $tool->id,
                    'presence_status' => $presence,
                    'condition_status' => $condition,
                    'photo_proof' => $photoPaths[$index] ?? null,
                    'technical_notes' => $itemData['technical_notes'] ?? null,
                    'followup_status' => $followup,
                ]);

                $toolUpdates = ['last_audited_at' => $auditedAt];

                if ($presence === AuditPresenceStatus::MISSING) {
                    $toolUpdates['status'] = ToolStatus::LOST;
                } else {
                    $toolUpdates['condition'] = $condition;

                    if ($condition === ToolCondition::BROKEN) {
                        $toolUpdates['status'] = ToolStatus::DAMAGED;
                    } elseif ($presence === AuditPresenceStatus::IN_SERVICE) {
                        $toolUpdates['status'] = ToolStatus::MAINTENANCE;
                    } else {
                        $toolUpdates['status'] = ToolStatus::ASSIGNED;
                    }
                }

                $tool->update($toolUpdates);
            }

            $audit->update([
                'total_tools' => count($rawItems),
                'good_count' => $goodCount,
                'issue_count' => $issueCount,
                'missing_count' => $missingCount,
            ]);

            Cache::forget('nav.pending_tool_audit_issues');

            return $audit->load(['team', 'auditor', 'items.tool']);
        });
    }
}
