<?php

namespace App\Models;

use App\Enums\RecipientType;
use App\Enums\StockRequestStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockRequest extends Model
{
    protected $fillable = [
        'recipient_type', 'technician_team_id', 'picked_up_by', 'recipient_department_or_team', 'recipient_phone',
        'reference_ticket_no', 'purpose', 'keterangan_pengeluaran',
    ];

    protected function casts(): array
    {
        return [
            'status' => StockRequestStatus::class,
            'recipient_type' => RecipientType::class,
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function technicianTeam(): BelongsTo
    {
        return $this->belongsTo(TechnicianTeam::class);
    }

    /** Recheck membership under the same transaction as the workflow transition. */
    public function verifyRecipient(?array $productIds = null): void
    {
        if ($this->recipient_type === RecipientType::KARYAWAN) {
            $this->technician_team_id = null;

            return;
        }

        if (DB::table('field_group_products')->whereIn('product_id', $productIds ?? $this->items->pluck('product_id'))
            ->orderBy('product_id')->lockForUpdate()->first()) {
            throw ValidationException::withMessages([
                'items' => 'Barang dengan batas pribadi harus diajukan oleh teknisi melalui Form PSB atau Central Ticketing.',
            ]);
        }

        if (! $this->technician_team_id && $this->status !== StockRequestStatus::DRAFT) {
            throw ValidationException::withMessages([
                'picked_up_by' => 'Permintaan lama belum terhubung ke tim. Minta staf membatalkan dan mengajukan ulang dengan pengambil dari tim aktif.',
            ]);
        }

        $team = $this->technicianTeam()->active()->lockForUpdate()->first();
        if (! $team || ! in_array($this->picked_up_by, $team->pickupNames(), true)) {
            throw ValidationException::withMessages([
                'picked_up_by' => 'Pengambil harus terdaftar sebagai koordinator atau anggota tim aktif. Minta admin memeriksa Master Tim Teknisi.',
            ]);
        }

        // Save a snapshot on submission. Later changes to the master must not rewrite history.
        if ($this->status === StockRequestStatus::DRAFT) {
            $this->recipient_department_or_team = $team->name;
            $this->recipient_phone = $team->phone;
        }
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(StockRequestItem::class)->orderBy('product_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(StockRequestLog::class)->orderBy('id');
    }

    public function stockOut(): HasOne
    {
        return $this->hasOne(StockOutTransaction::class);
    }

    public function record(?User $actor, ?string $note = null): void
    {
        if (! $actor && (! $this->field_account_id || $this->status !== StockRequestStatus::PENDING)) {
            throw new \LogicException('Aktor permintaan tidak tersedia.');
        }
        $this->save();
        $log = $this->logs()->create([
            'user_id' => $actor?->id,
            'field_account_id' => $actor ? null : $this->field_account_id,
            'status' => $this->status,
            'note' => $note,
        ]);
        if ($this->submitted_at !== null) {
            TelegramNotificationLog::enqueue($log);
        }
    }

    public function canEdit(User $user): bool
    {
        return $this->status === StockRequestStatus::DRAFT && $user->canHandleStockRequests()
            && $user->id === $this->created_by;
    }

    public function canReview(User $user): bool
    {
        return $this->status === StockRequestStatus::PENDING && $user->isAdminGudang()
            && $this->created_by !== $user->id && $this->requester_user_id !== $user->id
            && (! $this->technician_id || ! DB::table('field_technicians')->where('id', $this->technician_id)->where('user_id', $user->id)->exists());
    }

    public function canCancel(User $user): bool
    {
        return match ($this->status) {
            StockRequestStatus::DRAFT => $this->canEdit($user),
            StockRequestStatus::PENDING => $this->created_by === $user->id || ($this->technician_id && $user->isAdminGudang()),
            StockRequestStatus::APPROVED => $this->created_by === $user->id || $user->isAdminGudang(),
            default => false,
        };
    }
}
