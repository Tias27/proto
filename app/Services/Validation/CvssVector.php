<?php

namespace App\Services\Validation;

use Rootshell\Cvss\Cvss;
use Throwable;

/**
 * AIV-06: parse vector CVSS secara ketat (prefix, metrik base lengkap, nilai sah, tanpa duplikat atau metrik asing).
 * AIV-07: skor base dihitung ulang dengan rootshell/cvss-calculator dari vector yang sudah dinormalkan urutannya.
 * Library tidak dipakai untuk validasi karena pola regex-nya tidak dikunci di akhir string.
 */
final class CvssVector
{
    private const V3_BASE = ['AV' => 'NALP', 'AC' => 'LH', 'PR' => 'NLH', 'UI' => 'NR', 'S' => 'UC', 'C' => 'NLH', 'I' => 'NLH', 'A' => 'NLH'];

    private const V3_OPTIONAL = [
        'E' => 'XUPFH', 'RL' => 'XOTWU', 'RC' => 'XURC', 'CR' => 'XLMH', 'IR' => 'XLMH', 'AR' => 'XLMH',
        'MAV' => 'XNALP', 'MAC' => 'XLH', 'MPR' => 'XNLH', 'MUI' => 'XNR', 'MS' => 'XUC', 'MC' => 'XNLH', 'MI' => 'XNLH', 'MA' => 'XNLH',
    ];

    private const V4_BASE = ['AV' => 'NALP', 'AC' => 'LH', 'AT' => 'NP', 'PR' => 'NLH', 'UI' => 'NPA',
        'VC' => 'HLN', 'VI' => 'HLN', 'VA' => 'HLN', 'SC' => 'HLN', 'SI' => 'HLN', 'SA' => 'HLN'];

    private const V4_OPTIONAL = [
        'E' => 'XAPU', 'CR' => 'XHML', 'IR' => 'XHML', 'AR' => 'XHML', 'MAV' => 'XNALP', 'MAC' => 'XLH', 'MAT' => 'XNP',
        'MPR' => 'XNLH', 'MUI' => 'XNPA', 'MVC' => 'XHLN', 'MVI' => 'XHLN', 'MVA' => 'XHLN', 'MSC' => 'XHLN', 'MSI' => 'XSHLN',
        'MSA' => 'XSHLN', 'S' => 'XNP', 'AU' => 'XNY', 'R' => 'XAUI', 'V' => 'XDC', 'RE' => 'XLMH',
    ];

    /** Nilai U (Provider Urgency) CVSS 4.0 berupa kata. */
    private const V4_URGENCY = ['X', 'Clear', 'Green', 'Amber', 'Red'];

    /** @param array<string, string> $metrics */
    private function __construct(public readonly string $version, public readonly array $metrics) {}

    /**
     * @return array{0: ?self, 1: ?string} [vector, alasan bila tidak valid]
     */
    public static function parse(string $vector): array
    {
        $vector = trim($vector);
        if (! preg_match('~^CVSS:(3\.0|3\.1|4\.0)/(.+)$~', $vector, $m)) {
            return [null, 'Prefix vector harus CVSS:3.1/, CVSS:3.0/, atau CVSS:4.0/.'];
        }
        [$base, $optional] = $m[1] === '4.0' ? [self::V4_BASE, self::V4_OPTIONAL] : [self::V3_BASE, self::V3_OPTIONAL];
        $metrics = [];
        foreach (explode('/', $m[2]) as $part) {
            if (! preg_match('~^([A-Z]{1,3}):([A-Za-z]+)$~', $part, $p)) {
                return [null, "Bagian \"{$part}\" bukan metrik yang valid."];
            }
            [, $key, $value] = $p;
            if (isset($metrics[$key])) {
                return [null, "Metrik {$key} muncul lebih dari sekali."];
            }
            $allowed = $base[$key] ?? $optional[$key] ?? null;
            $valid = $m[1] === '4.0' && $key === 'U'
                ? in_array($value, self::V4_URGENCY, true)
                : $allowed !== null && strlen($value) === 1 && str_contains($allowed, $value);
            if (! $valid) {
                return [null, $allowed === null && ! ($m[1] === '4.0' && $key === 'U')
                    ? "Metrik {$key} tidak dikenal pada CVSS {$m[1]}."
                    : "Nilai {$key}:{$value} tidak valid."];
            }
            $metrics[$key] = $value;
        }
        $missing = array_diff(array_keys($base), array_keys($metrics));
        if ($missing) {
            return [null, 'Metrik base tidak lengkap: '.implode(', ', $missing).'.'];
        }

        return [new self($m[1], $metrics), null];
    }

    /** Vector dengan urutan metrik baku (base lalu opsional), untuk kalkulator. */
    public function canonical(): string
    {
        [$base, $optional] = $this->version === '4.0' ? [self::V4_BASE, self::V4_OPTIONAL + ['U' => '']] : [self::V3_BASE, self::V3_OPTIONAL];
        $parts = [];
        foreach (array_keys($base + $optional) as $key) {
            if (isset($this->metrics[$key])) {
                $parts[] = "{$key}:{$this->metrics[$key]}";
            }
        }

        return "CVSS:{$this->version}/".implode('/', $parts);
    }

    /** Skor base hasil hitung ulang (CVSS 4.0: skor CVSS-B/BT/BE/BTE sesuai metrik yang ada). */
    public function baseScore(): ?float
    {
        try {
            return round(Cvss::generateScores($this->canonical())->baseScore, 1);
        } catch (Throwable) {
            return null;
        }
    }
}
