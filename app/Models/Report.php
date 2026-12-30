<?php

namespace App\Models;

use App\Enums\ReportStatus;
use App\Enums\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Report extends Model
{
    protected $fillable = ['owner_id', 'project_name', 'project_code', 'notes', 'status', 'status_source',
        'current_revision_id', 'latest_revision_no', 'claimed_by', 'claimed_at', 'claim_expires_at',
        'claim_return_status', 'status_changed_at'];

    protected function casts(): array
    {
        return [
            'status' => ReportStatus::class,
            'claimed_at' => 'datetime',
            'claim_expires_at' => 'datetime',
            'status_changed_at' => 'datetime',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function claimer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'claimed_by');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(ReportRevision::class)->orderBy('revision_no');
    }

    public function currentRevision(): BelongsTo
    {
        return $this->belongsTo(ReportRevision::class, 'current_revision_id');
    }

    public function reviewActions(): HasMany
    {
        return $this->hasMany(ReviewAction::class)->orderBy('id');
    }

    public function notesList(): HasMany
    {
        return $this->hasMany(ReviewNote::class)->orderBy('id');
    }

    public function overrides(): HasMany
    {
        return $this->hasMany(ReviewOverride::class)->orderBy('id');
    }

    /** RETURNED oleh AI (BR-01). */
    public function isReturnedByAi(): bool
    {
        return $this->status === ReportStatus::Returned && $this->status_source === 'ai';
    }

    /** Laporan RETURNED-AI yang sedang ditinjau reviewer (BR-05, keputusan pengguna poin 3). */
    public function isAiReturnUnderReview(): bool
    {
        return $this->status === ReportStatus::InReview && $this->claim_return_status === ReportStatus::Returned->value;
    }

    /** Label status untuk pentester (BR-05). */
    public function statusLabelFor(User $user): string
    {
        if ($user->isPentester() && $this->isAiReturnUnderReview()) {
            return 'Dikembalikan (sedang ditinjau reviewer)';
        }

        // Mode tanpa reviewer: APPROVED oleh sistem disebut "Lolos pemeriksaan", bukan "Disetujui" (keputusan manusia).
        if ($this->status === ReportStatus::Approved && $this->status_source === 'ai') {
            return 'Lolos pemeriksaan';
        }

        $label = $this->status->label();
        if ($this->status === ReportStatus::Returned && $this->status_source) {
            $label .= $this->status_source === 'ai' ? ' oleh AI' : ' oleh reviewer';
        }

        return $label;
    }

    /** DESIGN 12.2: scope query per role agar daftar tidak bergantung pada view. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return match ($user->role) {
            Role::Admin => $query,
            Role::Pentester => $query->where('owner_id', $user->id),
            Role::Reviewer => $query->where(function (Builder $q) use ($user) {
                $q->whereIn('status', ReportStatus::reviewerVisible())
                    // FR-RVW-07: laporan yang pernah diperiksanya tetap terlihat untuk riwayat.
                    ->orWhereIn('id', ReviewAction::query()->select('report_id')->where('reviewer_id', $user->id));
            }),
        };
    }

    /** FR-RVW-01: antrean review = PENDING_REVIEW, IN_REVIEW, dan RETURNED sumber AI (Q-03 b). */
    public function scopeReviewQueue(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q
            ->whereIn('status', [ReportStatus::PendingReview->value, ReportStatus::InReview->value])
            ->orWhere(fn ($q) => $q->where('status', ReportStatus::Returned->value)->where('status_source', 'ai')));
    }

    public function scopeOwnedBy(Builder $query, User $user): Builder
    {
        return $query->where('owner_id', $user->id);
    }
}
