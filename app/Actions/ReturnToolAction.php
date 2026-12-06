<?php

namespace App\Actions;

use App\Enums\ToolAssignmentAction;
use App\Enums\ToolCondition;
use App\Enums\ToolStatus;
use App\Models\Tool;
use App\Models\ToolAssignment;
use App\Services\TransactionCodeGenerator;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ReturnToolAction
{
    public function execute(Tool $tool, array $data, int $operatorId): ToolAssignment
    {
        return DB::transaction(function () use ($tool, $data, $operatorId): ToolAssignment {
            $lockedTool = Tool::whereKey($tool->id)->lockForUpdate()->firstOrFail();

            if ($lockedTool->current_team_id === null) {
                throw new \DomainException('Peralatan ini sudah berada di gudang dan tidak sedang dipegang tim.');
            }

            $condition = ToolCondition::from($data['condition_at_handover']);
            $assignedAt = ! empty($data['assigned_at']) ? Carbon::parse($data['assigned_at']) : now();
            $fromTeamId = $lockedTool->current_team_id;

            $codePrefix = 'BAST-'.$assignedAt->format('Ym').'-';
            $assignmentCode = TransactionCodeGenerator::next($codePrefix, 'tool_assignments', 'assignment_code');

            $assignment = ToolAssignment::create([
                'assignment_code' => $assignmentCode,
                'tool_id' => $lockedTool->id,
                'technician_team_id' => null,
                'from_team_id' => $fromTeamId,
                'action_type' => ToolAssignmentAction::RETURN,
                'condition_at_handover' => $condition,
                'assigned_at' => $assignedAt,
                'operated_by_user_id' => $operatorId,
                'recipient_name' => $data['recipient_name'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            $nextStatus = match (true) {
                $condition === ToolCondition::BROKEN => ToolStatus::DAMAGED,
                ! empty($data['send_to_maintenance']) => ToolStatus::MAINTENANCE,
                default => ToolStatus::IN_WAREHOUSE,
            };

            $lockedTool->update([
                'current_team_id' => null,
                'status' => $nextStatus,
                'condition' => $condition,
            ]);

            return $assignment->load(['tool', 'fromTeam', 'operator']);
        });
    }
}
