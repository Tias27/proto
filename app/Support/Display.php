<?php

namespace App\Support;

use Carbon\CarbonInterface;

class Display
{
    public static function datetime(?CarbonInterface $value, string $format = 'd M Y H:i'): string
    {
        if (! $value) {
            return '-';
        }

        $tz = config('app.display_timezone', 'Asia/Jakarta');
        $abbr = match ($tz) {
            'Asia/Jakarta' => 'WIB',
            'Asia/Makassar' => 'WITA',
            'Asia/Jayapura' => 'WIT',
            default => $tz,
        };

        return $value->copy()->setTimezone($tz)->translatedFormat($format).' '.$abbr;
    }

    /** Waktu relatif dalam bahasa Indonesia, mis. "2 jam yang lalu". */
    public static function ago(?CarbonInterface $value): string
    {
        return $value ? $value->copy()->locale('id')->diffForHumans() : '-';
    }

    /** Salam sesuai jam di zona tampilan. */
    public static function greeting(?CarbonInterface $now = null): string
    {
        $h = (int) ($now ?? now())->copy()->setTimezone(config('app.display_timezone', 'Asia/Jakarta'))->format('G');

        return match (true) {
            $h < 11 => 'Selamat pagi',
            $h < 15 => 'Selamat siang',
            $h < 18 => 'Selamat sore',
            default => 'Selamat malam',
        };
    }

    public static function bytes(?int $bytes): string
    {
        if ($bytes === null) {
            return '-';
        }
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;
        $size = (float) $bytes;
        while ($size >= 1024 && $i < count($units) - 1) {
            $size /= 1024;
            $i++;
        }

        return number_format($size, $i === 0 ? 0 : 1, ',', '.').' '.$units[$i];
    }
}
