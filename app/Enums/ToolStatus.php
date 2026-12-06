<?php

namespace App\Enums;

enum ToolStatus: string
{
    case IN_WAREHOUSE = 'IN_WAREHOUSE';
    case ASSIGNED = 'ASSIGNED';
    case MAINTENANCE = 'MAINTENANCE';
    case DAMAGED = 'DAMAGED';
    case LOST = 'LOST';
    case RETIRED = 'RETIRED';

    public function label(): string
    {
        return match ($this) {
            self::IN_WAREHOUSE => 'Di Gudang',
            self::ASSIGNED => 'Dipegang Tim',
            self::MAINTENANCE => 'Sedang Service',
            self::DAMAGED => 'Rusak',
            self::LOST => 'Hilang',
            self::RETIRED => 'Afkir / Nonaktif',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::IN_WAREHOUSE => 'bg-slate-100 text-slate-800 border-slate-300',
            self::ASSIGNED => 'bg-emerald-50 text-emerald-800 border-emerald-200',
            self::MAINTENANCE => 'bg-sky-50 text-sky-800 border-sky-200',
            self::DAMAGED => 'bg-orange-50 text-orange-900 border-orange-300',
            self::LOST => 'bg-rose-50 text-rose-800 border-rose-200',
            self::RETIRED => 'bg-slate-200 text-slate-700 border-slate-300',
        };
    }
}
