<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FindingCheck extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['run_id', 'finding_id', 'category', 'source', 'status', 'reason', 'quotes', 'kb_refs',
        'issues', 'details', 'needs_human_review'];

    protected function casts(): array
    {
        return ['quotes' => 'array', 'kb_refs' => 'array', 'issues' => 'array', 'details' => 'array',
            'needs_human_review' => 'boolean'];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(ValidationRun::class, 'run_id');
    }

    public function finding(): BelongsTo
    {
        return $this->belongsTo(Finding::class);
    }
}
