<?php

namespace App\Models;

use App\Enums\AuditFollowupStatus;
use App\Enums\AuditPresenceStatus;
use App\Enums\ToolCondition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ToolAuditItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'tool_audit_id',
        'tool_id',
        'presence_status',
        'condition_status',
        'photo_proof',
        'technical_notes',
        'followup_status',
        'followup_notes',
        'resolved_at',
        'resolved_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'presence_status' => AuditPresenceStatus::class,
            'condition_status' => ToolCondition::class,
            'followup_status' => AuditFollowupStatus::class,
            'resolved_at' => 'datetime',
        ];
    }

    public function audit(): BelongsTo
    {
        return $this->belongsTo(ToolAudit::class, 'tool_audit_id');
    }

    public function tool(): BelongsTo
    {
        return $this->belongsTo(Tool::class);
    }

    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by_user_id');
    }

    public function scopePendingFollowup(Builder $query): Builder
    {
        return $query->whereIn('followup_status', [
            AuditFollowupStatus::OPEN->value,
            AuditFollowupStatus::IN_REPAIR->value,
        ]);
    }
}
