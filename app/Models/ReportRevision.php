<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class ReportRevision extends Model
{
    /** Kolom isi revisi yang tidak boleh berubah setelah dibuat (FR-UPL-05, FR-REV-01). */
    public const IMMUTABLE = ['report_id', 'revision_no', 'previous_revision_id', 'uploaded_by', 'sha256', 'notes'];

    /** Label tahap pemrosesan untuk polling (DESIGN 11.3, 5.2). */
    public const STAGE_LABELS = [
        'queued' => 'Menunggu antrean',
        'converting' => 'Konversi dokumen',
        'text' => 'Ekstraksi teks',
        'ocr' => 'OCR halaman hasil scan',
        'images' => 'Ekstraksi gambar bukti',
        'segmentation' => 'Segmentasi finding',
        'sanitization' => 'Sensor data sensitif',
        'retrieval' => 'Pencarian referensi KB',
        'validation' => 'Validasi finding',
        'classification' => 'Klasifikasi',
        'waiting_ai' => 'Menunggu layanan AI, akan diproses ulang otomatis',
    ];

    public const PROCESSING_LABELS = [
        'queued' => 'Dalam antrean',
        'extracting' => 'Mengekstraksi',
        'validating' => 'Memvalidasi',
        'completed' => 'Selesai',
        'failed' => 'Gagal',
    ];

    protected $fillable = ['report_id', 'revision_no', 'previous_revision_id', 'uploaded_by', 'sha256', 'notes',
        'processing_status', 'processing_stage', 'progress_done', 'progress_total', 'failure_code',
        'failure_message', 'status_source'];

    protected static function booted(): void
    {
        static::updating(function (self $revision) {
            foreach (self::IMMUTABLE as $column) {
                if ($revision->isDirty($column)) {
                    throw new LogicException("Kolom revisi '{$column}' tidak dapat diubah.");
                }
            }
        });
        static::deleting(function () {
            throw new LogicException('Revisi laporan tidak dapat dihapus.');
        });
    }

    public function processingLabel(): string
    {
        return self::PROCESSING_LABELS[$this->processing_status] ?? $this->processing_status;
    }

    public function stageLabel(): string
    {
        return self::STAGE_LABELS[$this->processing_stage ?? $this->processing_status] ?? '';
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function previous(): BelongsTo
    {
        return $this->belongsTo(self::class, 'previous_revision_id');
    }

    public function file(): HasOne
    {
        return $this->hasOne(ReportFile::class, 'revision_id');
    }

    public function extraction(): HasOne
    {
        return $this->hasOne(ExtractionResult::class, 'revision_id');
    }

    public function findings(): HasMany
    {
        return $this->hasMany(Finding::class, 'revision_id')->orderBy('ordinal');
    }

    public function images(): HasMany
    {
        return $this->hasMany(FindingImage::class, 'revision_id')->orderBy('order_no');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(ValidationRun::class, 'revision_id')->orderBy('id');
    }

    public function latestRun(): HasOne
    {
        return $this->hasOne(ValidationRun::class, 'revision_id')->latestOfMany();
    }

    public function latestCompletedRun(): HasOne
    {
        return $this->hasOne(ValidationRun::class, 'revision_id')->ofMany(['id' => 'max'], fn ($q) => $q->where('status', 'completed'));
    }
}
