<?php

namespace App\Services\Documents;

use RuntimeException;

/** File unggahan ditolak (FR-UPL-02). Pesan aman ditampilkan ke pengguna, tanpa detail teknis. */
class InvalidDocument extends RuntimeException {}
