<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExtractionResult extends Model
{
    protected $fillable = ['revision_id', 'schema_version', 'template_profile_id', 'status', 'payload', 'warnings',
        'finding_count', 'unmatched_count'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'warnings' => 'array'];
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(ReportRevision::class, 'revision_id');
    }

    public function templateProfile(): BelongsTo
    {
        return $this->belongsTo(TemplateProfile::class);
    }
}
