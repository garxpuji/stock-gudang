<?php

namespace App\Models;

use App\Enums\RecipientType;
use App\Enums\StockRequestStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class StockRequest extends Model
{
    protected $fillable = [
        'recipient_type', 'picked_up_by', 'recipient_department_or_team', 'recipient_phone',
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

    public function record(User $actor, ?string $note = null): void
    {
        $this->save();
        $log = $this->logs()->create(['user_id' => $actor->id, 'status' => $this->status, 'note' => $note]);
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
            && $this->created_by !== $user->id;
    }

    public function canCancel(User $user): bool
    {
        return match ($this->status) {
            StockRequestStatus::DRAFT => $this->canEdit($user),
            StockRequestStatus::PENDING => $this->created_by === $user->id,
            StockRequestStatus::APPROVED => $this->created_by === $user->id || $user->isAdminGudang(),
            default => false,
        };
    }
}
