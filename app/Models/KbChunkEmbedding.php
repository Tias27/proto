<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KbChunkEmbedding extends Model
{
    protected $fillable = ['kb_chunk_id', 'model', 'dimension', 'vector'];

    /** @param list<float> $vector */
    public static function pack(array $vector): string
    {
        return pack('g*', ...$vector); // float32 little-endian
    }

    /** @return list<float> */
    public static function unpack(string $blob): array
    {
        return array_values(unpack('g*', $blob));
    }

    public function chunk(): BelongsTo
    {
        return $this->belongsTo(KbChunk::class, 'kb_chunk_id');
    }
}
