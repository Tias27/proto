<?php

namespace App\Services\Kb;

use RuntimeException;

/** ERR-07: tidak ada versi KB aktif. Validasi tidak dijalankan. */
class KbNotActive extends RuntimeException
{
    public const USER_MESSAGE = 'Knowledge base belum aktif.';

    public function __construct()
    {
        parent::__construct(self::USER_MESSAGE);
    }
}
