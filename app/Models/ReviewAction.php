<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReviewAction extends Model
{
    use AppendOnly;

    protected $fillable = ['report_id', 'revision_id', 'reviewer_id', 'action', 'reason', 'from_status', 'to_status'];

    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function actionLabel(): string
    {
        return match ($this->action) {
            'claim' => 'Klaim',
            'release' => 'Lepas klaim',
            'expire' => 'Klaim kedaluwarsa',
            'approve' => 'Disetujui',
            'return' => 'Dikembalikan',
            default => $this->action,
        };
    }
}
