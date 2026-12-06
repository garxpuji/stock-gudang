<?php

namespace App\Enums;

enum AuditPresenceStatus: string
{
    case PRESENT = 'PRESENT';
    case MISSING = 'MISSING';
    case BORROWED_BY_OTHER = 'BORROWED_BY_OTHER';
    case IN_SERVICE = 'IN_SERVICE';

    public function label(): string
    {
        return match ($this) {
            self::PRESENT => 'Ada di Tim',
            self::MISSING => 'Hilang',
            self::BORROWED_BY_OTHER => 'Dipinjam Tim Lain',
            self::IN_SERVICE => 'Sedang Service',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::PRESENT => 'bg-emerald-50 text-emerald-800 border-emerald-200',
            self::MISSING => 'bg-rose-50 text-rose-800 border-rose-200',
            self::BORROWED_BY_OTHER => 'bg-amber-50 text-amber-900 border-amber-300',
            self::IN_SERVICE => 'bg-sky-50 text-sky-800 border-sky-200',
        };
    }
}
