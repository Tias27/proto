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
