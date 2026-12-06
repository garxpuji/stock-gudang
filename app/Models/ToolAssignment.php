<?php

namespace App\Models;

use App\Enums\ToolAssignmentAction;
use App\Enums\ToolCondition;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ToolAssignment extends Model
{
    use HasFactory;

    protected $fillable = [
        'assignment_code',
        'tool_id',
        'technician_team_id',
        'from_team_id',
        'action_type',
        'condition_at_handover',
        'assigned_at',
        'operated_by_user_id',
        'recipient_name',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'action_type' => ToolAssignmentAction::class,
            'condition_at_handover' => ToolCondition::class,
            'assigned_at' => 'datetime',
        ];
    }

    public function tool(): BelongsTo
    {
        return $this->belongsTo(Tool::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(TechnicianTeam::class, 'technician_team_id');
    }

    public function fromTeam(): BelongsTo
    {
        return $this->belongsTo(TechnicianTeam::class, 'from_team_id');
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'operated_by_user_id');
    }
}
