<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ReportStatus;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Report;
use App\Models\User;
use App\Support\ReportFilters;
use App\Support\RunSummary;
use Illuminate\Http\Request;
use Illuminate\View\View;

// PRD 5: Admin melihat seluruh laporan (memantau pemrosesan dan memproses ulang laporan FAILED).
class ReportController extends Controller
{
    public function index(Request $request): View
    {
        $filters = ReportFilters::validate($request, ['owner' => ['nullable', 'integer', 'exists:users,id']]);
        $reports = ReportFilters::apply(Report::query(), $filters)
            ->when($filters['owner'] ?? null, fn ($q, $id) => $q->where('owner_id', $id))
            ->with(['owner', 'currentRevision.latestCompletedRun'])
            ->latest('updated_at')->paginate(25)->withQueryString();

        return view('admin.reports.index', [
            'reports' => $reports,
            'filters' => $filters,
            'summaries' => RunSummary::forReports($reports->getCollection()),
            'statuses' => ReportStatus::cases(),
            'owners' => User::where('role', Role::Pentester->value)->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
