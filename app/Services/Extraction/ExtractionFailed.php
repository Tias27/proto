<?php

namespace App\Services\Extraction;

use RuntimeException;

/**
 * Kegagalan ekstraksi dengan kode PRD 19. Pesan pengguna diambil dari kode; detail teknis hanya untuk log.
 */
class ExtractionFailed extends RuntimeException
{
    public const MESSAGES = [
        'ERR-02' => 'Dokumen tidak dapat dibaca. Pastikan file tidak rusak atau terproteksi kata sandi.',
        'ERR-03' => 'Dokumen terlalu besar atau kompleks untuk diproses.',
        'ERR-04' => 'Pemrosesan belum tersedia. Hubungi Admin.',
        'ERR-11' => 'File laporan tidak ditemukan. Hubungi Admin.',
        'ERR-13' => 'Terjadi kesalahan. Silakan coba beberapa saat lagi.',
    ];

    public function __construct(public readonly string $errorCode, public readonly string $detail = '', ?string $userMessage = null)
    {
        parent::__construct($userMessage ?? self::MESSAGES[$errorCode] ?? self::MESSAGES['ERR-13']);
    }

    public static function unreadable(string $detail = '', ?string $message = null): self
    {
        return new self('ERR-02', $detail, $message);
    }

    public static function tooLarge(string $detail = '', ?string $message = null): self
    {
        return new self('ERR-03', $detail, $message);
    }

    public static function toolMissing(string $detail = ''): self
    {
        return new self('ERR-04', $detail);
    }
}
