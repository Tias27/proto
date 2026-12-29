<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExtractionResult;
use App\Models\TemplateProfile;
use App\Services\Audit\AuditLogger;
use App\Services\Extraction\Segmenter;
use App\Services\Extraction\TemplateConfig;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * DESIGN 19.11, FR-ADM-01, FR-EXT-07: profil template segmentasi.
 * Profil tidak diubah di tempat: setiap perubahan disimpan sebagai versi baru agar hasil ekstraksi lama tetap dapat ditelusuri.
 * Profil aktif hanya satu dan berlaku untuk ekstraksi berikutnya.
 */
class TemplateController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', TemplateProfile::class);

        $profiles = TemplateProfile::orderByDesc('is_active')->orderBy('name')->orderByDesc('version')->get();
        $base = $profiles->firstWhere('id', (int) $request->query('base')) ?? $profiles->firstWhere('is_active', true);

        return view('admin.templates.index', [
            'profiles' => $profiles,
            'base' => $base,
            'draft' => old('config', json_encode($base?->config ?? TemplateConfig::dummyDefault(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)),
            'samples' => $this->samples(),
            'preview' => session('template_preview'),
        ]);
    }

    public function show(TemplateProfile $template): View
    {
        Gate::authorize('view', $template);

        return view('admin.templates.show', [
            'profile' => $template->load('creator:id,name'),
            'json' => json_encode($template->config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'usage' => ExtractionResult::where('template_profile_id', $template->id)->count(),
        ]);
    }

    public function export(TemplateProfile $template): Response
    {
        Gate::authorize('view', $template);
        $name = 'template-'.str($template->name)->slug().'-v'.$template->version.'.json';

        return response()->streamDownload(function () use ($template) {
            echo json_encode([
                'name' => $template->name, 'version' => $template->version, 'is_dummy' => $template->is_dummy, 'config' => $template->config,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }, $name, ['Content-Type' => 'application/json', 'Cache-Control' => 'private, no-store']);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', TemplateProfile::class);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'config' => ['required', 'string', 'max:100000'],
            'is_dummy' => ['nullable', 'boolean'],
            'activate' => ['nullable', 'boolean'],
        ], [], ['name' => 'nama profil', 'config' => 'konfigurasi']);
        $config = $this->decode($data['config']);

        $profile = DB::transaction(function () use ($data, $config, $request) {
            $version = (int) TemplateProfile::where('name', $data['name'])->lockForUpdate()->max('version') + 1;
            $profile = TemplateProfile::create([
                'name' => $data['name'], 'version' => $version, 'config' => $config,
                'is_active' => false, 'is_dummy' => (bool) ($data['is_dummy'] ?? false), 'created_by' => $request->user()->id,
            ]);
            $this->audit->log('template.created', $profile, after: ['name' => $profile->name, 'version' => $version, 'is_dummy' => $profile->is_dummy]);
            if ($data['activate'] ?? false) {
                $this->makeActive($profile);
            }

            return $profile;
        });

        return redirect()->route('admin.templates.show', $profile)
            ->with('success', "Profil {$profile->name} v{$profile->version} tersimpan".($profile->is_active ? ' dan aktif untuk ekstraksi berikutnya.' : '.'));
    }

    public function activate(TemplateProfile $template): RedirectResponse
    {
        Gate::authorize('update', $template);
        if ($template->is_active) {
            return back()->with('success', 'Profil ini sudah aktif.');
        }
        DB::transaction(fn () => $this->makeActive($template));

        return back()->with('success', "Profil {$template->name} v{$template->version} aktif untuk ekstraksi berikutnya.");
    }

    /** Pratinjau segmentasi pada blok hasil ekstraksi yang tersimpan; tidak menyimpan apa pun. */
    public function preview(Request $request): RedirectResponse
    {
        Gate::authorize('viewAny', TemplateProfile::class);
        $data = $request->validate([
            'config' => ['required', 'string', 'max:100000'],
            'extraction_id' => ['required', 'integer', 'exists:extraction_results,id'],
        ], [], ['config' => 'konfigurasi', 'extraction_id' => 'laporan contoh']);
        $config = $this->decode($data['config']);

        $extraction = ExtractionResult::with('revision.report:id,project_name,project_code')->findOrFail($data['extraction_id']);
        $blocks = $extraction->payload['blocks'] ?? [];
        $result = (new Segmenter($config))->segment($blocks);

        return redirect()->to(strtok(url()->previous(), '#').'#preview')->withInput()->with('template_preview', [
            'extraction_id' => $extraction->id,
            'label' => $this->sampleLabel($extraction),
            'stored_count' => $extraction->finding_count,
            'findings' => array_map(fn ($f) => [
                'ordinal' => $f['ordinal'], 'title' => $f['title'], 'template_match' => $f['template_match'],
                'cvss' => $f['cvss_score'], 'severity' => $f['severity'], 'images' => count($f['image_ids']),
                'warnings' => $f['warnings'],
            ], $result['findings']),
            'unmatched' => $result['unmatched'],
            'warnings' => array_column($result['warnings'], 'message'),
        ]);
    }

    private function makeActive(TemplateProfile $profile): void
    {
        $previous = TemplateProfile::where('is_active', true)->lockForUpdate()->get();
        TemplateProfile::whereKeyNot($profile->id)->where('is_active', true)->update(['is_active' => false]);
        $profile->forceFill(['is_active' => true])->save();
        $this->audit->log('template.activated', $profile,
            before: ['active' => $previous->map(fn ($p) => $p->name.' v'.$p->version)->all()],
            after: ['active' => $profile->name.' v'.$profile->version]);
    }

    /** @return array<string, mixed> */
    private function decode(string $json): array
    {
        try {
            $config = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw ValidationException::withMessages(['config' => 'Konfigurasi bukan JSON yang valid.']);
        }
        $errors = TemplateConfig::validate($config);
        if ($errors) {
            throw ValidationException::withMessages(['config' => $errors]);
        }

        return $config;
    }

    /** @return array<int, string> */
    private function samples(): array
    {
        return ExtractionResult::with('revision.report:id,project_name,project_code')
            ->latest('id')->limit(50)->get(['id', 'revision_id', 'finding_count'])
            ->mapWithKeys(fn ($e) => [$e->id => $this->sampleLabel($e)])->all();
    }

    private function sampleLabel(ExtractionResult $e): string
    {
        $r = $e->revision?->report;

        return ($r ? "{$r->project_code} · {$r->project_name}" : 'Laporan').' · revisi '.($e->revision?->revision_no ?? '-')." · {$e->finding_count} finding";
    }
}
