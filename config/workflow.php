<?php

return [
    // Q-02 / T-06: klaim reviewer dilepas otomatis setelah tidak aktif (usulan 60 menit).
    'claim_ttl_minutes' => (int) env('REVIEW_CLAIM_TTL_MINUTES', 60),
    // DESIGN 11.3: interval polling status (detik).
    'polling_interval_seconds' => 5,
];
