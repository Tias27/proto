<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KbVersion extends Model
{
    public const STATUS_LABELS = [
        'processing' => 'Sedang diproses',
        'active' => 'Aktif',
        'superseded' => 'Digantikan',
        'inactive' => 'Nonaktif',
        'failed' => 'Gagal diproses',
    ];

    // FR-KB-02, DESIGN 19.10: status embedding per versi.
    public const EMBEDDING_LABELS = [
        'none' => 'Belum diproses',
        'complete' => 'Berhasil',
        'partial' => 'Sebagian gagal',
        'failed' => 'Gagal',
        'unavailable' => 'Tidak tersedia (FULLTEXT)',
    ];

    protected $fillable = ['kb_document_id', 'version_no', 'sha256', 'storage_key', 'original_name', 'mime', 'size',
        'status', 'chunk_count', 'embedded_count', 'embedding_status', 'embedding_model', 'error_message',
        'uploaded_by', 'activated_at'];

    protected $hidden = ['storage_key'];

    protected function casts(): array
    {
        return ['activated_at' => 'datetime'];
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function embeddingLabel(): string
    {
        return self::EMBEDDING_LABELS[$this->embedding_status] ?? $this->embedding_status;
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(KbDocument::class, 'kb_document_id');
    }

    public function chunks(): HasMany
    {
        return $this->hasMany(KbChunk::class)->orderBy('ordinal');
    }
}
