<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SanitizationMap extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['revision_id', 'token', 'value_encrypted', 'value_hash', 'data_type'];

    // FR-SAN-03: nilai asli terenkripsi dan tidak pernah diserialisasi ke UI.
    protected $hidden = ['value_encrypted', 'value_hash'];

    protected function casts(): array
    {
        return ['value_encrypted' => 'encrypted'];
    }
}
