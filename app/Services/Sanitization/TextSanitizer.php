<?php

namespace App\Services\Sanitization;

/** Mengganti nilai sensitif dengan token dan memeriksa bahwa tidak ada yang tersisa (BR-14). */
class TextSanitizer
{
    public function __construct(private readonly SensitiveDetector $detector, private readonly TokenVault $vault) {}

    public function sanitize(?string $text, bool $ocr = false): ?string
    {
        if ($text === null || $text === '') {
            return $text;
        }
        $out = $text;
        // Ganti dari belakang agar offset di depan tetap berlaku.
        foreach (array_reverse($this->detector->find($text, $ocr)) as $hit) {
            $out = substr_replace($out, $this->vault->token($hit['type'], $hit['value']), $hit['start'], $hit['length']);
        }
        if ($this->detector->hasSensitive($out, $ocr)) {
            throw new SanitizationFailed('Sisa data sensitif terdeteksi setelah sensor teks.');
        }

        return $out;
    }
}
