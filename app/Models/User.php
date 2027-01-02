<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_LABELS = [
        'staff_gudang' => 'Staf Gudang',
        'admin_gudang' => 'Admin Gudang',
        'auditor' => 'Auditor',
        'supervisor' => 'Supervisor',
        'manajemen' => 'Manajemen',
        'admin_integrasi' => 'Admin Integrasi',
        'superadmin' => 'Superadmin',
    ];

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'phone',
        'avatar',
        'is_active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function stockIns(): HasMany
    {
        return $this->hasMany(StockInTransaction::class, 'received_by_user_id');
    }

    public function stockOuts(): HasMany
    {
        return $this->hasMany(StockOutTransaction::class, 'dispatched_by_user_id');
    }

    public function returns(): HasMany
    {
        return $this->hasMany(ReturnTransaction::class, 'received_by_user_id');
    }

    public function resolvedDamagedGoods(): HasMany
    {
        return $this->hasMany(DamagedGood::class, 'resolved_by_user_id');
    }

    public function mutations(): HasMany
    {
        return $this->hasMany(StockMutation::class, 'system_operator_id');
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === 'superadmin';
    }

    public function isAdminGudang(): bool
    {
        return in_array($this->role, ['admin_gudang', 'superadmin'], true);
    }

    public function isStaffGudang(): bool
    {
        return $this->role === 'staff_gudang';
    }

    public function canAccessWarehouse(): bool
    {
        return $this->isAdminGudang() || $this->isStaffGudang();
    }

    public function canViewFieldInventory(): bool
    {
        return $this->isAdminGudang() || in_array($this->role, ['auditor', 'supervisor', 'manajemen'], true);
    }

    public function canAccessFieldMaster(): bool
    {
        return $this->isAdminGudang() || $this->role === 'admin_integrasi';
    }

    public function hasFieldHistory(): bool
    {
        return DB::table('field_logs')->where('actor_id', $this->id)->exists()
            || DB::table('field_technicians')->where('user_id', $this->id)->exists()
            || DB::table('stock_requests')->where('requester_user_id', $this->id)->exists()
            || DB::table('field_entries')->where('actor_id', $this->id)->exists()
            || DB::table('field_reports')->where('reviewed_by', $this->id)->exists()
            || DB::table('field_recoveries')->where('received_by', $this->id)->exists()
            || DB::table('field_audit_events')->where('actor_id', $this->id)->exists()
            || DB::table('field_audits')->where('checked_by', $this->id)->orWhere('proposed_by', $this->id)->exists()
            || DB::table('field_periods')->where('closed_by', $this->id)->exists();
    }

    public function homeRoute(): string
    {
        return match (true) {
            $this->canAccessWarehouse() => 'dashboard',
            $this->canViewFieldInventory() => 'field.index',
            $this->canAccessFieldMaster() => 'field-master.index',
            default => abort(403),
        };
    }

    public function getRoleLabelAttribute(): string
    {
        return self::ROLE_LABELS[$this->role] ?? 'Peran tidak dikenal';
    }

    public function canHandleStockRequests(): bool
    {
        return $this->isStaffGudang() || $this->isSuperAdmin();
    }

    public function stockRequestLogs(): HasMany
    {
        return $this->hasMany(StockRequestLog::class);
    }

    public function getRoleBadgeAttribute(): string
    {
        return match ($this->role) {
            'superadmin' => 'bg-purple-50 text-purple-700 border-purple-200',
            'admin_gudang' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            'staff_gudang' => 'bg-sky-50 text-sky-700 border-sky-200',
            default => 'bg-slate-50 text-slate-700 border-slate-200',
        };
    }
}
