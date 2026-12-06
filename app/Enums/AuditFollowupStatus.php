<?php

namespace App\Enums;

enum AuditFollowupStatus: string
{
    case NONE = 'NONE';
    case OPEN = 'OPEN';
    case IN_REPAIR = 'IN_REPAIR';
    case REPLACED = 'REPLACED';
    case WRITTEN_OFF = 'WRITTEN_OFF';
    case RESOLVED = 'RESOLVED';

    public function label(): string
    {
        return match ($this) {
            self::NONE => 'Tidak Perlu Tindakan',
            self::OPEN => 'Perlu Tindak Lanjut',
            self::IN_REPAIR => 'Proses Perbaikan / Kalibrasi',
            self::REPLACED => 'Diganti Unit Baru',
            self::WRITTEN_OFF => 'Dihapusbukukan (Write-Off)',
            self::RESOLVED => 'Selesai Ditangani',
        };
    }

    public function isPending(): bool
    {
        return in_array($this, [self::OPEN, self::IN_REPAIR], true);
    }

    public function badge(): string
    {
        return match ($this) {
            self::NONE => 'bg-slate-100 text-slate-700 border-slate-200',
            self::OPEN => 'bg-rose-50 text-rose-800 border-rose-200',
            self::IN_REPAIR => 'bg-sky-50 text-sky-800 border-sky-200',
            self::REPLACED => 'bg-emerald-50 text-emerald-800 border-emerald-200',
            self::WRITTEN_OFF => 'bg-slate-200 text-slate-800 border-slate-300',
            self::RESOLVED => 'bg-emerald-50 text-emerald-800 border-emerald-200',
        };
    }
}
