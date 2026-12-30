<?php

namespace App\Services\System;

use App\Models\KbDocument;
use App\Models\ValidationRule;
use App\Services\Documents\ToolChecker;
use App\Services\Retention\RetentionPurger;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * PRD 21.3: syarat sebelum laporan asli perusahaan boleh diproses. Hanya informasi untuk Admin; tidak memblokir proses.
 * Setiap syarat bernilai ok, fail, atau manual (tidak dapat diperiksa otomatis).
 */
class ProductionGate
{
    /** Tabel append-only (DESIGN 9, SEC-12). */
    private const APPEND_ONLY = ['audit_logs', 'review_actions', 'review_overrides', 'review_notes'];

    public function __construct(private readonly ToolChecker $tools, private readonly RetentionPurger $retention) {}

    /** @return list<array{label: string, status: string, detail: string}> */
    public function checks(): array
    {
        return [$this->transport(), $this->sanitization(), $this->retentionSet(), $this->auditGrants(), $this->standards()];
    }

    public function ready(): bool
    {
        return collect($this->checks())->every(fn ($c) => $c['status'] === 'ok');
    }

    private function transport(): array
    {
        $urls = array_filter(['chat' => config('ai.base_url'), 'embedding' => config('ai.embedding_base_url')]);
        $http = array_keys(array_filter($urls, fn ($u) => ! str_starts_with(strtolower((string) $u), 'https://')));

        return ['label' => 'Endpoint AI memakai HTTPS atau berada dalam VPN yang disetujui (Q-05)',
            'status' => $urls && ! $http ? 'ok' : 'fail',
            'detail' => match (true) {
                ! $urls => 'Endpoint AI belum diatur.',
                (bool) $http => 'Endpoint '.implode(' dan ', $http).' tidak memakai HTTPS. Syarat hanya terpenuhi bila endpoint berada dalam VPN yang disetujui, dan itu tidak dapat diperiksa otomatis.',
                default => 'Semua endpoint AI memakai HTTPS.',
            }];
    }

    private function sanitization(): array
    {
        $ocr = $this->tools->available('tesseract');

        return ['label' => 'Sensor teks dan sensor gambar aktif (FR-SAN-01, FR-SAN-02)',
            'status' => $ocr ? 'ok' : 'fail',
            'detail' => 'Sensor teks selalu aktif. Sensor gambar memakai Tesseract: '.($ocr ? 'tersedia' : 'tidak tersedia').'. Uji otomatisnya ada di test suite (SanitizationTest).'];
    }

    private function retentionSet(): array
    {
        $days = $this->retention->durations();
        $missing = array_keys(array_filter(['file laporan' => $days['report_files_days'], 'gambar' => $days['extracted_images_days']], fn ($d) => ! $d));

        return ['label' => 'Masa simpan data ditetapkan (T-05)',
            'status' => $missing ? 'fail' : 'ok',
            'detail' => $missing ? 'Masa simpan '.implode(' dan ', $missing).' belum ditetapkan.' : 'Masa simpan file laporan dan gambar sudah ditetapkan. Penanganan hasil validasi masih TBD.'];
    }

    private function auditGrants(): array
    {
        $label = 'Akun database aplikasi tidak dapat mengubah atau menghapus log (SEC-12)';
        if (DB::getDriverName() !== 'mysql' && DB::getDriverName() !== 'mariadb') {
            return ['label' => $label, 'status' => 'manual', 'detail' => 'Hanya dapat diperiksa otomatis di MySQL.'];
        }
        try {
            $grants = array_map(fn ($row) => (string) array_values((array) $row)[0], DB::select('SHOW GRANTS'));
        } catch (Throwable) {
            return ['label' => $label, 'status' => 'manual', 'detail' => 'Hak akses tidak dapat dibaca. Periksa manual.'];
        }

        $violations = self::grantViolations($grants, DB::getDatabaseName());

        return ['label' => $label,
            'status' => $violations ? 'fail' : 'ok',
            'detail' => $violations
                ? 'Akun database saat ini masih punya hak UPDATE atau DELETE pada '.implode(', ', $violations).'.'
                : 'Akun database saat ini tidak punya hak UPDATE atau DELETE pada tabel log.'];
    }

    /**
     * Cakupan grant yang memberi hak UPDATE atau DELETE pada tabel append-only: seluruh server, seluruh database
     * aplikasi, atau tabelnya langsung. Hak di tingkat database tidak dapat dicabut per tabel di MySQL.
     *
     * @param  list<string>  $grants  baris hasil SHOW GRANTS
     * @return list<string>
     */
    public static function grantViolations(array $grants, string $database): array
    {
        $scopes = ['*.*', "`{$database}`.*"];
        foreach (self::APPEND_ONLY as $table) {
            $scopes[] = "`{$database}`.`{$table}`";
        }
        $violations = [];
        foreach ($grants as $grant) {
            if (! preg_match('/^GRANT (.+?) ON (\S+) TO /i', $grant, $m)) {
                continue;
            }
            $privs = array_map('trim', explode(',', strtoupper($m[1])));
            if (in_array($m[2], $scopes, true) && array_intersect($privs, ['ALL', 'ALL PRIVILEGES', 'UPDATE', 'DELETE'])) {
                $violations[] = $m[2];
            }
        }

        return array_values(array_unique($violations));
    }

    private function standards(): array
    {
        $proposals = ValidationRule::current()->where('is_proposal', true)->count();
        $dummyKb = KbDocument::where('is_active', true)->where('is_dummy', true)->count();
        $activeKb = KbDocument::where('is_active', true)->count();
        $problems = array_filter([
            $proposals ? "{$proposals} aturan masih berstatus usulan" : null,
            $dummyKb ? "{$dummyKb} dokumen knowledge base aktif masih dummy" : null,
            $activeKb === 0 ? 'belum ada dokumen knowledge base aktif' : null,
        ]);

        return ['label' => 'Standar perusahaan dan aturan klasifikasi sudah dikonfirmasi (T-01, T-02)',
            'status' => $problems ? 'fail' : 'ok',
            'detail' => $problems ? ucfirst(implode('; ', $problems)).'.' : 'Semua aturan dan dokumen knowledge base aktif bukan usulan atau dummy.'];
    }
}
