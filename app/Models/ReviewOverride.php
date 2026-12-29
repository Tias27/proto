<?php

namespace App\Models;

use App\Enums\FindingClass;
use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReviewOverride extends Model
{
    use AppendOnly;

    protected $fillable = ['report_id', 'finding_id', 'run_id', 'original_class', 'new_class', 'reason', 'reviewer_id'];

    protected function casts(): array
    {
        return ['original_class' => FindingClass::class, 'new_class' => FindingClass::class];
    }

    public function finding(): BelongsTo
    {
        return $this->belongsTo(Finding::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }
}
