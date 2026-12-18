<?php

namespace App\Enums;

enum StockRequestStatus: string
{
    case DRAFT = 'DRAFT';
    case PENDING = 'PENDING';
    case APPROVED = 'APPROVED';
    case REJECTED = 'REJECTED';
    case COMPLETED = 'COMPLETED';
    case CANCELLED = 'CANCELLED';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Draft',
            self::PENDING => 'Menunggu persetujuan',
            self::APPROVED => 'Siap diserahkan',
            self::REJECTED => 'Ditolak',
            self::COMPLETED => 'Selesai',
            self::CANCELLED => 'Dibatalkan',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::DRAFT, self::CANCELLED => 'bg-slate-100 text-slate-700',
            self::PENDING => 'bg-amber-50 text-amber-900',
            self::APPROVED => 'bg-emerald-50 text-emerald-800',
            self::REJECTED => 'bg-rose-50 text-rose-800',
            self::COMPLETED => 'bg-sky-50 text-sky-800',
        };
    }
}
