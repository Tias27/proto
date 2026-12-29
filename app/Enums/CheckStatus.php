<?php

namespace App\Enums;

// AIV-10: status per kategori.
enum CheckStatus: string
{
    case Pass = 'sesuai';
    case Fail = 'tidak_sesuai';
    case Undetermined = 'tidak_dapat_ditentukan';

    public function label(): string
    {
        return match ($this) {
            self::Pass => 'Sesuai',
            self::Fail => 'Tidak sesuai',
            self::Undetermined => 'Tidak dapat ditentukan',
        };
    }
}
