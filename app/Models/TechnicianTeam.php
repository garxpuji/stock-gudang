<?php

namespace App\Models;

use App\Enums\ToolStatus;
use App\Support\SqlLike;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class TechnicianTeam extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'name',
        'leader_name',
        'members',
        'area',
        'vehicle_plate',
        'phone',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** @return list<string> Coordinator first, then distinct members in their original order. */
    public function pickupNames(): array
    {
        $members = preg_split('/[,;\r\n]+/u', $this->members ?? '', flags: PREG_SPLIT_NO_EMPTY);

        return collect([$this->leader_name, ...$members])
            ->map(fn (string $name) => Str::squish($name))
            ->filter(fn (string $name) => $name !== '')
            ->uniqueStrict(fn (string $name) => Str::lower($name))
            ->values()->all();
    }

    public static function activeReturnerNames(): array
    {
        return self::active()->orderBy('id')->get(['leader_name', 'members'])
            ->flatMap(fn (self $team) => $team->pickupNames())
            ->uniqueStrict(fn (string $name) => Str::lower($name))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values()->all();
    }

    public function stockRequests(): HasMany
    {
        return $this->hasMany(StockRequest::class);
    }

    public function tools(): HasMany
    {
        return $this->hasMany(Tool::class, 'current_team_id');
    }

    public function activeTools(): HasMany
    {
        return $this->hasMany(Tool::class, 'current_team_id')
            ->whereIn('status', [ToolStatus::ASSIGNED->value, ToolStatus::MAINTENANCE->value, ToolStatus::DAMAGED->value]);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(ToolAssignment::class, 'technician_team_id');
    }

    public function audits(): HasMany
    {
        return $this->hasMany(ToolAudit::class, 'technician_team_id');
    }

    public function latestAudit(): HasOne
    {
        return $this->hasOne(ToolAudit::class, 'technician_team_id')->latestOfMany('audited_at');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeSearch(Builder $query, string $term): Builder
    {
        $like = SqlLike::contains($term);

        return $query->where(function (Builder $q) use ($like) {
            $q->where('code', 'like', $like)
                ->orWhere('name', 'like', $like)
                ->orWhere('leader_name', 'like', $like)
                ->orWhere('area', 'like', $like)
                ->orWhere('members', 'like', $like);
        });
    }
}
