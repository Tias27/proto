<?php

namespace Tests\Feature\Kb;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\KbChunk;
use App\Models\KbChunkEmbedding;
use App\Models\KbDocument;
use App\Models\KbVersion;
use App\Models\User;
use App\Services\Ai\AiException;
use App\Services\Ai\EmbeddingProvider;
use App\Services\Kb\KbNotActive;
use App\Services\Kb\KbRetriever;
use Database\Seeders\KbDummySeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\DummyFixtures;
use Tests\TestCase;

/**
 * FR-KB-01 s.d. FR-KB-05, RAG-01 s.d. RAG-07, ERR-07, ERR-08.
 * Memakai DatabaseTruncation, bukan transaksi: index FULLTEXT InnoDB baru memuat baris setelah commit.
 */
class KbTest extends TestCase
{
    use DatabaseTruncation, DummyFixtures;

    private User $admin;

    /** Embedding palsu: bag-of-words 64 dimensi. Batch ke-n dalam $failBatches gagal. */
    private object $fakeEmbeddings;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['ai.base_url' => 'https://ai.test/v1', 'ai.embedding_base_url' => 'https://embed.test/v1', 'ai.embedding_api_key' => 'k',
            'ai.embedding_model' => null]);
        $this->admin = User::factory()->create(['role' => Role::Admin]);
        $this->fakeEmbeddings = new class implements EmbeddingProvider
        {
            public array $failBatches = [];

            public int $calls = 0;

            public string $model = 'embed-uji';

            /** @var list<array{purpose: string, titles: array}> */
            public array $log = [];

            public function embed(array $texts, string $purpose = self::DOCUMENT, array $titles = []): array
            {
                $this->calls++;
                $this->log[] = ['purpose' => $purpose, 'titles' => $titles];
                if (in_array($this->calls, $this->failBatches, true)) {
                    throw new AiException('ERR-05', 'gagal');
                }

                return array_map(function ($t) {
                    $v = array_fill(0, 64, 0.0);
                    foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($t), -1, PREG_SPLIT_NO_EMPTY) as $w) {
                        $v[crc32($w) % 64] += 1.0;
                    }

                    return $v;
                }, $texts);
            }

            public function modelName(): string
            {
                return $this->model;
            }

            public function dimension(): int
            {
                return 64;
            }
        };
        $this->app->instance(EmbeddingProvider::class, $this->fakeEmbeddings);
    }

    private function txt(string $content, string $name = 'standar.txt'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    private function upload(string $content, array $meta = []): KbDocument
    {
        $this->actingAs($this->admin)->post(route('admin.kb.documents.store'), $meta + [
            'title' => 'Standar Uji', 'category' => 'severity_cvss', 'effective_date' => '2026-01-01', 'is_dummy' => '1',
            'file' => $this->txt($content),
        ])->assertRedirect()->assertSessionHasNoErrors();

        return KbDocument::latest('id')->firstOrFail();
    }

    private function retriever(): KbRetriever
    {
        return app(KbRetriever::class);
    }

    public function test_upload_ingests_chunks_and_activates_version(): void
    {
        $doc = $this->upload("# Skala CVSS\n\nSkor 7.0 sampai 8.9 adalah High.\n\n# Vektor\n\nVektor ditulis lengkap dengan awalan.");

        $version = $doc->versions()->firstOrFail();
        $this->assertSame('active', $version->status);
        $this->assertSame(2, $version->chunk_count);
        $this->assertSame('unavailable', $version->embedding_status, 'model embedding tidak dikonfigurasi');
        $this->assertSame(['skipped', 'skipped'], KbChunk::orderBy('ordinal')->pluck('embedding_status')->all());
        $this->assertStringStartsWith('kb/', $version->storage_key);
        Storage::disk('local')->assertExists($version->storage_key);
        $this->assertTrue($doc->is_dummy);
        $this->assertSame(['kb.document_created', 'kb.version_uploaded', 'kb.version_activated'], AuditLog::orderBy('id')->pluck('action')->all());

        $set = $this->retriever()->requireActiveVersionSet();
        $this->assertSame([$version->id], array_column($set, 'version_id'));
        $res = $this->retriever()->retrieve('severity High skor', array_column($set, 'version_id'));
        $this->assertSame('fulltext', $res->mode);
        $this->assertSame('Skala CVSS', $res->refs[0]['heading_path']);
        $this->assertSame('KB-REF-1', $res->refs[0]['ref']);
        $this->assertSame(1, $res->refs[0]['fulltext_rank']);
    }

    public function test_no_active_kb_raises_err07_and_irrelevant_query_finds_nothing(): void
    {
        try {
            $this->retriever()->requireActiveVersionSet();
            $this->fail('KbNotActive tidak dilempar');
        } catch (KbNotActive $e) {
            $this->assertSame('Knowledge base belum aktif.', $e->getMessage());
        }
        $this->actingAs($this->admin)->get(route('admin.kb.index'))->assertOk()->assertSee('Knowledge base belum aktif.');

        $doc = $this->upload("# Bab\n\nIsi tentang skor severity.");
        $res = $this->retriever()->retrieve('zzqx qqwv', [$doc->activeVersion->id]);
        $this->assertFalse($res->found(), 'ERR-08: tidak ada referensi relevan');
        $this->assertFalse($this->retriever()->retrieve('[[DOMAIN_01]]', [$doc->activeVersion->id])->found());
    }

    public function test_new_version_supersedes_old_and_old_set_still_resolves_old_chunks(): void
    {
        $doc = $this->upload("# Lama\n\nKetentuan lama tentang severity.");
        $v1 = $doc->activeVersion;

        $this->actingAs($this->admin)->post(route('admin.kb.versions.store', $doc), [
            'file' => $this->txt("# Baru\n\nKetentuan baru tentang severity.", 'v2.txt'), 'effective_date' => '2026-06-01',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $v1->refresh();
        $v2 = $doc->refresh()->activeVersion;
        $this->assertSame('superseded', $v1->status);
        $this->assertSame(2, $v2->version_no);
        $this->assertSame('2026-06-01', $doc->effective_date->toDateString());
        $this->assertSame(1, KbChunk::where('kb_version_id', $v1->id)->count(), 'chunk versi lama tetap tersimpan (FR-KB-04)');

        // Run yang dimulai sebelum pembaruan memakai himpunan versi lama (FR-KB-04).
        $old = $this->retriever()->retrieve('ketentuan severity', [$v1->id]);
        $this->assertSame('Lama', $old->refs[0]['heading_path']);
        $new = $this->retriever()->retrieve('ketentuan severity', array_column($this->retriever()->activeVersionSet(), 'version_id'));
        $this->assertSame(['Baru'], array_column($new->refs, 'heading_path'));

        // Isi sama dengan versi aktif ditolak.
        $this->actingAs($this->admin)->post(route('admin.kb.versions.store', $doc), ['file' => $this->txt("# Baru\n\nKetentuan baru tentang severity.", 'v3.txt')])
            ->assertSessionHasErrorsIn('newVersion', ['file']);
        $this->assertSame(2, $doc->versions()->count());
    }

    public function test_deactivate_hides_chunks_from_new_retrieval_and_new_version_reactivates(): void
    {
        $doc = $this->upload("# Bab\n\nAturan severity.");
        $version = $doc->activeVersion;

        $this->actingAs($this->admin)->post(route('admin.kb.documents.deactivate', $doc))->assertRedirect();

        $this->assertFalse($doc->refresh()->is_active);
        $this->assertSame('inactive', $version->refresh()->status);
        $this->assertSame([], $this->retriever()->activeVersionSet());
        $this->assertSame(1, KbChunk::count(), 'chunk tidak dihapus');
        $this->assertTrue(AuditLog::where('action', 'kb.document_deactivated')->where('subject_id', $doc->id)->exists());

        $this->actingAs($this->admin)->post(route('admin.kb.versions.store', $doc), ['file' => $this->txt("# Bab\n\nAturan severity versi dua.", 'v2.txt')])
            ->assertSessionHasNoErrors();
        $this->assertTrue($doc->refresh()->is_active);
        $this->assertSame(2, $doc->activeVersion->version_no);
        $this->assertSame('inactive', $version->refresh()->status, 'versi yang dinonaktifkan tidak berubah');
    }

    public function test_partial_embedding_failure_is_visible_and_hybrid_retrieval_uses_vectors(): void
    {
        config(['ai.embedding_model' => 'embed-uji', 'ai.rag.embedding_batch' => 1]);
        $this->fakeEmbeddings->failBatches = [2];

        $doc = $this->upload("# Satu\n\nInjeksi SQL pada parameter.\n\n# Dua\n\nCookie tanpa HttpOnly.\n\n# Tiga\n\nSkor CVSS dan severity.");
        $version = $doc->activeVersion;

        $this->assertSame('active', $version->status, 'versi tetap aktif walau embedding sebagian gagal');
        $this->assertSame('partial', $version->embedding_status);
        $this->assertSame(2, $version->embedded_count);
        $this->assertSame('embed-uji', $version->embedding_model);
        $this->assertSame(['done', 'failed', 'done'], KbChunk::orderBy('ordinal')->pluck('embedding_status')->all());
        $this->assertSame(64, KbChunkEmbedding::firstOrFail()->dimension);
        $this->actingAs($this->admin)->get(route('admin.kb.index'))->assertSee('Sebagian gagal')->assertSee('2/3 chunk');

        $this->assertSame('document', $this->fakeEmbeddings->log[0]['purpose']);
        $this->assertSame(['Standar Uji > Satu'], $this->fakeEmbeddings->log[0]['titles'], 'judul dokumen + jalur heading dikirim');

        $res = $this->retriever()->retrieve('skor cvss severity', [$version->id]);
        $this->assertSame('query', end($this->fakeEmbeddings->log)['purpose']);
        $this->assertSame('hybrid', $res->mode);
        $this->assertSame('Tiga', $res->refs[0]['heading_path']);
        $this->assertSame(1, $res->refs[0]['vector_rank']);
        $this->assertNotNull($res->refs[0]['cosine']);

        // Chunk gagal embedding tetap dapat ditemukan lewat FULLTEXT.
        $cookie = $this->retriever()->retrieve('cookie httponly', [$version->id]);
        $this->assertSame('Dua', $cookie->refs[0]['heading_path']);
        $this->assertNull($cookie->refs[0]['vector_rank']);

        // RAG-03: vektor model lain tidak dibandingkan.
        config(['ai.embedding_model' => 'model-lain']);
        $this->fakeEmbeddings->model = 'model-lain';
        $this->assertSame('fulltext', $this->retriever()->retrieve('skor cvss', [$version->id])->mode);
    }

    /** Dokumen yang diproses sebelum embedding tersedia, atau dengan model lain, dihitung ulang tanpa mengubah chunk. */
    public function test_kb_reembed_command_embeds_active_versions_with_current_model(): void
    {
        $doc = $this->upload("# Satu\n\nSkor CVSS.\n\n# Dua\n\nCookie.");
        $version = $doc->activeVersion;
        $chunkIds = KbChunk::orderBy('id')->pluck('id')->all();
        $this->assertSame('unavailable', $version->embedding_status);

        $this->artisan('kb:reembed')->assertExitCode(1)->expectsOutputToContain('Embedding belum dikonfigurasi');

        config(['ai.embedding_model' => 'embed-uji']);
        $this->artisan('kb:reembed')->assertExitCode(0);
        $version->refresh();
        $this->assertSame(['complete', 'embed-uji', 2], [$version->embedding_status, $version->embedding_model, $version->embedded_count]);
        $this->assertSame($chunkIds, KbChunk::orderBy('id')->pluck('id')->all(), 'chunk tidak diubah');
        $this->assertSame('active', $version->status);
        $this->assertTrue(AuditLog::where('action', 'kb.reembedded')->where('subject_id', $version->id)->exists());

        $this->artisan('kb:reembed')->assertExitCode(0)->expectsOutputToContain('Semua versi aktif sudah memakai embed-uji');

        // Ganti model: vektor lama diganti, tidak dicampur (RAG-03).
        config(['ai.embedding_model' => 'model-baru']);
        $this->fakeEmbeddings->model = 'model-baru';
        $this->artisan('kb:reembed')->assertExitCode(0);
        $this->assertSame(['model-baru'], KbChunkEmbedding::distinct()->pluck('model')->all());
        $this->assertSame(2, KbChunkEmbedding::count());
    }

    public function test_query_embedding_failure_falls_back_to_fulltext(): void
    {
        config(['ai.embedding_model' => 'embed-uji']);
        $doc = $this->upload("# Tiga\n\nSkor CVSS dan severity.");
        $this->fakeEmbeddings->failBatches = [$this->fakeEmbeddings->calls + 1];

        $res = $this->retriever()->retrieve('skor cvss', [$doc->activeVersion->id]);
        $this->assertSame('fulltext', $res->mode);
        $this->assertTrue($res->found());
        $this->assertNotEmpty($res->warnings);
    }

    public function test_non_dummy_document_is_not_embedded_over_http_endpoint(): void
    {
        config(['ai.embedding_model' => 'embed-uji', 'ai.embedding_base_url' => 'http://embed.test/v1']);

        $doc = $this->upload("# Bab\n\nIsi standar asli.", ['is_dummy' => '0']);
        $this->assertSame('unavailable', $doc->activeVersion->embedding_status);
        $this->assertSame(0, $this->fakeEmbeddings->calls, 'SEC-16: tidak ada teks KB asli yang dikirim lewat HTTP');

        $dummy = $this->upload("# Bab\n\nIsi contoh.", ['title' => 'Contoh']);
        $this->assertSame('complete', $dummy->activeVersion->embedding_status);
    }

    public function test_unreadable_new_version_fails_and_keeps_previous_active(): void
    {
        $doc = $this->upload("# Bab\n\nAturan severity.");
        $v1 = $doc->activeVersion;

        $this->actingAs($this->admin)->post(route('admin.kb.versions.store', $doc), ['file' => $this->txt("# Hanya heading\n\n## Tanpa isi", 'v2.txt')])
            ->assertSessionHasNoErrors();

        $v2 = KbVersion::where('kb_document_id', $doc->id)->where('version_no', 2)->firstOrFail();
        $this->assertSame('failed', $v2->status);
        $this->assertSame('Tidak ada teks yang dapat dibaca dari dokumen.', $v2->error_message);
        $this->assertSame('active', $v1->refresh()->status);
        $this->assertTrue(AuditLog::where('action', 'kb.ingest_failed')->exists());
        $this->actingAs($this->admin)->get(route('admin.kb.documents.show', $doc))->assertOk()
            ->assertSee('Gagal diproses')->assertSee('Tidak ada teks yang dapat dibaca dari dokumen.');
    }

    public function test_upload_validation_uses_content_checks(): void
    {
        $this->actingAs($this->admin)->post(route('admin.kb.documents.store'), [
            'title' => 'Palsu', 'category' => 'naming', 'effective_date' => '2026-01-01',
            'file' => UploadedFile::fake()->createWithContent('standar.pdf', 'bukan pdf'),
        ])->assertSessionHasErrorsIn('createDocument', ['file']);

        $this->actingAs($this->admin)->post(route('admin.kb.documents.store'), [
            'title' => 'Format', 'category' => 'naming', 'effective_date' => '2026-01-01',
            'file' => UploadedFile::fake()->createWithContent('standar.doc', 'x'),
        ])->assertSessionHasErrorsIn('createDocument', ['file']);

        $this->actingAs($this->admin)->post(route('admin.kb.documents.store'), [
            'title' => '', 'category' => 'tidak-ada', 'effective_date' => 'bukan tanggal', 'file' => $this->txt('isi'),
        ])->assertSessionHasErrorsIn('createDocument', ['title', 'category', 'effective_date']);

        $this->assertSame(0, KbDocument::count());
        $this->assertSame([], Storage::disk('local')->allFiles('kb'), 'tidak ada file tersisa bila validasi gagal');
    }

    public function test_only_admin_can_manage_kb(): void
    {
        $doc = $this->upload("# Bab\n\nIsi.");
        foreach ([Role::Pentester, Role::Reviewer] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get(route('admin.kb.index'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.kb.documents.show', $doc))->assertForbidden();
            $this->actingAs($user)->post(route('admin.kb.documents.store'), ['title' => 'x', 'category' => 'naming', 'effective_date' => '2026-01-01', 'file' => $this->txt('isi')])->assertForbidden();
            $this->actingAs($user)->post(route('admin.kb.versions.store', $doc), ['file' => $this->txt('isi baru')])->assertForbidden();
            $this->actingAs($user)->post(route('admin.kb.documents.deactivate', $doc))->assertForbidden();
        }
        $this->assertTrue($doc->refresh()->is_active);
        $this->assertSame(1, KbDocument::count());
        // Tidak ada URL publik untuk file KB.
        $this->assertFileDoesNotExist(public_path('storage/'.$doc->activeVersion->storage_key));
    }

    public function test_show_page_lists_versions_and_chunks(): void
    {
        $doc = $this->upload("# Skala\n\nIsi bagian skala.\n\n# Vektor\n\nIsi bagian vektor.");

        $this->actingAs($this->admin)->get(route('admin.kb.documents.show', $doc))->assertOk()
            ->assertSee('Riwayat versi')->assertSee('Chunk versi 1')->assertSee('Skala')->assertSee('Isi bagian vektor.')
            ->assertSee('Dokumen DUMMY')->assertSee('Hasil validasi yang sudah selesai tetap menunjuk versi lama');
    }

    /** RAG-01: PDF dan DOCX memakai parser laporan. Gambar tidak ikut disimpan untuk KB. */
    public function test_pdf_and_docx_are_ingested_with_heading_paths(): void
    {
        foreach (['dummy-lengkap-heading.docx', 'dummy-lengkap-heading.pdf'] as $i => $name) {
            $this->actingAs($this->admin)->post(route('admin.kb.documents.store'), [
                'title' => "Dokumen {$i}", 'category' => 'template', 'effective_date' => '2026-01-01', 'is_dummy' => '1',
                'file' => $this->dummyUpload($name),
            ])->assertSessionHasNoErrors();
            $version = KbDocument::where('title', "Dokumen {$i}")->firstOrFail()->activeVersion;

            $this->assertNotNull($version, $name);
            $this->assertGreaterThan(3, $version->chunk_count, $name);
            $this->assertTrue(KbChunk::where('kb_version_id', $version->id)->where('heading_path', 'like', '%>%')->exists(), "{$name}: jalur heading bertingkat");
            $res = $this->retriever()->retrieve('SQL Injection endpoint', [$version->id]);
            $this->assertTrue($res->found(), $name);
        }
        $this->assertSame([], Storage::disk('local')->allFiles('images'), 'gambar hasil parser dibuang');
        $this->assertSame([], glob(storage_path('app/private/tmp/*')) ?: [], 'folder kerja sementara dihapus');
        $this->assertNotNull(KbChunk::whereNotNull('page')->first(), 'halaman PDF tersimpan');
    }

    public function test_dummy_seeder_creates_labelled_active_kb(): void
    {
        $this->seed(KbDummySeeder::class);
        $this->seed(KbDummySeeder::class); // idempoten

        $this->assertSame(count(KbDummySeeder::DOCUMENTS), KbDocument::count());
        $this->assertSame(KbDocument::count(), KbDocument::where('is_dummy', true)->count());
        $set = $this->retriever()->requireActiveVersionSet();
        $this->assertCount(count(KbDummySeeder::DOCUMENTS), $set);
        foreach (KbChunk::where('heading_path', 'not like', '%>%')->get() as $intro) {
            $this->assertStringContainsString('DOKUMEN DUMMY', $intro->body);
        }

        $res = $this->retriever()->retrieve(KbRetriever::queryForFinding([
            'title' => 'Severity tidak sesuai skor CVSS', 'severity' => 'Medium', 'description' => 'Skor 7.5 ditulis sebagai Medium.',
        ]), array_column($set, 'version_id'));
        $this->assertSame('severity_cvss', $res->refs[0]['category']);
    }
}
