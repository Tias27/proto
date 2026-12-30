<?php

namespace App\Services\Ai;

use RuntimeException;

/**
 * Kegagalan panggilan AI. Pesan aman untuk log: tanpa API key, isi prompt, atau isi respons (DESIGN 7.7).
 * `errorCode`: ERR-05 (tidak terjangkau/timeout/5xx/429 setelah retry) atau AI-CONFIG (konfigurasi atau gerbang SEC-16)
 * atau AI-REJECTED (4xx selain 429, mis. model tidak dikenal atau konteks terlalu panjang).
 */
class AiException extends RuntimeException
{
    public const USER_MESSAGES = [
        'ERR-05' => 'Layanan validasi AI sedang tidak tersedia. Laporan akan diproses ulang.',
        'AI-CONFIG' => 'Pemrosesan belum tersedia. Hubungi Admin.',
        'AI-REJECTED' => 'Layanan validasi AI menolak permintaan. Hubungi Admin.',
    ];

    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly ?int $httpStatus = null,
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message);
    }

    public function userMessage(): string
    {
        return self::USER_MESSAGES[$this->errorCode] ?? self::USER_MESSAGES['ERR-05'];
    }
}
