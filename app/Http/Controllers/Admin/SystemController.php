<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ValidationRun;
use App\Services\Ai\AiCapabilities;
use App\Services\Audit\AuditLogger;
use App\Services\Documents\ToolChecker;
use App\Services\System\ProductionGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * DESIGN 19.14, ERR-04, FR-VAL-08: kesiapan alat CLI, kemampuan AI terverifikasi (ai:probe), dan antrean job.
 * ai:probe hanya dijalankan dari CLI (menjalankannya dari web masih TBD di DESIGN).
 */
class SystemController extends Controller
{
    public function index(ToolChecker $tools, AiCapabilities $ai, ProductionGate $gate): View
    {
        $probe = $ai->probe();

        return view('admin.system', [
            'gate' => $gate->checks(),
            'tools' => $tools->status(),
            'toolsCheckedAt' => $this->toolsCheckedAt(),
            'ai' => $ai->summary(),
            'probe' => $probe,
            'queue' => [
                'pending' => DB::table('jobs')->count(),
                'failed' => DB::table('failed_jobs')->count(),
                'oldest' => DB::table('jobs')->min('created_at'),
            ],
            'failedRuns' => ValidationRun::where('status', 'failed')->where('started_at', '>=', now()->subDay())
                ->selectRaw('error_code, count(*) as total')->groupBy('error_code')->pluck('total', 'error_code'),
        ]);
    }

    public function recheckTools(ToolChecker $tools, AuditLogger $audit): RedirectResponse
    {
        $status = $tools->status(fresh: true);
        $missing = array_keys(array_filter($status, fn ($t) => ! $t['ok']));
        $audit->log('system.tools_checked', 'Setting', after: ['missing' => $missing]);

        return back()->with($missing ? 'error' : 'success', $missing
            ? 'Pemeriksaan selesai. Belum tersedia: '.implode(', ', array_map(fn ($k) => $status[$k]['label'], $missing)).'.'
            : 'Pemeriksaan selesai. Semua alat tersedia.');
    }

    private function toolsCheckedAt(): ?string
    {
        $file = storage_path('framework/tools-status.json');
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($data) ? ($data['checked_at'] ?? null) : null;
    }
}
