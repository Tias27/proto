<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Finding extends Model
{
    protected $fillable = ['revision_id', 'ordinal', 'ref', 'title', 'description', 'cvss_score_raw', 'cvss_score',
        'cvss_vector', 'severity', 'asset_type', 'base_url', 'endpoint', 'affected_resources', 'standards',
        'recommendation', 'evidence_text', 'risk', 'raw_text', 'fields', 'template_match', 'warnings'];

    protected function casts(): array
    {
        return [
            'cvss_score' => 'decimal:1',
            'fields' => 'array',
            'warnings' => 'array',
            'template_match' => 'boolean',
        ];
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(ReportRevision::class, 'revision_id');
    }

    public function images(): HasMany
    {
        return $this->hasMany(FindingImage::class)->orderBy('order_no');
    }

    public function checks(): HasMany
    {
        return $this->hasMany(FindingCheck::class);
    }

    public function classifications(): HasMany
    {
        return $this->hasMany(FindingClassification::class);
    }

    public function overrides(): HasMany
    {
        return $this->hasMany(ReviewOverride::class)->orderBy('id');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(ReviewNote::class)->orderBy('id');
    }
}
