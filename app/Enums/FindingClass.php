<?php

namespace App\Enums;

// PRD 15: PASS, MINOR ISSUES, MAJOR ISSUES.
enum FindingClass: string
{
    case Pass = 'PASS';
    case Minor = 'MINOR';
    case Major = 'MAJOR';

    public function label(): string
    {
        return match ($this) {
            self::Pass => 'PASS',
            self::Minor => 'MINOR ISSUES',
            self::Major => 'MAJOR ISSUES',
        };
    }

    /** Padanan awam untuk audiens non-teknis (UI v2). */
    public function plainLabel(): string
    {
        return match ($this) {
            self::Pass => 'Sudah sesuai',
            self::Minor => 'Perbaikan kecil',
            self::Major => 'Perbaikan besar',
        };
    }

    /** Arti klasifikasi dalam satu kalimat (PRD 15.1). */
    public function meaning(): string
    {
        return match ($this) {
            self::Pass => 'Finding sudah ditulis lengkap dan sesuai standar.',
            self::Minor => 'Ada kekurangan kecil, misalnya penulisan atau kelengkapan, yang tidak mengubah isi finding.',
            self::Major => 'Isi finding salah, bertentangan, atau kurang hal penting, sehingga wajib diperbaiki.',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Pass => 'text-emerald-700 bg-emerald-50 ring-emerald-200',
            self::Minor => 'text-amber-800 bg-amber-50 ring-amber-200',
            self::Major => 'text-red-700 bg-red-50 ring-red-200',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Pass => 'check',
            self::Minor => 'warning',
            self::Major => 'x-mark',
        };
    }

    public function weight(): int
    {
        return match ($this) {
            self::Pass => 0,
            self::Minor => 1,
            self::Major => 2,
        };
    }

    public static function max(self $a, self $b): self
    {
        return $a->weight() >= $b->weight() ? $a : $b;
    }
}
