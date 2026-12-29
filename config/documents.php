<?php

// DESIGN 2.2: batas ukuran, halaman, timeout, dan path alat CLI.
return [
    'disk' => 'local', // storage/app/private (SEC-05)

    'max_upload_mb' => (int) env('DOC_MAX_UPLOAD_MB', 50),   // T-04 usulan
    'max_pages' => (int) env('DOC_MAX_PAGES', 300),          // T-04 usulan
    'process_timeout' => (int) env('DOC_PROCESS_TIMEOUT', 180),

    'report_extensions' => ['pdf', 'docx', 'doc'],
    'kb_extensions' => ['pdf', 'docx', 'txt'],

    'tools' => [
        'pdftotext' => env('DOC_PDFTOTEXT_PATH') ?: 'pdftotext',
        'pdfimages' => env('DOC_PDFIMAGES_PATH') ?: 'pdfimages',
        'pdftoppm' => env('DOC_PDFTOPPM_PATH') ?: 'pdftoppm',
        'pdfinfo' => env('DOC_PDFINFO_PATH') ?: 'pdfinfo',
        // Posisi gambar dalam halaman PDF (pdfimages tidak menyediakan posisi).
        'pdftohtml' => env('DOC_PDFTOHTML_PATH') ?: 'pdftohtml',
        'tesseract' => env('DOC_TESSERACT_PATH') ?: 'tesseract',
        'soffice' => env('DOC_SOFFICE_PATH') ?: 'soffice',
    ],
    // Profil pengguna LibreOffice terpisah agar mode headless tidak bentrok dengan LibreOffice yang sedang dibuka.
    'soffice_profile' => env('DOC_SOFFICE_PROFILE') ?: storage_path('app/lo-profile'),
    'tessdata_prefix' => env('DOC_TESSDATA_PREFIX') ?: null,
    'ocr_languages' => 'ind+eng',
    // Halaman PDF dengan karakter teks di bawah ambang ini dianggap hasil scan (FR-EXT-04).
    'scan_text_threshold' => 30,
    'ocr_dpi' => 200,
    // Abaikan gambar sangat kecil (ikon, garis) saat ekstraksi PDF.
    'min_image_px' => 40,
    // Jumlah halaman PDF per batch pdftotext (DOC-09).
    'pdf_batch_pages' => 20,
    // Batas waktu OCR satu gambar atau satu halaman (detik).
    'ocr_timeout' => (int) env('DOC_OCR_TIMEOUT', 60),
];
