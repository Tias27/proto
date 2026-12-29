<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FindingImage extends Model
{
    protected $fillable = ['revision_id', 'finding_id', 'image_ref', 'storage_key', 'sanitized_storage_key', 'mime',
        'width', 'height', 'page', 'order_no', 'ocr_text', 'ocr_confidence', 'link_confidence', 'sensor_status',
        'redacted_boxes', 'purged_at'];

    protected $hidden = ['storage_key', 'sanitized_storage_key'];

    protected function casts(): array
    {
        return ['ocr_confidence' => 'float', 'purged_at' => 'datetime'];
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(ReportRevision::class, 'revision_id');
    }

    public function finding(): BelongsTo
    {
        return $this->belongsTo(Finding::class);
    }
}
