<?php

namespace App\Services\Validation;

/**
 * FR-VAL-03, AC-10, PRD 12.3: keberadaan bukti diperiksa oleh kode (menang atas AI, FR-VAL-04).
 * - Tidak ada gambar dan tidak ada teks bukti: EV-MISSING.
 * - Tidak ada gambar, tetapi teks merujuk bukti visual ("lihat screenshot", "lampiran"): EV-MISSING.
 * Selain itu kesesuaian bukti dinilai AI; hasilnya null.
 * Finding dari halaman hasil scan (DOC-05): screenshot menyatu dengan gambar halaman dan isinya sudah menjadi teks OCR,
 * sehingga rujukan "Gambar n" tidak berarti bukti hilang. Penilaiannya diserahkan ke AI dengan penanda review.
 */
class EvidencePresenceChecker
{
    public function check(?string $evidenceText, int $imageCount, bool $fromScan = false): ?CheckResult
    {
        if ($imageCount > 0) {
            return null;
        }
        $text = trim((string) $evidenceText);
        if ($text === '') {
            return new CheckResult('evidence', 'deterministic', 'EV-MISSING', 'Finding tidak memuat bukti: tidak ada gambar dan tidak ada teks bukti.', ['EV_MISSING']);
        }
        if (! $fromScan && preg_match((string) config('validation.visual_evidence_pattern'), $text, $m)) {
            return new CheckResult('evidence', 'deterministic', 'EV-MISSING',
                "Teks bukti merujuk bukti visual (\"{$m[0]}\"), tetapi tidak ada gambar yang terlampir pada finding ini.",
                ['EV_MISSING'], quotes: [mb_substr($text, 0, 200)]);
        }

        return null;
    }
}
