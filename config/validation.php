<?php

// PRD 12, 15, DESIGN 14: parameter validasi. Semua nilai usulan sampai standar perusahaan diberikan (T-01, T-02, BR-12).
return [
    // PRD 15.1: selisih skor laporan vs hitung ulang dari vector yang dianggap substansial (usulan 1.0).
    'cvss_major_diff' => (float) env('VALIDATION_CVSS_MAJOR_DIFF', 1.0),

    // PRD 12.4 AIV-08: band severity CVSS v3.x/v4.0 (FIRST). Band perusahaan bila berbeda: TBD.
    'severity_bands' => [
        ['min' => 0.0, 'max' => 0.0, 'severity' => 'None'],
        ['min' => 0.1, 'max' => 3.9, 'severity' => 'Low'],
        ['min' => 4.0, 'max' => 6.9, 'severity' => 'Medium'],
        ['min' => 7.0, 'max' => 8.9, 'severity' => 'High'],
        ['min' => 9.0, 'max' => 10.0, 'severity' => 'Critical'],
    ],

    // Penulisan severity yang setara (bahasa Indonesia dan singkatan).
    'severity_aliases' => [
        'none' => 'None', 'informational' => 'None', 'info' => 'None', 'informasi' => 'None',
        'low' => 'Low', 'rendah' => 'Low',
        'medium' => 'Medium', 'moderate' => 'Medium', 'sedang' => 'Medium',
        'high' => 'High', 'tinggi' => 'High',
        'critical' => 'Critical', 'kritis' => 'Critical',
    ],

    // Jenis aset yang wajib memuat base URL dan endpoint pada Sumber Daya Terpengaruh (format dummy pengguna).
    'web_asset_pattern' => '~\b(web|api|website|aplikasi web|web ?app(lication)?|rest|graphql)\b~i',

    // Format standar (format dummy pengguna: hanya OWASP dan CWE). Minimal satu OWASP dan satu CWE per finding.
    'standards' => [
        'owasp_mention' => '~\bOWASP\b~i',
        // Top 10 (A03:2021), API Security (API4:2023), Mobile (M1:2024).
        'owasp_valid' => '~\b(?:A|API|M)\d{1,2}:20\d{2}\b~',
        'cwe_mention' => '~\bCWE\b~i',
        'cwe_valid' => '~\bCWE-\d{1,4}\b~',
    ],

    // ERR-05: antre ulang otomatis setelah retry HTTP habis (menit). Setelah semua habis: FAILED.
    'ai_requeue_minutes' => [5, 15, 30],
];
