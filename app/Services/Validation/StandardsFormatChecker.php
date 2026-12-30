<?php

namespace App\Services\Validation;

/**
 * Pemeriksaan format bagian Standar oleh kode (format dummy pengguna: hanya OWASP dan CWE; KB dummy meminta
 * minimal satu kategori OWASP lengkap dengan kode dan tahun serta satu ID CWE). Relevansi isi standar dinilai AI (AIV-04).
 * Field kosong ditangani pemeriksaan field wajib.
 */
class StandardsFormatChecker
{
    public function check(?string $standards): CheckResult
    {
        $text = trim((string) $standards);
        if ($text === '') {
            return new CheckResult('standards_format', 'deterministic', 'tidak_dapat_ditentukan', 'Bagian Standar kosong.');
        }
        $p = (array) config('validation.standards');
        $signals = [];
        $notes = [];
        $owasp = (bool) preg_match($p['owasp_valid'], $text);
        $cwe = (bool) preg_match($p['cwe_valid'], $text);
        preg_match_all($p['cwe_valid'], $text, $cweIds);

        if (! $owasp) {
            if (preg_match($p['owasp_mention'], $text)) {
                $signals[] = 'STANDARD_FORMAT_INVALID';
                $notes[] = 'OWASP disebut tanpa kode kategori dan tahun yang lengkap (contoh: A03:2021).';
            }
            $signals[] = 'OWASP_MISSING';
            $notes[] = 'Tidak ada kategori OWASP yang valid.';
        }
        if (! $cwe) {
            if (preg_match($p['cwe_mention'], $text)) {
                $signals[] = 'STANDARD_FORMAT_INVALID';
                $notes[] = 'CWE disebut tanpa format CWE-nomor (contoh: CWE-89).';
            }
            $signals[] = 'CWE_MISSING';
            $notes[] = 'Tidak ada ID CWE yang valid.';
        }

        return new CheckResult('standards_format', 'deterministic', $signals ? 'tidak_sesuai' : 'sesuai',
            $signals ? implode(' ', $notes) : 'Standar memuat kategori OWASP dan ID CWE dengan format yang benar.',
            array_values(array_unique($signals)), details: ['owasp_valid' => $owasp, 'cwe_ids' => array_values(array_unique($cweIds[0]))]);
    }
}
