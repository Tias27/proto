<?php

namespace App\Models;

use App\Enums\FindingClass;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FindingClassification extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['run_id', 'finding_id', 'class', 'rule_codes', 'signals', 'needs_human_review',
        'review_reasons', 'fix_notes', 'ai_suggestions', 'kb_context', 'confidence'];

    protected function casts(): array
    {
        return [
            'class' => FindingClass::class,
            'rule_codes' => 'array',
            'signals' => 'array',
            'review_reasons' => 'array',
            'fix_notes' => 'array',
            'ai_suggestions' => 'array',
            'kb_context' => 'array',
            'needs_human_review' => 'boolean',
            'confidence' => 'float',
        ];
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
