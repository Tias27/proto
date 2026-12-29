<?php

// DESIGN 16.4 / FR-SAN-01: pola data sensitif. Urutan penting (pola lebih spesifik lebih dulu).
// Pola tidak menjamin menangkap semua data sensitif; pemeriksaan manusia tetap diperlukan.
return [
    'patterns' => [
        'JWT' => '/\beyJ[A-Za-z0-9_-]{8,}\.[A-Za-z0-9_-]{8,}\.[A-Za-z0-9_-]{8,}\b/',
        'SECRET' => '/(?<=(?:password|passwd|pwd|kata sandi|secret|token|api[_-]?key|apikey|authorization)\s{0,3}[:=]\s{0,3})["\']?[^\s"\'<>,;]{4,}/iu',
        'BEARER' => '/(?<=Bearer\s)[A-Za-z0-9._~+\/=-]{12,}/',
        'KEY' => '/\b(?:sk|pk|AKIA|ghp|xox[abp])[-_A-Za-z0-9]{12,}\b/',
        'EMAIL' => '/\b[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}\b/',
        'IP' => '/\b(?:(?:25[0-5]|2[0-4]\d|1?\d?\d)\.){3}(?:25[0-5]|2[0-4]\d|1?\d?\d)\b/',
        'URL' => '/\bhttps?:\/\/[^\s"\'<>)\]]+/i',
        'DOMAIN' => '/\b(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:com|net|org|id|co\.id|go\.id|ac\.id|local|internal|corp|lan|io|app|dev|test)\b/i',
    ],
    // Daftar kata tambahan yang selalu disensor (misalnya nama klien). Pisahkan dengan koma di .env.
    'keywords' => array_values(array_filter(array_map('trim', explode(',', (string) env('SANITIZE_KEYWORDS', ''))))),
    // Warna kotak samar pada gambar (FR-SAN-02).
    'image_padding_px' => 3,
];
