<?php

namespace App\Policies;

use App\Enums\ReportStatus;
use App\Models\Report;
use App\Models\ReviewAction;
use App\Models\User;
use Illuminate\Auth\Access\Response;

// DESIGN 12.3. Objek yang tidak boleh diakses menghasilkan 404 (ERR-10, SEC-13).
class ReportPolicy
{
    public function viewAny(User $user): bool
    {
        return true; // daftar selalu disaring lewat Report::visibleTo()
    }

    public function view(User $user, Report $report): Response
    {
        return $this->canSee($user, $report) ? Response::allow() : Response::denyAsNotFound();
    }

    public function create(User $user): bool
    {
        return $user->isPentester();
    }

    /** BR-09 / FR-UPL-05: revisi hanya oleh pemilik saat RETURNED dan tidak sedang diklaim (BR-05). */
    public function uploadRevision(User $user, Report $report): Response
    {
        if (! $user->isPentester() || $report->owner_id !== $user->id) {
            return Response::denyAsNotFound();
        }

        return $report->status === ReportStatus::Returned && $report->claimed_by === null
            ? Response::allow()
            // DESIGN 11.4: revisi pada status yang salah adalah konflik status (409).
            : Response::denyWithStatus(409, $report->claimed_by !== null
                ? 'Laporan sedang ditinjau reviewer. Revisi belum dapat diunggah.'
                : 'Revisi hanya dapat diunggah untuk laporan berstatus Dikembalikan.');
    }

    /** FR-VAL-07: laporan FAILED dapat diproses ulang oleh Admin (pentester: TBD). */
    public function reprocess(User $user, Report $report): bool
    {
        return $user->isAdmin() && $report->status === ReportStatus::Failed;
    }

    /** BR-08 dan Q-03(b): klaim PENDING_REVIEW atau RETURNED sumber AI. */
    public function claim(User $user, Report $report): Response
    {
        if (! $user->isReviewer()) {
            return Response::deny();
        }
        if (! $this->canSee($user, $report)) {
            return Response::denyAsNotFound();
        }

        return $report->status === ReportStatus::PendingReview || $report->isReturnedByAi()
            ? Response::allow()
            : Response::deny('Laporan ini tidak dapat diklaim pada status saat ini.');
    }

    /** Aksi pemegang klaim: lepas, catatan, override, setujui, kembalikan (ReviewPolicy DESIGN 12.3). */
    public function act(User $user, Report $report): Response
    {
        if (! $user->isReviewer()) {
            return Response::deny();
        }
        if (! $this->canSee($user, $report)) {
            return Response::denyAsNotFound();
        }
        if ($report->status !== ReportStatus::InReview) {
            return Response::deny('Laporan belum diklaim.');
        }

        return $report->claimed_by === $user->id
            ? Response::allow()
            : Response::deny('Laporan sedang direview oleh pengguna lain.');
    }

    private function canSee(User $user, Report $report): bool
    {
        if ($user->isAdmin()) {
            return true;
        }
        if ($user->isPentester()) {
            return $report->owner_id === $user->id;
        }

        return in_array($report->status->value, ReportStatus::reviewerVisible(), true)
            || ReviewAction::where('report_id', $report->id)->where('reviewer_id', $user->id)->exists();
    }
}
