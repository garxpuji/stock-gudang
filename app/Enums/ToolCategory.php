<?php

namespace App\Enums;

enum ToolCategory: string
{
    case SPLICER = 'SPLICER';
    case CLEAVER = 'CLEAVER';
    case MEASUREMENT = 'MEASUREMENT';
    case HAND_TOOLS = 'HAND_TOOLS';
    case SAFETY = 'SAFETY';
    case OTHER = 'OTHER';

    public function label(): string
    {
        return match ($this) {
            self::SPLICER => 'Fusion Splicer',
            self::CLEAVER => 'Fiber Cleaver',
            self::MEASUREMENT => 'Alat Ukur (OPM / OTDR / VFL)',
            self::HAND_TOOLS => 'Hand Tools (Tang, Stripper, Obeng)',
            self::SAFETY => 'Peralatan K3 & Tangga',
            self::OTHER => 'Peralatan Kerja Lainnya',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::SPLICER => 'Splicer',
            self::CLEAVER => 'Cleaver',
            self::MEASUREMENT => 'Alat Ukur',
            self::HAND_TOOLS => 'Hand Tools',
            self::SAFETY => 'K3 & Tangga',
            self::OTHER => 'Lainnya',
        };
    }
}
