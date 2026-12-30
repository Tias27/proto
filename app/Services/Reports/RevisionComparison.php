<?php

namespace App\Services\Reports;

use App\Enums\FindingClass;
use App\Models\Finding;
use App\Models\FindingClassification;
use App\Models\ReportRevision;

/**
 * FR-REV-02, DESIGN 19.13: perbandingan finding antara dua revisi.
 *
 * Pencocokan finding: judul yang sama (tanpa beda huruf besar dan spasi) lebih dulu, lalu sisa finding dicocokkan
 * berdasarkan urutan di laporan, sehingga finding yang judulnya diganti tetap terbaca sebagai "diubah". Sisanya
 * ditandai ditambah atau dihapus. Klasifikasi diambil dari run validasi terakhir yang selesai di setiap revisi.
 */
class RevisionComparison
{
    /** Field yang dibandingkan (FR-REV-02): judul, deskripsi, severity, CVSS, klasifikasi. */
    public const FIELDS = ['title' => 'Judul', 'description' => 'Deskripsi', 'severity' => 'Severity', 'cvss' => 'CVSS', 'class' => 'Hasil pemeriksaan'];

    /** Field teks yang perbedaannya ditandai per kata. */
    private const TEXT_FIELDS = ['title', 'description'];

    /** Batas kata di bagian yang berbeda; lebih dari ini perbedaan ditampilkan sebagai teks utuh sebelum dan sesudah. */
    private const DIFF_WORD_LIMIT = 400;

    private const COLUMNS = ['id', 'revision_id', 'ordinal', 'title', 'description', 'severity', 'cvss_score_raw', 'cvss_score', 'cvss_vector'];

    /**
     * @return array{items: list<array<string, mixed>>, counts: array<string, int>}
     */
    public function compare(ReportRevision $from, ReportRevision $to): array
    {
        [$before, $classBefore] = $this->load($from);
        [$after, $classAfter] = $this->load($to);

        $pairs = $this->match($before, $after);
        $items = [];
        foreach ($pairs as [$b, $a]) {
            $items[] = $this->item($b, $a, $b ? ($classBefore[$b->id] ?? null) : null, $a ? ($classAfter[$a->id] ?? null) : null);
        }
        // Urutan mengikuti revisi tujuan; finding yang dihapus disisipkan di posisi lamanya.
        usort($items, fn ($x, $y) => $x['sort'] <=> $y['sort']);

        $counts = array_fill_keys(['changed', 'added', 'removed', 'same', 'improved'], 0);
        foreach ($items as $item) {
            $counts[$item['state']]++;
            $counts['improved'] += $item['trend'] === 'better' ? 1 : 0;
        }

        return ['items' => $items, 'counts' => $counts];
    }

    /**
     * @return array{0: list<Finding>, 1: array<int, FindingClassification>}
     */
    private function load(ReportRevision $revision): array
    {
        $findings = $revision->findings()->orderBy('ordinal')->get(self::COLUMNS)->all();
        $run = $revision->latestCompletedRun()->first(['validation_runs.id']);
        $classes = $run
            ? FindingClassification::where('run_id', $run->id)->get(['finding_id', 'class', 'needs_human_review'])->keyBy('finding_id')->all()
            : [];

        return [$findings, $classes];
    }

    /**
     * @param  list<Finding>  $before
     * @param  list<Finding>  $after
     * @return list<array{0: ?Finding, 1: ?Finding}>
     */
    private function match(array $before, array $after): array
    {
        $pairs = [];
        $freeBefore = $before;
        $freeAfter = [];

        // 1. Judul yang sama.
        foreach ($after as $a) {
            $key = self::normalize($a->title);
            $hit = $key === '' ? null : array_key_first(array_filter($freeBefore, fn (Finding $b) => self::normalize($b->title) === $key));
            if ($hit === null) {
                $freeAfter[] = $a;

                continue;
            }
            $pairs[] = [$freeBefore[$hit], $a];
            unset($freeBefore[$hit]);
        }

        // 2. Urutan yang sama untuk finding yang judulnya berubah.
        $byOrdinal = [];
        foreach ($freeBefore as $i => $b) {
            $byOrdinal[$b->ordinal] = $i;
        }
        foreach ($freeAfter as $a) {
            $i = $byOrdinal[$a->ordinal] ?? null;
            if ($i !== null && isset($freeBefore[$i])) {
                $pairs[] = [$freeBefore[$i], $a];
                unset($freeBefore[$i]);
            } else {
                $pairs[] = [null, $a];
            }
        }

        // 3. Sisa revisi asal: dihapus.
        foreach ($freeBefore as $b) {
            $pairs[] = [$b, null];
        }

        return $pairs;
    }

