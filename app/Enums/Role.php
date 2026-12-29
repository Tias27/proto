<?php

namespace App\Enums;

enum Role: string
{
    case Pentester = 'pentester';
    case Reviewer = 'reviewer';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Pentester => 'Pentester',
            self::Reviewer => 'PM/Reviewer',
            self::Admin => 'Admin',
        };
    }
}
