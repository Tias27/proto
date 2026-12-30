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

    'rag' => [
        'chunk_size' => 1500,
        'chunk_overlap' => 150,
        'fulltext_candidates' => 20,
        'top_k' => 5,
        'rrf_k' => 60,
        // Bila total chunk aktif <= nilai ini, kosinus dihitung terhadap seluruh chunk aktif (RAG-05).
        'full_scan_limit' => 3000,
        'min_cosine' => 0.25,
        'embedding_batch' => 16,
    ],
];
