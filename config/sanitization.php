<?php

/*
 * FR-SAN-01, FR-SAN-02, DESIGN 16.4: sensor data sebelum dikirim ke AI.
 * Pola deteksi bersifat teknis (IP, hostname, email, token, kata sandi, kunci) dan tidak menjamin cakupan penuh.
 * Keputusan pengguna (2026-12-29): semua hostname disensor; gambar yang tidak dapat diperiksa tidak dikirim ke AI
 * dan finding-nya ditandai perlu review manusia.
 */
return [
    // Daftar kata/frasa tambahan yang selalu disensor (mis. nama klien), dipisah koma. Tidak peka huruf besar.
    'words' => array_values(array_filter(array_map('trim', explode(',', (string) env('SANITIZE_WORDS', ''))))),

    // Hostname yang boleh tetap terbaca (default kosong: semua hostname disensor).
    'domain_allowlist' => array_values(array_filter(array_map(fn ($d) => strtolower(trim($d)), explode(',', (string) env('SANITIZE_DOMAIN_ALLOWLIST', ''))))),

    // Istilah berbentuk hostname yang bukan hostname (nama teknologi).
    'non_host_terms' => ['asp.net', 'ado.net', 'vb.net'],

    // Ekspresi kode dengan bentuk mirip hostname (mis. "document.cookie" pada bukti XSS) tidak dianggap hostname.
    'non_host_prefixes' => ['document', 'window', 'location', 'navigator', 'console', 'localstorage', 'sessionstorage', 'self',
        'parent', 'top', 'this', 'math', 'json', 'history', 'screen', 'event', 'element', 'xhr', 'request', 'response'],

    // Gambar dengan rata-rata keyakinan OCR di bawah nilai ini dianggap tidak dapat diperiksa (persen).
    'min_ocr_confidence' => (float) env('SANITIZE_MIN_OCR_CONFIDENCE', 60),

    // Tambahan tepi kotak sensor di sekitar kata (piksel).
    'box_padding' => 3,
];
