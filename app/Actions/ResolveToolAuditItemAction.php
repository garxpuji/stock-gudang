<?php

namespace App\Actions;

use App\Enums\AuditFollowupStatus;
use App\Enums\ToolCondition;
use App\Enums\ToolStatus;
use App\Models\Tool;
use App\Models\ToolAuditItem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ResolveToolAuditItemAction
{
    public function execute(ToolAuditItem $item, array $data, int $userId): ToolAuditItem
    {
        return DB::transaction(function () use ($item, $data, $userId): ToolAuditItem {
            $lockedItem = ToolAuditItem::whereKey($item->id)->lockForUpdate()->firstOrFail();

            if (! $lockedItem->followup_status->isPending()) {
                throw new \DomainException('Temuan audit ini sudah selesai ditindaklanjuti.');
            }

            $nextStatus = AuditFollowupStatus::from($data['followup_status']);
            if ($nextStatus === AuditFollowupStatus::NONE || $nextStatus === AuditFollowupStatus::OPEN) {
                throw new \DomainException('Pilih status tindak lanjut yang valid.');
            }

            $isFinal = ! $nextStatus->isPending();

            $lockedItem->update([
                'followup_status' => $nextStatus,
                'followup_notes' => $data['followup_notes'],
                'resolved_by_user_id' => $isFinal ? $userId : $lockedItem->resolved_by_user_id,
                'resolved_at' => $isFinal ? now() : null,
            ]);

            $lockedTool = Tool::whereKey($lockedItem->tool_id)->lockForUpdate()->firstOrFail();

            match ($nextStatus) {
                AuditFollowupStatus::IN_REPAIR => $lockedTool->update([
                    'status' => ToolStatus::MAINTENANCE,
                ]),
                AuditFollowupStatus::RESOLVED => $lockedTool->update([
                    'condition' => ToolCondition::GOOD,
                    'status' => $lockedTool->current_team_id !== null ? ToolStatus::ASSIGNED : ToolStatus::IN_WAREHOUSE,
                ]),
                AuditFollowupStatus::REPLACED, AuditFollowupStatus::WRITTEN_OFF => $lockedTool->update([
                    'status' => ToolStatus::RETIRED,
                    'current_team_id' => null,
                ]),
                default => null,
            };

            Cache::forget('nav.pending_tool_audit_issues');

            return $lockedItem->fresh(['tool', 'resolvedBy']);
        });
    }
}
