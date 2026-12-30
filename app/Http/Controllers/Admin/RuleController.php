<?php

namespace App\Http\Controllers\Admin;

use App\Enums\FindingClass;
use App\Http\Controllers\Controller;
use App\Models\ValidationRule;
use App\Services\Validation\DefaultRules;
use App\Services\Validation\RuleEngine;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * FR-CLS-03, DESIGN 19.11: Admin mengaktifkan, menonaktifkan, dan mengubah klasifikasi default aturan.
 * Setiap perubahan membentuk versi baru (riwayat tetap tersimpan) dan tercatat di audit log.
 * Perubahan berlaku untuk run validasi berikutnya; run yang sudah ada menyimpan snapshot aturannya sendiri.
 */
class RuleController extends Controller
{
    public function __construct(private readonly RuleEngine $rules) {}

    public function index(): View
    {
        Gate::authorize('viewAny', ValidationRule::class);
        $all = ValidationRule::with('changer:id,name')->orderBy('id')->get();

        return view('admin.rules.index', [
            'current' => $all->where('is_current', true)->groupBy('category'),
            'history' => $all->where('is_current', false)->groupBy('code'),
            'setVersion' => $this->rules->setVersion(),
            'categories' => DefaultRules::CATEGORY_LABELS,
        ]);
    }

    /**
     * FR-ADM-01, DESIGN 19.11: unduh aturan yang berlaku sebagai JSON untuk cadangan. Isinya sama dengan snapshot aturan
     * yang dibekukan di setiap run validasi (BR-15), ditambah deskripsi agar mudah dibaca.
     */
    public function export(): StreamedResponse
    {
        Gate::authorize('viewAny', ValidationRule::class);
        $descriptions = ValidationRule::current()->pluck('description', 'code');
        $payload = [
            'rule_set_version' => $this->rules->setVersion(),
            'exported_at' => now()->utc()->toIso8601String(),
            'rules' => array_map(fn (array $r) => ['code' => $r['code'], 'description' => $descriptions[$r['code']] ?? null] + $r, $this->rules->snapshot()),
        ];

        return response()->streamDownload(function () use ($payload) {
            echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }, 'aturan-validasi-v'.$payload['rule_set_version'].'.json', ['Content-Type' => 'application/json', 'Cache-Control' => 'private, no-store']);
    }

    public function update(Request $request, ValidationRule $rule): RedirectResponse
    {
        Gate::authorize('update', $rule);
        if (! $rule->is_current) {
            return back()->with('error', 'Versi lama aturan tidak dapat diubah. Ubah versi yang berlaku.');
        }
        $data = $request->validate([
            'is_enabled' => ['required', 'boolean'],
            'default_class' => ['required', Rule::in([FindingClass::Minor->value, FindingClass::Major->value])],
        ], [], ['is_enabled' => 'status aktif', 'default_class' => 'klasifikasi default']);

        $new = $this->rules->update($rule, ['is_enabled' => (bool) $data['is_enabled'], 'default_class' => $data['default_class']], $request->user()->id);

        return back()->with('success', $new
            ? "Aturan {$rule->code} disimpan sebagai versi {$new->version}. Berlaku untuk validasi berikutnya."
            : 'Tidak ada perubahan.');
    }
}
