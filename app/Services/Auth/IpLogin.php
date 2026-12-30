<?php

namespace App\Services\Auth;

use App\Models\User;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Masuk otomatis dari IP terdaftar (lihat config/ip_login.php). Mengembalikan akun aktif yang dipetakan ke IP,
 * atau null bila fitur mati, berjalan di production, IP tidak terdaftar, atau akun tidak aktif.
 */
class IpLogin
{
    public function enabled(): bool
    {
        return config('ip_login.enabled') && ! app()->isProduction();
    }

    public function userFor(?string $ip): ?User
    {
        if (! $this->enabled() || ! $ip) {
            return null;
        }

        foreach (explode(';', config('ip_login.rules')) as $rule) {
            [$range, $email] = array_map('trim', explode('=', $rule, 2)) + [1 => ''];
            if ($range === '' || $email === '' || ! IpUtils::checkIp($ip, $range)) {
                continue;
            }

            return User::where('email', $email)->where('is_active', true)->first();
        }

        return null;
    }
}
