<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Report;
use App\Models\User;
use App\Support\DateRange;
use Illuminate\Http\Request;
use Illuminate\View\View;

// DESIGN 19.12, FR-ADM-02, FR-AUD-02: log aktivitas seluruh sistem, hanya baca (FR-AUD-01).
class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'actor' => ['nullable', 'regex:/^(system|\d+)$/'],
            'action' => ['nullable', 'string', 'max:60'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'report' => ['nullable', 'string', 'max:100'],
        ]);

        $query = DateRange::apply(AuditLog::query(), $filters['from'] ?? null, $filters['to'] ?? null)
            ->when($filters['actor'] ?? null, fn ($q, $a) => $a === 'system' ? $q->whereNull('actor_id') : $q->where('actor_id', (int) $a))
            ->when($filters['action'] ?? null, fn ($q, $a) => $q->where('action', $a))
            // Laporan: nomor ID persis, atau kode/nama proyek.
            ->when($filters['report'] ?? null, function ($q, $r) {
                if (ctype_digit($r)) {
                    return $q->where('report_id', (int) $r);
                }
                $like = '%'.addcslashes($r, '%_\\').'%';

                return $q->whereIn('report_id', Report::select('id')->where(fn ($w) => $w->where('project_name', 'like', $like)->orWhere('project_code', 'like', $like)));
            });

        $logs = $query->with('actor:id,name,email')->latest('id')->paginate(50)->withQueryString();

        return view('admin.audit.index', [
            'logs' => $logs,
            'filters' => $filters,
            'users' => User::orderBy('name')->get(['id', 'name']),
            'actions' => AuditLog::query()->distinct()->orderBy('action')->pluck('action'),
            // Nama laporan hanya untuk baris di halaman ini.
            'reports' => Report::whereIn('id', $logs->pluck('report_id')->filter()->unique())->pluck('project_name', 'id'),
        ]);
    }
}
