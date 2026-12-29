<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ValidationRun extends Model
{
    protected $fillable = ['revision_id', 'model', 'embedding_model', 'prompt_version', 'kb_version_set', 'rule_version',
        'rules_snapshot', 'template_profile_id', 'retrieval_mode', 'vision_used', 'status', 'started_at', 'finished_at',
        'tokens_prompt', 'tokens_completion', 'tokens_total', 'ai_calls', 'ai_retries', 'error_code', 'error_message',
        'warnings', 'triggered_by'];

    protected function casts(): array
    {
        return [
            'kb_version_set' => 'array',
            'rules_snapshot' => 'array',
            'warnings' => 'array',
            'vision_used' => 'boolean',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(ReportRevision::class, 'revision_id');
    }

    public function checks(): HasMany
    {
        return $this->hasMany(FindingCheck::class, 'run_id');
    }

    public function classifications(): HasMany
    {
        return $this->hasMany(FindingClassification::class, 'run_id');
    }
}