    /** @return array<string, mixed> */
    private function item(?Finding $b, ?Finding $a, ?FindingClassification $cb, ?FindingClassification $ca): array
    {
        $fields = [];
        if ($b && $a) {
            foreach (array_keys(self::FIELDS) as $key) {
                $old = $this->value($key, $b, $cb);
                $new = $this->value($key, $a, $ca);
                if (self::normalizeSpace($old) === self::normalizeSpace($new)) {
                    continue;
                }
                $fields[$key] = [
                    'label' => self::FIELDS[$key], 'before' => $old, 'after' => $new,
                    'diff' => in_array($key, self::TEXT_FIELDS, true) ? self::wordDiff($old, $new) : null,
                ];
            }
        }

        return [
            'state' => match (true) {
                $b === null => 'added',
                $a === null => 'removed',
                $fields === [] => 'same',
                default => 'changed',
            },
            'before' => $b, 'after' => $a,
            'classBefore' => $cb?->class, 'classAfter' => $ca?->class,
            'trend' => self::trend($cb?->class, $ca?->class),
            'fields' => $fields,
            'sort' => $a ? $a->ordinal * 2 : $b->ordinal * 2 - 1,
        ];
    }

    private function value(string $key, Finding $f, ?FindingClassification $c): string
    {
        return match ($key) {
            'title' => (string) $f->title,
            'description' => (string) $f->description,
            'severity' => (string) $f->severity,
            'cvss' => trim(($f->cvss_score !== null ? (string) $f->cvss_score : (string) $f->cvss_score_raw).' '.(string) $f->cvss_vector),
            'class' => $c ? $c->class->value : '',
        };
    }

    /** better: klasifikasi membaik (mis. MAJOR menjadi PASS), worse: memburuk, null: sama atau belum ada hasil. */
    private static function trend(?FindingClass $before, ?FindingClass $after): ?string
    {
        if (! $before || ! $after || $before === $after) {
            return null;
        }
        $rank = [FindingClass::Major->value => 0, FindingClass::Minor->value => 1, FindingClass::Pass->value => 2];

        return $rank[$after->value] > $rank[$before->value] ? 'better' : 'worse';
    }

    private static function normalize(?string $title): string
    {
        return mb_strtolower(self::normalizeSpace((string) $title));
    }

    private static function normalizeSpace(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * Perbedaan per kata: daftar [jenis, teks] dengan jenis same, del, atau add.
     *
     * @return list<array{0: string, 1: string}>
     */
    public static function wordDiff(string $old, string $new): array
    {
        $a = preg_split('/\s+/u', self::normalizeSpace($old), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $b = preg_split('/\s+/u', self::normalizeSpace($new), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        // Awal dan akhir yang sama dilewati agar perhitungan hanya pada bagian yang berubah.
        $start = 0;
        while ($start < count($a) && $start < count($b) && $a[$start] === $b[$start]) {
            $start++;
        }
        $endA = count($a);
        $endB = count($b);
        while ($endA > $start && $endB > $start && $a[$endA - 1] === $b[$endB - 1]) {
            $endA--;
            $endB--;
        }
        $midA = array_slice($a, $start, $endA - $start);
        $midB = array_slice($b, $start, $endB - $start);

        $ops = [];
        if ($start > 0) {
            $ops[] = ['same', implode(' ', array_slice($a, 0, $start))];
        }
        if (count($midA) > self::DIFF_WORD_LIMIT || count($midB) > self::DIFF_WORD_LIMIT) {
            $ops[] = ['del', implode(' ', $midA)];
            $ops[] = ['add', implode(' ', $midB)];
        } else {
            array_push($ops, ...self::lcs($midA, $midB));
        }
        if ($endA < count($a)) {
            $ops[] = ['same', implode(' ', array_slice($a, $endA))];
        }

        // Gabungkan potongan berurutan yang jenisnya sama, buang yang kosong.
        $merged = [];
        foreach ($ops as [$type, $text]) {
            if ($text === '') {
                continue;
            }
            $last = array_key_last($merged);
            if ($last !== null && $merged[$last][0] === $type) {
                $merged[$last][1] .= ' '.$text;
            } else {
                $merged[] = [$type, $text];
            }
        }

        return $merged;
    }

    /**
     * @param  list<string>  $a
     * @param  list<string>  $b
     * @return list<array{0: string, 1: string}>
     */
    private static function lcs(array $a, array $b): array
    {
        $n = count($a);
        $m = count($b);
        $len = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $len[$i][$j] = $a[$i] === $b[$j] ? $len[$i + 1][$j + 1] + 1 : max($len[$i + 1][$j], $len[$i][$j + 1]);
            }
        }

        $ops = [];
        $i = $j = 0;
        while ($i < $n && $j < $m) {
            if ($a[$i] === $b[$j]) {
                $ops[] = ['same', $a[$i++]];
                $j++;
            } elseif ($len[$i + 1][$j] >= $len[$i][$j + 1]) {
                $ops[] = ['del', $a[$i++]];
            } else {
                $ops[] = ['add', $b[$j++]];
            }
        }
        while ($i < $n) {
            $ops[] = ['del', $a[$i++]];
        }
        while ($j < $m) {
            $ops[] = ['add', $b[$j++]];
        }

        return $ops;
    }
}
