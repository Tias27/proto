<?php

namespace Tests\Feature\Sanitization;

use App\Enums\ReportStatus;
use App\Jobs\ValidateReportJob;
use App\Models\AuditLog;
use App\Models\Finding;
use App\Models\FindingImage;
use App\Models\Report;
use App\Models\ReportRevision;
use App\Models\SanitizationMap;
use App\Models\User;
use App\Models\ValidationRun;
use App\Services\Sanitization\SanitizationFailed;
use App\Services\Sanitization\SanitizationService;
use App\Services\Validation\ValidationPipeline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\Support\BuildsReports;
use Tests\Support\DummyFixtures;
use Tests\TestCase;

/**
 * FR-SAN-01 sampai FR-SAN-03, BR-14, DESIGN 16.4: sensor setelah ekstraksi, sebelum data dikirim ke AI.
 * Alur penuh memakai queue sync: unggah -> ekstraksi -> ValidateReportJob (langkah sensor).
 * Langkah sesudah sensor (ValidationPipeline) diganti stub di sini; alurnya diuji di tests/Feature/Validation.
 */
class SanitizationTest extends TestCase
{
    use BuildsReports, DummyFixtures, RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['sanitization.words' => ['PT Contoh Dummy Sejahtera'], 'sanitization.domain_allowlist' => []]);
        $this->owner = User::factory()->pentester()->create();
        $this->activeTemplate();
        $pipeline = Mockery::mock(ValidationPipeline::class);
        $pipeline->shouldReceive('run')->andReturn(new ValidationRun);
        $this->instance(ValidationPipeline::class, $pipeline);
    }

    private function uploadDummy(string $file = 'dummy-lengkap-heading.docx'): Report
    {
        $this->actingAs($this->owner)->postJson('/reports', [
            'project_name' => 'Dummy', 'project_code' => 'DUM-1', 'file' => $this->dummyUpload($file),
        ])->assertCreated();

        return Report::with('currentRevision')->latest('id')->firstOrFail();
    }

    public function test_upload_runs_sanitization_after_extraction(): void
    {
        $report = $this->uploadDummy();
        $revision = $report->currentRevision;

        $this->assertSame(ReportStatus::Validating, $report->status);
        $this->assertNull($revision->failure_code);

        $types = SanitizationMap::where('revision_id', $revision->id)->pluck('data_type')->unique()->sort()->values()->all();
        foreach (['DOMAIN', 'EMAIL', 'IP', 'JWT', 'SECRET'] as $type) {
            $this->assertContains($type, $types);
        }

        // Gambar: versi sensor tersimpan terpisah, versi asli tidak berubah (FR-SAN-02).
        $images = FindingImage::where('revision_id', $revision->id)->get();
        $this->assertTrue($images->every(fn ($i) => in_array($i->sensor_status, ['redacted', 'clean'], true)));
        $this->assertGreaterThan(0, $images->sum('redacted_boxes'));
        foreach ($images as $image) {
            $this->assertNotSame($image->storage_key, $image->sanitized_storage_key);
            Storage::disk('local')->assertExists([$image->storage_key, $image->sanitized_storage_key]);
        }

        $this->assertDatabaseHas('audit_logs', ['action' => 'sanitization.completed', 'report_id' => $report->id]);
    }

    public function test_sanitized_finding_data_contains_tokens_not_values(): void
    {
        $report = $this->uploadDummy();
        $result = app(SanitizationService::class)->run($report->currentRevision);

        $json = json_encode($result['findings'], JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString('alert(document.domain)', $json); // ekspresi kode bukan hostname
        foreach (['portal.dummy-corp.test', 'api.dummy-corp.test', '10.20.30.40', 'pelanggan.b@dummy-corp.test', 'eyJhbGciOiJIUzI1NiJ9', 'password=bebas'] as $secret) {
            $this->assertStringNotContainsString($secret, $json);
        }
        $this->assertMatchesRegularExpression('~\[\[DOMAIN_\d{2}\]\]~', $json);
        $this->assertStringContainsString('/auth/login', $json); // endpoint tetap terbaca
        $this->assertStringContainsString('CWE-89', $json);

        $first = reset($result['findings']);
        $this->assertArrayNotHasKey('raw_text', $first); // data minimal (SEC-08)
        $this->assertNotEmpty($first['images']);
        $this->assertSame(0, $first['images_unverified']);

        // Nilai asli dikembalikan hanya di sisi aplikasi (FR-SAN-01).
        $vault = app(SanitizationService::class)->vault($report->currentRevision);
        $this->assertStringContainsString('dummy-corp.test', $vault->restore($first['base_url']));
    }

    public function test_mapping_is_encrypted_and_values_never_reach_audit_or_logs(): void
    {
        $report = $this->uploadDummy();
        $raw = DB::table('sanitization_maps')->where('revision_id', $report->current_revision_id)->get();

        $this->assertNotEmpty($raw);
        foreach ($raw as $row) {
            $this->assertStringNotContainsString('dummy-corp', $row->value_encrypted);
            $this->assertStringNotContainsString('10.20.30.40', $row->value_encrypted);
        }
        $this->assertContains('10.20.30.40', SanitizationMap::where('revision_id', $report->current_revision_id)->get()->pluck('value_encrypted')->all());
        $this->assertStringNotContainsString('dummy-corp', AuditLog::all()->toJson());
        $this->assertArrayNotHasKey('value_encrypted', SanitizationMap::first()->toArray());
    }

    public function test_tokens_are_consistent_across_revisions_and_reruns(): void
    {
        $report = $this->uploadDummy();
        $first = $report->currentRevision;
        $tokens = SanitizationMap::where('revision_id', $first->id)->pluck('token', 'value_hash')->all();

        // Menjalankan ulang tidak membuat token atau gambar baru.
        $keys = FindingImage::where('revision_id', $first->id)->pluck('sanitized_storage_key')->all();
        app(SanitizationService::class)->run($first);
        $this->assertSame(count($tokens), SanitizationMap::where('revision_id', $first->id)->count());
        $this->assertSame($keys, FindingImage::where('revision_id', $first->id)->pluck('sanitized_storage_key')->all());

        // Revisi berikutnya dari laporan yang sama memakai token yang sama untuk nilai yang sama.
        $report->forceFill(['status' => ReportStatus::Returned, 'status_source' => 'ai'])->save();
        $this->actingAs($this->owner)->postJson("/reports/{$report->id}/revisions", ['file' => $this->dummyUpload('dummy-lengkap-heading.pdf')])->assertCreated();
        $second = ReportRevision::where('report_id', $report->id)->where('revision_no', 2)->firstOrFail();
        $this->assertSame(ReportStatus::Validating, $report->refresh()->status);

        $again = SanitizationMap::where('revision_id', $second->id)->pluck('token', 'value_hash')->all();
        $shared = array_intersect_key($again, $tokens);
        $this->assertNotEmpty($shared);
        $expected = array_intersect_key($tokens, $shared);
        ksort($expected);
        ksort($shared);
        $this->assertSame($expected, $shared);
    }

    public function test_incomplete_sanitization_fails_with_err12(): void
    {
        $report = $this->makeReport($this->owner, ReportStatus::Validating);
        $mock = Mockery::mock(SanitizationService::class);
        $mock->shouldReceive('run')->once()->andThrow(new SanitizationFailed('Sisa data sensitif terdeteksi setelah sensor teks.'));
        $this->app->instance(SanitizationService::class, $mock);

        ValidateReportJob::dispatchSync($report->current_revision_id);

        $report->refresh();
        $this->assertSame(ReportStatus::Failed, $report->status);
        $this->assertSame('ERR-12', $report->currentRevision->failure_code);
        $this->assertSame('Pemrosesan dihentikan demi keamanan data.', $report->currentRevision->failure_message);
        $this->assertDatabaseHas('audit_logs', ['action' => 'sanitization.failed', 'report_id' => $report->id]);
        $this->actingAs($this->owner)->get("/reports/{$report->id}")->assertSee('Pemrosesan dihentikan demi keamanan data.');
    }

    public function test_unexpected_error_during_sanitization_is_treated_as_incomplete(): void
    {
        $report = $this->makeReport($this->owner, ReportStatus::Validating);
        $finding = Finding::create(['revision_id' => $report->current_revision_id, 'ordinal' => 1, 'ref' => 'f1', 'title' => 'Uji', 'template_match' => true]);
        FindingImage::create(['revision_id' => $report->current_revision_id, 'finding_id' => $finding->id, 'image_ref' => 'img1',
            'storage_key' => 'images/hilang.png', 'mime' => 'image/png', 'ocr_text' => 'Host: a.dummy.test', 'ocr_confidence' => 90,
            'ocr_words' => [['t' => 'Host:', 'x' => 1, 'y' => 1, 'w' => 5, 'h' => 5, 'c' => 90]]]);

        ValidateReportJob::dispatchSync($report->current_revision_id);

        $this->assertSame(ReportStatus::Failed, $report->refresh()->status);
        $this->assertSame('ERR-12', $report->currentRevision->failure_code);
        $this->assertSame(0, SanitizationMap::count());
    }

    public function test_unverifiable_images_are_excluded_and_flagged(): void
    {
        $report = $this->makeReport($this->owner, ReportStatus::Validating);
        $rev = $report->current_revision_id;
        $finding = Finding::create(['revision_id' => $rev, 'ordinal' => 1, 'ref' => 'f1', 'title' => 'Uji', 'template_match' => true,
            'evidence_text' => 'Lihat gambar. Server 10.1.2.3']);
        Storage::disk('local')->put('images/x/a.emf', 'EMF');
        $make = fn (array $attrs) => FindingImage::create($attrs + ['revision_id' => $rev, 'finding_id' => $finding->id, 'storage_key' => 'images/x/a.emf']);
        $make(['image_ref' => 'img1', 'mime' => 'image/x-emf']);
        $make(['image_ref' => 'img2', 'mime' => 'image/png', 'ocr_text' => null]);
        $make(['image_ref' => 'img3', 'mime' => 'image/png', 'ocr_text' => 'samar', 'ocr_confidence' => 20,
            'ocr_words' => [['t' => 'samar', 'x' => 1, 'y' => 1, 'w' => 5, 'h' => 5, 'c' => 20]]]);

        ValidateReportJob::dispatchSync($rev);
        $this->assertSame(ReportStatus::Validating, $report->refresh()->status);
        $images = FindingImage::where('revision_id', $rev)->orderBy('image_ref')->get();
        $this->assertSame(['skipped', 'skipped', 'skipped'], $images->pluck('sensor_status')->all());
        $this->assertSame(['format gambar tidak didukung', 'teks OCR tidak terbaca', 'keyakinan OCR rendah'], $images->pluck('sensor_note')->all());
        $this->assertNull($images->first()->sanitized_storage_key);

        $result = app(SanitizationService::class)->run(ReportRevision::find($rev));
        $data = $result['findings'][$finding->id];
        $this->assertSame([], $data['images']);
        $this->assertSame(3, $data['images_unverified']);
        $this->assertSame('Lihat gambar. Server [[IP_01]]', $data['evidence_text']);

        $this->actingAs($this->owner)->get("/reports/{$report->id}/revisions/{$rev}")
            ->assertSee('Tidak dapat diperiksa, tidak dikirim ke AI')->assertSee('Finding terkait perlu review manusia.');
    }

    public function test_sanitized_variant_is_served_only_to_authorized_users(): void
    {
        $report = $this->uploadDummy();
        $image = FindingImage::where('revision_id', $report->current_revision_id)->firstOrFail();
        $url = "/revisions/{$image->revision_id}/images/{$image->id}/sanitized";

        $this->actingAs($this->owner)->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->actingAs(User::factory()->pentester()->create())->get($url)->assertNotFound();
        $this->actingAs($this->owner)->get("/reports/{$report->id}/revisions/{$image->revision_id}")
            ->assertSee('lihat versi sensor')->assertSee('tidak menjamin seluruh data sensitif tertutup');
    }
}
