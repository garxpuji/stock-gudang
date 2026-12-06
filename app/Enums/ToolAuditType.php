<?php

namespace App\Enums;

enum ToolAuditType: string
{
    case MONTHLY = 'MONTHLY';
    case WEEKLY = 'WEEKLY';
    case SPOT_CHECK = 'SPOT_CHECK';
    case HANDOVER = 'HANDOVER';

    public function label(): string
    {
        return match ($this) {
            self::MONTHLY => 'Audit Rutin Bulanan',
            self::WEEKLY => 'Audit Mingguan',
            self::SPOT_CHECK => 'Sidak Lapangan',
            self::HANDOVER => 'Audit Serah Terima',
        };
    }
}
