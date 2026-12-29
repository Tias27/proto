<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class KbChunk extends Model
{
    protected $fillable = ['kb_version_id', 'ordinal', 'heading_path', 'page', 'body', 'char_count', 'embedding_status', 'metadata'];

    protected function casts(): array
    {
        return ['metadata' => 'array'];
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(KbVersion::class, 'kb_version_id');
    }

    public function embedding(): HasOne
    {
        return $this->hasOne(KbChunkEmbedding::class);
    }
}
