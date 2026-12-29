<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KbVersion extends Model
{
    protected $fillable = ['kb_document_id', 'version_no', 'sha256', 'storage_key', 'original_name', 'mime', 'size',
        'status', 'chunk_count', 'embedded_count', 'embedding_status', 'embedding_model', 'error_message',
        'uploaded_by', 'activated_at'];

    protected $hidden = ['storage_key'];

    protected function casts(): array
    {
        return ['activated_at' => 'datetime'];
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
