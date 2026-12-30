<?php

namespace Tests\Feature;

use App\Enums\FindingClass;
use App\Enums\ReportStatus;
use App\Models\Finding;
use App\Models\FindingClassification;
use App\Models\Report;
use App\Models\ReportRevision;
use App\Models\User;
use App\Models\ValidationRun;
use App\Services\Reports\RevisionComparison;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsReports;
use Tests\TestCase;

/** FR-REV-02, DESIGN 19.13: perbandingan antar revisi. */
class RevisionCompareTest extends TestCase
{
    use BuildsReports, RefreshDatabase;

    private User $owner;

    private Report $report;

    private ReportRevision $first;

    private ReportRevision $second;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->owner = User::factory()->pentester()->create();
        $this->report = $this->makeReport($this->owner, ReportStatus::Approved, ['status_source' => 'ai']);
        $this->first = $this->report->currentRevision;
        $this->findings($this->first, [
            ['SQL Injection pada Parameter id', 'Parameter id dapat disisipi query SQL.', 'High', '7.5', FindingClass::Major],
            ['XSS', 'Input komentar tidak disaring.', 'Medium', '6.1', FindingClass::Minor],
            ['Header keamanan tidak lengkap', 'Header X-Frame-Options tidak dikirim.', 'Low', '3.1', FindingClass::Pass],
            ['Direktori terbuka', 'Listing direktori aktif di /backup.', 'Medium', '5.3', FindingClass::Minor],
        ]);
        $this->second = $this->addRevision($this->report, $this->owner);
        $this->findings($this->second, [
            // judul sama, deskripsi dan CVSS berubah, hasil membaik
            ['SQL Injection pada Parameter id', 'Parameter id pada endpoint /item dapat disisipi query SQL.', 'Critical', '9.8', FindingClass::Pass],
            // judul diganti di posisi yang sama -> tetap "diubah"
            ['Reflected Cross-Site Scripting pada Komentar', 'Input komentar tidak disaring.', 'Medium', '6.1', FindingClass::Pass],
            ['Header keamanan tidak lengkap', 'Header X-Frame-Options tidak dikirim.', 'Low', '3.1', FindingClass::Pass],
            // "Direktori terbuka" dihapus, finding baru ditambahkan
            ['Kata sandi lemah', 'Akun admin memakai kata sandi bawaan.', 'High', '8.1', FindingClass::Minor],
        ], ordinalShift: ['Kata sandi lemah' => 5]);
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string, 3: string, 4: FindingClass}>  $rows
     * @param  array<string, int>  $ordinalShift
     */
    private function findings(ReportRevision $revision, array $rows, array $ordinalShift = []): void
    {
        $run = ValidationRun::create(['revision_id' => $revision->id, 'model' => 'fake', 'prompt_version' => 'v1', 'kb_version_set' => [],
            'rule_version' => 1, 'rules_snapshot' => [], 'retrieval_mode' => 'fulltext', 'status' => 'completed', 'started_at' => now(), 'finished_at' => now()]);
        foreach ($rows as $i => [$title, $description, $severity, $cvss, $class]) {
            $ordinal = $ordinalShift[$title] ?? $i + 1;
            $finding = Finding::create(['revision_id' => $revision->id, 'ordinal' => $ordinal, 'ref' => 'f'.$ordinal, 'template_match' => true,
                'title' => $title, 'description' => $description, 'severity' => $severity, 'cvss_score_raw' => $cvss, 'cvss_score' => (float) $cvss]);
            FindingClassification::create(['run_id' => $run->id, 'finding_id' => $finding->id, 'class' => $class, 'rule_codes' => []]);
        }
    }

    public function test_findings_are_matched_and_changes_listed_per_field(): void
    {
        $result = app(RevisionComparison::class)->compare($this->first, $this->second);

        $this->assertSame(['changed' => 2, 'added' => 1, 'removed' => 1, 'same' => 1, 'improved' => 2], $result['counts']);
        $byTitle = collect($result['items'])->keyBy(fn ($i) => ($i['after'] ?? $i['before'])->title);

        $sqli = $byTitle['SQL Injection pada Parameter id'];
        $this->assertSame(['description', 'severity', 'cvss', 'class'], array_keys($sqli['fields']));
        $this->assertSame([[FindingClass::Major, FindingClass::Pass], 'better'], [[$sqli['classBefore'], $sqli['classAfter']], $sqli['trend']]);
        $this->assertSame([['same', 'Parameter id'], ['add', 'pada endpoint /item'], ['same', 'dapat disisipi query SQL.']], $sqli['fields']['description']['diff']);

        $xss = $byTitle['Reflected Cross-Site Scripting pada Komentar'];
        $this->assertSame('changed', $xss['state'], 'judul diganti di posisi yang sama tetap dianggap finding yang sama');
        $this->assertSame('XSS', $xss['before']->title);

        $this->assertSame('removed', $byTitle['Direktori terbuka']['state']);
        $this->assertSame('added', $byTitle['Kata sandi lemah']['state']);
        $this->assertSame('same', $byTitle['Header keamanan tidak lengkap']['state']);
    }

    public function test_word_diff_marks_only_changed_words(): void
    {
        $this->assertSame(
            [['same', 'Gunakan'], ['del', 'escaping'], ['add', 'prepared statement'], ['same', 'pada query.']],
            RevisionComparison::wordDiff('Gunakan escaping pada query.', "Gunakan  prepared\nstatement pada query."),
        );
        $this->assertSame([['same', 'Teks sama.']], RevisionComparison::wordDiff('Teks sama.', 'Teks  sama.'));
    }

    public function test_owner_sees_comparison_page_with_default_previous_revision(): void
    {
        $this->actingAs($this->owner)->get(route('reports.compare', $this->report))
            ->assertOk()
            ->assertSee('Perbandingan revisi')
            ->assertSee('2 finding hasilnya membaik')
            ->assertSee('<ins', false)
            ->assertSee('pada endpoint /item')
            ->assertSee('Finding ini tidak ada lagi di revisi 2.')
            ->assertSee('1 finding tidak berubah');

        $this->actingAs($this->owner)->get(route('reports.show', $this->report))->assertSee('Bandingkan revisi');
        $this->actingAs($this->owner)->get(route('reports.revisions.show', [$this->report, $this->second]))
            ->assertSee(route('reports.compare', [$this->report, 'from' => $this->first->id, 'to' => $this->second->id]));
    }

    public function test_single_revision_shows_not_available_message(): void
    {
        $single = $this->makeReport($this->owner, ReportStatus::Returned, ['status_source' => 'ai']);

        $this->actingAs($this->owner)->get(route('reports.compare', $single))
            ->assertOk()->assertSee('Perbandingan belum tersedia');
    }

    public function test_same_revision_twice_asks_for_two_different_revisions(): void
    {
        $this->actingAs($this->owner)->get(route('reports.compare', [$this->report, 'from' => $this->second->id, 'to' => $this->second->id]))
            ->assertOk()->assertSee('Pilih dua revisi yang berbeda.');
    }

    public function test_other_users_and_foreign_revisions_get_404(): void
    {
        $other = User::factory()->pentester()->create();
        $this->actingAs($other)->get(route('reports.compare', $this->report))->assertNotFound();

        // Revisi milik laporan lain tidak dapat dipakai, walau pemiliknya sama (SEC-13).
        $foreign = $this->makeReport($this->owner, ReportStatus::Returned);
        $this->actingAs($this->owner)->get(route('reports.compare', [$this->report, 'from' => $foreign->current_revision_id]))->assertNotFound();
        $this->actingAs($this->owner)->get(route('reports.compare', [$this->report, 'to' => 'abc']))->assertSessionHasErrors('to');
    }

    public function test_admin_can_open_comparison(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get(route('reports.compare', $this->report))->assertOk();
    }
}
