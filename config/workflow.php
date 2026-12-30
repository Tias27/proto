<?php

return [
    // Keputusan pengguna 2026-12-30: aplikasi fokus ke pentester. Bila false, tidak ada tahap reviewer: laporan tanpa
    // MAJOR langsung lolos pemeriksaan (APPROVED sumber AI), laporan dengan MAJOR tetap dikembalikan (BR-01).
    // Bila true, alur review PRD 16 berlaku penuh.
    'review_enabled' => (bool) env('REVIEW_ENABLED', false),
    // Q-02 / T-06: klaim reviewer dilepas otomatis setelah tidak aktif (usulan 60 menit).
    'claim_ttl_minutes' => (int) env('REVIEW_CLAIM_TTL_MINUTES', 60),
    // DESIGN 11.3: interval polling status (detik).
    'polling_interval_seconds' => 5,
];
