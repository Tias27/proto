<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FindingImage extends Model
{
    protected $fillable = ['revision_id', 'finding_id', 'image_ref', 'storage_key', 'sanitized_storage_key', 'mime',
        'width', 'height', 'page', 'order_no', 'ocr_text', 'ocr_confidence', 'ocr_words', 'link_confidence', 'field_key', 'sensor_status',
        'redacted_boxes', 'sensor_note', 'purged_at'];

    /** Label status sensor (FR-SAN-02). */
    public const SENSOR_LABELS = [
        'pending' => 'Belum disensor',
        'clean' => 'Tidak ada data sensitif terdeteksi',
        'redacted' => 'Area sensitif ditutup',
        'skipped' => 'Tidak dapat diperiksa, tidak dikirim ke AI',
        'failed' => 'Sensor gagal',
    ];

    public function sensorLabel(): string
    {
        return self::SENSOR_LABELS[$this->sensor_status] ?? $this->sensor_status;
    }

    protected $hidden = ['storage_key', 'sanitized_storage_key', 'ocr_words'];

    protected function casts(): array
    {
        return ['ocr_confidence' => 'float', 'ocr_words' => 'array', 'purged_at' => 'datetime'];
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
