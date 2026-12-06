<?php

namespace App\Models;

use App\Enums\ToolCategory;
use App\Enums\ToolCondition;
use App\Enums\ToolStatus;
use App\Support\SqlLike;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tool extends Model
{
    use HasFactory;

    protected $fillable = [
        'asset_code',
        'name',
        'category',
        'brand',
        'model',
        'serial_number',
        'status',
        'condition',
        'current_team_id',
        'purchase_date',
        'purchase_price',
        'calibration_due_at',
        'last_audited_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'category' => ToolCategory::class,
            'status' => ToolStatus::class,
            'condition' => ToolCondition::class,
            'purchase_date' => 'date',
            'purchase_price' => 'decimal:2',
            'calibration_due_at' => 'date',
            'last_audited_at' => 'datetime',
        ];
    }

    public function currentTeam(): BelongsTo
    {
        return $this->belongsTo(TechnicianTeam::class, 'current_team_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(ToolAssignment::class)->latest('assigned_at');
    }

    public function auditItems(): HasMany
    {
        return $this->hasMany(ToolAuditItem::class)->latest('id');
    }

    public function isCalibrationOverdue(): bool
    {
        return $this->calibration_due_at !== null && $this->calibration_due_at->isPast();
    }

    public function scopeSearch(Builder $query, string $term): Builder
    {
        $like = SqlLike::contains($term);

        return $query->where(function (Builder $q) use ($like) {
            $q->where('asset_code', 'like', $like)
                ->orWhere('name', 'like', $like)
                ->orWhere('brand', 'like', $like)
                ->orWhere('model', 'like', $like)
                ->orWhere('serial_number', 'like', $like)
                ->orWhereHas('currentTeam', function (Builder $tq) use ($like) {
                    $tq->where('name', 'like', $like)
                        ->orWhere('code', 'like', $like);
                });
        });
    }
}
