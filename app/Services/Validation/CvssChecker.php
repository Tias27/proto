<?php

namespace App\Services\Validation;

/**
 * PRD 12.4 (AIV-06 s.d. AIV-08), FR-VAL-04: pemeriksaan CVSS dan severity oleh kode, bukan AI.
 * Skor laporan tidak pernah diubah; hasil hitung ulang hanya ditampilkan berdampingan (BR-06).
 * Finding tanpa vector: pemeriksaan vector dilewati, hanya kecocokan skor dengan severity (keputusan pengguna).
 */
class CvssChecker
{
    /** @param array{cvss_score?: ?string, cvss_vector?: ?string, severity?: ?string, cvss_score_raw?: ?string} $finding */
    public function check(array $finding): CheckResult
    {
        $raw = trim((string) ($finding['cvss_score_raw'] ?? ''));
        $scoreText = trim((string) ($finding['cvss_score'] ?? ''));
        $vectorText = trim((string) ($finding['cvss_vector'] ?? ''));
        $severityText = trim((string) ($finding['severity'] ?? ''));
        $signals = [];
        $notes = [];
        $details = ['reported_score' => null, 'reported_severity' => $severityText ?: null, 'vector' => $vectorText ?: null];

        $score = self::score($scoreText);
        if ($score === null) {
            // Field CVSS kosong ditangani pemeriksaan field wajib; di sini hanya skor yang ada tetapi tidak terbaca.
            if ($raw !== '' || $scoreText !== '') {
                $signals[] = 'CVSS_SCORE_UNREADABLE';
                $notes[] = 'Skor CVSS tidak dapat dibaca sebagai angka 0.0 sampai 10.0.';
            }

            return $this->result($signals, $notes, $details + ['vector_checked' => false]);
        }
        $details['reported_score'] = $score;

        // AIV-06 dan AIV-07: vector.
        if ($vectorText === '') {
            $details['vector_checked'] = false;
            $notes[] = 'Vector CVSS tidak dicantumkan; pemeriksaan vector dilewati.';
        } else {
            [$vector, $error] = CvssVector::parse($vectorText);
            $details['vector_checked'] = true;
            if (! $vector) {
                $signals[] = 'CVSS_VECTOR_INVALID';
                $notes[] = "Vector CVSS tidak dapat di-parse: {$error}";
                $details['vector_error'] = $error;
            } else {
                $computed = $vector->baseScore();
                $details += ['version' => $vector->version, 'metrics' => $vector->metrics, 'computed_score' => $computed];
                if ($computed === null) {
                    $signals[] = 'CVSS_VECTOR_INVALID';
                    $notes[] = 'Skor tidak dapat dihitung dari vector.';
                } else {
                    $diff = round(abs($computed - $score), 1);
                    $details['score_diff'] = $diff;
                    if ($diff >= (float) config('validation.cvss_major_diff')) {
                        $signals[] = 'CVSS_SCORE_MISMATCH_MAJOR';
                        $notes[] = "Skor laporan {$score} berbeda {$diff} dari hasil hitung ulang vector ({$computed}).";
                    } elseif ($diff > 0) {
                        $signals[] = 'CVSS_SCORE_MISMATCH_MINOR';
                        $notes[] = "Skor laporan {$score} sedikit berbeda dari hasil hitung ulang vector ({$computed}).";
                    }
                }
                $written = self::writtenVersion($raw);
                if ($written !== null && $written !== $vector->version && ! ($written === '3' && str_starts_with($vector->version, '3'))) {
                    $signals[] = 'CVSS_VERSION_INCONSISTENT';
                    $notes[] = "Teks menyebut CVSS {$written}, tetapi vector memakai CVSS {$vector->version}.";
                    $details['written_version'] = $written;
                }
            }
        }

        // AIV-08: severity sesuai band skor yang tercantum.
        $band = self::band($score);
        $details['band_severity'] = $band;
        if ($severityText === '') {
            $notes[] = 'Severity tidak dicantumkan; kecocokan band tidak diperiksa.';
        } else {
            $severity = self::normalizeSeverity($severityText);
            $details['normalized_severity'] = $severity;
            if ($severity === null) {
                $signals[] = 'SEVERITY_UNRECOGNIZED';
                $notes[] = "Severity \"{$severityText}\" tidak dikenali (gunakan None, Low, Medium, High, atau Critical).";
            } elseif ($band !== null && $severity !== $band) {
                $signals[] = 'SEVERITY_BAND_MISMATCH';
                $notes[] = "Severity {$severityText} tidak sesuai band skor {$score} ({$band}).";
            }
        }

        return $this->result($signals, $notes, $details);
    }

    public static function score(string $text): ?float
    {
        if (! preg_match('~^\d{1,2}(?:[.,]\d)?$~', $text)) {
            return null;
        }
        $value = (float) str_replace(',', '.', $text);

        return $value >= 0 && $value <= 10 ? $value : null;
    }

    public static function band(float $score): ?string
    {
        foreach ((array) config('validation.severity_bands') as $b) {
            if ($score >= $b['min'] && $score <= $b['max']) {
                return $b['severity'];
            }
        }

        return null;
    }

    public static function normalizeSeverity(string $text): ?string
    {
        return config('validation.severity_aliases')[mb_strtolower(trim($text))] ?? null;
    }

    /** Versi CVSS yang disebut dalam teks laporan (mis. "CVSS v3.1", "CVSS 4.0"), selain prefix vector. */
    private static function writtenVersion(string $raw): ?string
    {
        $text = preg_replace('~CVSS:\d\.\d/\S*~', '', $raw) ?? $raw;
        if (preg_match('~CVSS\s*v?\s*(\d(?:\.\d)?)~i', $text, $m)) {
            return $m[1];
        }

        return null;
    }

    /** @param list<string> $signals @param list<string> $notes */
    private function result(array $signals, array $notes, array $details): CheckResult
    {
        $status = match (true) {
            $signals !== [] => 'tidak_sesuai',
            $details['reported_score'] === null => 'tidak_dapat_ditentukan',
            default => 'sesuai',
        };
        $reason = $notes ? implode(' ', $notes) : 'Skor, vector, dan severity konsisten.';
        if ($status === 'sesuai' && $notes) {
            $reason = 'Skor dan severity konsisten. '.implode(' ', $notes);
        }

        return new CheckResult('cvss_deterministic', 'deterministic', $status, $reason, array_values(array_unique($signals)), details: $details);
    }
}
