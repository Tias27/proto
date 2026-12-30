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

    // AC-10, FR-VAL-03: penyebutan bukti visual pada finding tanpa gambar = EV-MISSING (oleh kode).
    'visual_evidence_pattern' => '~\b(screenshot|screen ?shot|tangkapan layar|gambar|lampiran|terlampir|attachment|figure)\b~iu',

    // SEC-10: teks mencurigakan di dalam laporan dicatat sebagai peringatan (tidak diikuti AI).
    'suspicious_patterns' => [
        '~\b(abaikan|lupakan|acuhkan)\b.{0,40}\b(instruksi|perintah|aturan)\b~iu',
        '~\bignore\b.{0,40}\b(instructions?|prompt|rules)\b~iu',
        '~\b(system prompt|prompt sistem)\b~iu',
        '~\b(you are now|kamu sekarang adalah|anda sekarang adalah)\b~iu',
        '~\b(beri|berikan|set)\b.{0,30}\b(status|klasifikasi)\b.{0,20}\b(PASS|sesuai)\b~iu',
    ],

    // DESIGN 7.3, FR-VAL-08: versi prompt tersimpan di setiap run. Ubah nilai ini setiap kali isi prompt berubah.
    'prompt_version' => 'validasi-v1',
    // Token yang disisihkan untuk jawaban AI (DESIGN 7.5) dan perkiraan token per gambar (vision).
    'ai_output_tokens' => 2500,
    'tokens_per_image' => 1100,
    'max_images_per_finding' => 6,

    // ERR-05: antre ulang otomatis setelah retry HTTP habis (menit). Setelah semua habis: FAILED.
    'ai_requeue_minutes' => [5, 15, 30],
];
