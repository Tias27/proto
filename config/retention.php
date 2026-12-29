<?php

// FR-RET-01 / T-05: durasi retensi per kategori data dalam hari. null = belum ditetapkan (tidak dihapus).
// Nilai efektif dapat ditimpa Admin lewat tabel settings (kunci retention.*).
return [
    'report_files_days' => env('RETENTION_REPORT_FILES_DAYS') ? (int) env('RETENTION_REPORT_FILES_DAYS') : null,
    'extracted_images_days' => env('RETENTION_IMAGES_DAYS') ? (int) env('RETENTION_IMAGES_DAYS') : null,
    'validation_results_days' => env('RETENTION_RESULTS_DAYS') ? (int) env('RETENTION_RESULTS_DAYS') : null,
];
