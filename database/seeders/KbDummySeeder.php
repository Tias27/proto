<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\KbDocument;
use App\Models\User;
use App\Services\Kb\KbService;
use Illuminate\Database\Seeder;

/**
 * Knowledge base DUMMY untuk pengujian (bukan standar perusahaan, T-01).
 * Isinya hanya format finding contoh dari pengguna dan daftar publik (skala CVSS v3.1, OWASP Top 10 2021, ID CWE).
 * Diproses lewat jalur unggah dan ingest yang sama dengan unggahan Admin. Dokumen yang sudah ada dilewati.
 */
class KbDummySeeder extends Seeder
{
    public const DOCUMENTS = [
        '01-struktur-finding.txt' => ['Struktur Finding (DUMMY)', 'template'],
        '02-penilaian-cvss.txt' => ['Penilaian Severity dan CVSS (DUMMY)', 'severity_cvss'],
        '03-standar-owasp-cwe.txt' => ['Standar dan Referensi: OWASP dan CWE (DUMMY)', 'references'],
        '04-bukti-temuan.txt' => ['Bukti Temuan dan Screenshot (DUMMY)', 'evidence'],
        '05-penamaan-finding.txt' => ['Penamaan Finding (DUMMY)', 'naming'],
        '06-deskripsi-finding.txt' => ['Deskripsi dan Rekomendasi Finding (DUMMY)', 'description'],
    ];

    public function run(KbService $kb): void
    {
        $admin = User::where('role', Role::Admin)->orderBy('id')->first();
        if (! $admin) {
            $this->command?->warn('Tidak ada akun Admin; KB dummy dilewati.');

            return;
        }

        foreach (self::DOCUMENTS as $file => [$title, $category]) {
            if (KbDocument::where('title', $title)->exists()) {
                continue;
            }
            $path = __DIR__.'/kb-dummy/'.$file;
            $info = $kb->inspect($path, $file);
            $kb->createDocument($admin, [
                'title' => $title, 'category' => $category, 'effective_date' => '2026-01-01', 'is_dummy' => true,
            ], $path, $file, $info);
        }
    }
}
