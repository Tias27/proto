<?php

namespace App\Services\Sanitization;

use RuntimeException;

/** ERR-12 / BR-14: sensor gagal atau tidak lengkap, data tidak dikirim ke AI. Pesan hanya untuk log (tanpa nilai). */
class SanitizationFailed extends RuntimeException
{
    public const USER_MESSAGE = 'Pemrosesan dihentikan demi keamanan data.';
}
