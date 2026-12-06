<?php

namespace App\Enums;

enum ToolAssignmentAction: string
{
    case ASSIGN = 'ASSIGN';
    case RETURN = 'RETURN';
    case TRANSFER = 'TRANSFER';

    public function label(): string
    {
        return match ($this) {
            self::ASSIGN => 'Penyerahan ke Tim',
            self::RETURN => 'Pengembalian ke Gudang',
            self::TRANSFER => 'Mutasi Antar Tim',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::ASSIGN => 'bg-emerald-50 text-emerald-800 border-emerald-200',
            self::RETURN => 'bg-slate-100 text-slate-800 border-slate-300',
            self::TRANSFER => 'bg-sky-50 text-sky-800 border-sky-200',
        };
    }
}
