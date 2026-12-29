<?php

namespace App\Enums;

// PRD 12.3
enum EvidenceStatus: string
{
    case Missing = 'EV-MISSING';
    case Unreadable = 'EV-UNREADABLE';
    case Unrelated = 'EV-UNRELATED';
    case Partial = 'EV-PARTIAL';
    case Supports = 'EV-SUPPORTS';
    case Uncertain = 'EV-UNCERTAIN';

    public function label(): string
    {
        return match ($this) {
            self::Missing => 'Bukti tidak ada',
            self::Unreadable => 'Bukti tidak terbaca',
            self::Unrelated => 'Bukti tidak berkaitan',
            self::Partial => 'Bukti belum lengkap',
            self::Supports => 'Bukti mendukung',
            self::Uncertain => 'Bukti belum dapat dinilai',
        };
    }
}
