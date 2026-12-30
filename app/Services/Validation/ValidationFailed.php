<?php

namespace App\Services\Validation;

use RuntimeException;

/** Run validasi dihentikan (status FAILED). `errorCode` mengikuti PRD 17 (mis. ERR-06); pesan pengguna tanpa detail teknis. */
class ValidationFailed extends RuntimeException
{
    public const USER_MESSAGES = [
        'ERR-06' => 'Hasil validasi belum lengkap. Silakan hubungi Admin.',
        'ERR-07' => 'Knowledge base belum aktif.',
        'RULES-EMPTY' => 'Aturan validasi belum tersedia. Hubungi Admin.',
    ];

    public function __construct(public readonly string $errorCode, string $internal)
    {
        parent::__construct($internal);
    }

    public function userMessage(): string
    {
        return self::USER_MESSAGES[$this->errorCode] ?? 'Terjadi kesalahan. Silakan coba beberapa saat lagi.';
    }
}
