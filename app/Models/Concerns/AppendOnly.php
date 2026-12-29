<?php

namespace App\Models\Concerns;

use LogicException;

/**
 * FR-AUD-01 / FR-RVW-04 / SEC-12: model append-only. Aplikasi tidak menyediakan ubah atau hapus.
 * Lapisan database di production juga mencabut hak UPDATE dan DELETE (lihat docs/sql/production-grants.sql).
 */
trait AppendOnly
{
    public static function bootAppendOnly(): void
    {
        static::updating(function () {
            throw new LogicException(static::class.' bersifat append-only dan tidak dapat diubah.');
        });
        static::deleting(function () {
            throw new LogicException(static::class.' bersifat append-only dan tidak dapat dihapus.');
        });
    }


    public function getUpdatedAtColumn()
    {
        return null;
    }
}
