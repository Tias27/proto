<?php

// DESIGN 7.1. Semua nilai dari .env agar model dapat diganti tanpa mengubah kode (NFR-08).
return [
    'base_url' => rtrim((string) env('AI_BASE_URL', ''), '/'),
    'api_key' => env('AI_API_KEY'),
    'model' => env('AI_MODEL', 'ag/gemini-4-hydrogen-medium'),
    // Embedding dapat memakai penyedia dan endpoint sendiri (dua API, dua model). Nilai efektif: App\Services\Ai\EmbeddingEndpoint.
    'embedding_provider' => strtolower((string) env('AI_EMBEDDING_PROVIDER', 'openai')), // openai | gemini
    'embedding_base_url' => rtrim((string) env('AI_EMBEDDING_BASE_URL', ''), '/'),
    'embedding_api_key' => env('AI_EMBEDDING_API_KEY') ?: null,
    'embedding_model' => env('AI_EMBEDDING_MODEL') ?: null,
    // Dimensi vektor embedding, diisi dari hasil ai:probe.
    'embedding_dimension' => env('AI_EMBEDDING_DIMENSION') ? (int) env('AI_EMBEDDING_DIMENSION') : null,
    'vision_enabled' => (bool) env('AI_VISION_ENABLED', false),
    'timeout' => (int) env('AI_TIMEOUT_SECONDS', 60),
    // Retry untuk respons yang gagal validasi skema (FR-VAL-05, ERR-06).
    'max_schema_retries' => (int) env('AI_MAX_RETRIES', 2),
    // Retry untuk kegagalan jaringan/timeout/5xx (FR-VAL-07, ERR-05).
    'max_http_retries' => (int) env('AI_HTTP_RETRIES', 3),
    'retry_base_delay_ms' => (int) env('AI_RETRY_BASE_DELAY_MS', 2000),
    'max_context_tokens' => env('AI_MAX_CONTEXT_TOKENS') ? (int) env('AI_MAX_CONTEXT_TOKENS') : null,
    // PRD 21.3 / SEC-08 / SEC-16: HTTP hanya boleh di lingkungan uji dengan data dummy.
    'allow_insecure_http' => (bool) env('AI_ALLOW_INSECURE_HTTP', false),
    // File CA bundle untuk verifikasi sertifikat HTTPS bila PHP belum punya (curl.cainfo kosong). Verifikasi tidak pernah dimatikan.
    'ca_bundle' => env('AI_CA_BUNDLE') ?: null,

    'rag' => [
        'chunk_size' => 1500,
        'chunk_overlap' => 150,
        'fulltext_candidates' => 20,
        'top_k' => 5,
        'rrf_k' => 60,
        // Bila total chunk aktif <= nilai ini, kosinus dihitung terhadap seluruh chunk aktif (RAG-05).
        'full_scan_limit' => 3000,
        'min_cosine' => (float) env('AI_EMBEDDING_MIN_COSINE', 0.25),
        // Hasil yang hanya ditemukan lewat vektor harus melebihi rata-rata kosinus sebesar nilai ini (ERR-08).
        // 0,035 dikalibrasi pada KB dummy dengan gemini-embedding-2; kalibrasi ulang dengan KB asli (RAG-08).
        'min_cosine_margin' => (float) env('AI_EMBEDDING_MIN_MARGIN', 0.035),
        'embedding_batch' => 16,
        // Stopword InnoDB bawaan hanya bahasa Inggris. Kata fungsi bahasa Indonesia ini dibuang dari query FULLTEXT
        // agar kata umum (mis. "ini") tidak membuat chunk tak relevan tampak cocok (ERR-08).
        'fulltext_stopwords' => [
            'ada', 'adalah', 'agar', 'akan', 'anda', 'apa', 'atau', 'bagi', 'bahwa', 'belum', 'bisa', 'dalam', 'dan', 'dapat',
            'dari', 'dengan', 'harus', 'hanya', 'ini', 'itu', 'juga', 'kami', 'karena', 'kita', 'lebih', 'masih', 'mereka',
            'oleh', 'pada', 'para', 'saat', 'saja', 'sangat', 'saya', 'sebagai', 'secara', 'sedang', 'setiap', 'sudah',
            'tersebut', 'tidak', 'untuk', 'yaitu', 'yang',
        ],
    ],
];
