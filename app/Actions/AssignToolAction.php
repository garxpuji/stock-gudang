<?php

namespace App\Actions;

use App\Enums\ToolAssignmentAction;
use App\Enums\ToolCondition;
use App\Enums\ToolStatus;
use App\Models\TechnicianTeam;
use App\Models\Tool;
use App\Models\ToolAssignment;
use App\Services\TransactionCodeGenerator;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class AssignToolAction
{
    public function execute(Tool $tool, array $data, int $operatorId): ToolAssignment
    {
        return DB::transaction(function () use ($tool, $data, $operatorId): ToolAssignment {
            $lockedTool = Tool::whereKey($tool->id)->lockForUpdate()->firstOrFail();

            if (in_array($lockedTool->status, [ToolStatus::LOST, ToolStatus::RETIRED], true)) {
                throw new \DomainException('Peralatan berstatus Hilang atau Afkir tidak dapat diserahkan ke tim.');
            }

            $targetTeam = TechnicianTeam::whereKey((int) $data['technician_team_id'])->firstOrFail();

            if (! $targetTeam->is_active) {
                throw new \DomainException("Tim '{$targetTeam->name}' sedang nonaktif.");
            }

            if ($lockedTool->current_team_id === $targetTeam->id && $lockedTool->status === ToolStatus::ASSIGNED) {
                throw new \DomainException("Peralatan ini sudah dipegang oleh {$targetTeam->name}.");
            }

            $fromTeamId = $lockedTool->current_team_id;
            $actionType = $fromTeamId !== null ? ToolAssignmentAction::TRANSFER : ToolAssignmentAction::ASSIGN;
            $condition = ToolCondition::from($data['condition_at_handover']);
            $assignedAt = ! empty($data['assigned_at']) ? Carbon::parse($data['assigned_at']) : now();

            $codePrefix = 'BAST-'.$assignedAt->format('Ym').'-';
            $assignmentCode = TransactionCodeGenerator::next($codePrefix, 'tool_assignments', 'assignment_code');

            $assignment = ToolAssignment::create([
                'assignment_code' => $assignmentCode,
                'tool_id' => $lockedTool->id,
                'technician_team_id' => $targetTeam->id,
                'from_team_id' => $fromTeamId,
                'action_type' => $actionType,
                'condition_at_handover' => $condition,
                'assigned_at' => $assignedAt,
                'operated_by_user_id' => $operatorId,
                'recipient_name' => $data['recipient_name'] ?? $targetTeam->leader_name,
                'notes' => $data['notes'] ?? null,
            ]);

            $lockedTool->update([
                'current_team_id' => $targetTeam->id,
                'status' => ToolStatus::ASSIGNED,
                'condition' => $condition,
            ]);

            return $assignment->load(['tool', 'team', 'fromTeam', 'operator']);
        });
    }
}
