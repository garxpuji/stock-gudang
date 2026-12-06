<?php

namespace App\Enums;

enum ToolCondition: string
{
    case GOOD = 'GOOD';
    case NEEDS_MAINTENANCE = 'NEEDS_MAINTENANCE';
    case MINOR_DAMAGE = 'MINOR_DAMAGE';
    case BROKEN = 'BROKEN';

    public function label(): string
    {
        return match ($this) {
            self::GOOD => 'Baik / Layak Pakai',
            self::NEEDS_MAINTENANCE => 'Perlu Perawatan / Kalibrasi',
            self::MINOR_DAMAGE => 'Rusak Ringan',
            self::BROKEN => 'Rusak Berat',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::GOOD => 'Baik',
            self::NEEDS_MAINTENANCE => 'Perlu Perawatan',
            self::MINOR_DAMAGE => 'Rusak Ringan',
            self::BROKEN => 'Rusak Berat',
        };
    }

    public function requiresPhotoProof(): bool
    {
        return $this !== self::GOOD;
    }

    public function badge(): string
    {
        return match ($this) {
            self::GOOD => 'bg-emerald-50 text-emerald-800 border-emerald-200',
            self::NEEDS_MAINTENANCE => 'bg-amber-50 text-amber-900 border-amber-300',
            self::MINOR_DAMAGE => 'bg-orange-50 text-orange-900 border-orange-300',
            self::BROKEN => 'bg-rose-50 text-rose-800 border-rose-200',
        };
    }
}
