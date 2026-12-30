<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\KbDocument;
use App\Models\KbVersion;
use App\Services\Ai\AiCapabilities;
use App\Services\Documents\InvalidDocument;
use App\Services\Kb\KbRetriever;
use App\Services\Kb\KbService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * DESIGN 19.10, FR-KB-01 s.d. FR-KB-05: daftar dokumen, unggah dokumen dan versi, nonaktifkan, lihat chunk.
 */
class KbController extends Controller
{
    public function __construct(private readonly KbService $kb) {}

    public function index(KbRetriever $retriever, AiCapabilities $caps): View
    {
        Gate::authorize('viewAny', KbDocument::class);

        $documents = KbDocument::with(['activeVersion', 'latestVersion'])
            ->orderByDesc('is_active')->orderBy('category')->orderBy('title')->get();

        return view('admin.kb.index', [
            'documents' => $documents,
            'activeSet' => $retriever->activeVersionSet(),
            'processing' => KbVersion::where('status', 'processing')->exists(),
            'embeddingModel' => $caps->embeddingModel(),
            'https' => $caps->embeddingHttps(),
            'categories' => KbDocument::CATEGORIES,
        ]);
    }

    public function show(Request $request, KbDocument $document): View
    {
        Gate::authorize('view', $document);

        $versions = $document->versions()->with('uploader:id,name')->get();
        $selected = $versions->firstWhere('id', (int) $request->query('version'))
            ?? $versions->firstWhere('status', 'active') ?? $versions->first();

        return view('admin.kb.show', [
            'document' => $document->load('creator:id,name'),
            'versions' => $versions,
            'selected' => $selected,
            'chunks' => $selected?->chunks()->paginate(20, ['id', 'kb_version_id', 'ordinal', 'heading_path', 'page', 'body', 'char_count', 'embedding_status'])
                ->withQueryString(),
            'processing' => $versions->contains('status', 'processing'),
            'categories' => KbDocument::CATEGORIES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', KbDocument::class);
        $data = $request->validateWithBag('createDocument', [
            'title' => ['required', 'string', 'max:255'],
            'category' => ['required', Rule::in(array_keys(KbDocument::CATEGORIES))],
            'effective_date' => ['required', 'date'],
            'is_dummy' => ['nullable', 'boolean'],
            ...$this->fileRules(),
        ], $this->messages(), $this->attributes());

        $file = $request->file('file');
        $info = $this->inspect($file, 'createDocument');
        $version = $this->kb->createDocument($request->user(), [
            'title' => trim($data['title']), 'category' => $data['category'],
            'effective_date' => $data['effective_date'], 'is_dummy' => (bool) ($data['is_dummy'] ?? false),
        ], $file->getRealPath(), $file->getClientOriginalName(), $info);

        return redirect()->route('admin.kb.documents.show', $version->kb_document_id)
            ->with('success', 'Dokumen tersimpan dan sedang diproses. Versi aktif berganti setelah pemrosesan selesai.');
    }

    public function storeVersion(Request $request, KbDocument $document): RedirectResponse
    {
        Gate::authorize('update', $document);
        $data = $request->validateWithBag('newVersion', [
            'effective_date' => ['nullable', 'date'],
            ...$this->fileRules(),
        ], $this->messages(), $this->attributes());

        $file = $request->file('file');
        $info = $this->inspect($file, 'newVersion');
        try {
            $version = $this->kb->addVersion($document, $request->user(), $file->getRealPath(), $file->getClientOriginalName(), $info, $data['effective_date'] ?? null);
        } catch (InvalidDocument $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()])->errorBag('newVersion');
        }

        return redirect()->route('admin.kb.documents.show', [$document, 'version' => $version->id])
            ->with('success', "Versi {$version->version_no} tersimpan dan sedang diproses. Hasil validasi lama tidak berubah.");
    }

    public function deactivate(Request $request, KbDocument $document): RedirectResponse
    {
        Gate::authorize('update', $document);
        if (! $document->is_active) {
            return back()->with('success', 'Dokumen ini sudah nonaktif.');
        }
        $this->kb->deactivate($document, $request->user());

        return back()->with('success', 'Dokumen dinonaktifkan. Chunk-nya tidak dipakai pada validasi berikutnya.');
    }

    /** @return array<string, list<mixed>> */
    private function fileRules(): array
    {
        return ['file' => ['required', 'file', 'max:'.(config('documents.max_upload_mb') * 1024)]];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return [
            'file.required' => 'Pilih file dokumen terlebih dahulu.',
            'file.uploaded' => 'Unggahan gagal. Silakan coba lagi.',
            'file.max' => 'Ukuran file melebihi batas '.config('documents.max_upload_mb').' MB.',
        ];
    }

    /** @return array<string, string> */
    private function attributes(): array
    {
        return ['title' => 'judul', 'category' => 'kategori', 'effective_date' => 'tanggal berlaku', 'file' => 'file dokumen'];
    }

    /** @return array{kind: string, mime: string, sha256: string} */
    private function inspect(UploadedFile $file, string $bag): array
    {
        try {
            return $this->kb->inspect($file->getRealPath(), $file->getClientOriginalName());
        } catch (InvalidDocument $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()])->errorBag($bag);
        }
    }
}
