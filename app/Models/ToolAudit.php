<?php

namespace App\Models;

use App\Enums\ToolAuditType;
use App\Support\SqlLike;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ToolAudit extends Model
{
    use HasFactory;

    protected $fillable = [
        'audit_code',
        'technician_team_id',
        'audited_by_user_id',
        'audited_at',
        'audit_type',
        'total_tools',
        'good_count',
        'issue_count',
        'missing_count',
        'summary_notes',
    ];

    protected function casts(): array
    {
        return [
            'audit_type' => ToolAuditType::class,
            'audited_at' => 'datetime',
            'total_tools' => 'integer',
            'good_count' => 'integer',
            'issue_count' => 'integer',
            'missing_count' => 'integer',
        ];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(TechnicianTeam::class, 'technician_team_id');
    }

    public function auditor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'audited_by_user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ToolAuditItem::class);
    }

    public function scopeSearch(Builder $query, string $term): Builder
    {
        $like = SqlLike::contains($term);

        return $query->where(function (Builder $q) use ($like) {
            $q->where('audit_code', 'like', $like)
                ->orWhere('summary_notes', 'like', $like)
                ->orWhereHas('team', function (Builder $tq) use ($like) {
                    $tq->where('name', 'like', $like)
                        ->orWhere('code', 'like', $like)
                        ->orWhere('leader_name', 'like', $like);
                });
        });
    }
}
