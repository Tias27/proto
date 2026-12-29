<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportFile extends Model
{
    protected $fillable = ['revision_id', 'storage_key', 'original_name', 'size', 'mime', 'sha256', 'kind',
        'converted_storage_key', 'page_count', 'purged_at'];

    protected $hidden = ['storage_key', 'converted_storage_key'];

    protected function casts(): array
    {
        return ['purged_at' => 'datetime'];
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(ReportRevision::class, 'revision_id');
    }
}
