<?php

namespace App\Services\Extraction;

/**
 * FR-EXT-07: memisahkan blok dokumen menjadi kandidat finding berdasarkan profil template.
 * Bekerja pada daftar blok (bukan file), sehingga dapat dijalankan ulang untuk pratinjau tanpa memproses dokumen lagi.
 *
 * Pembuka finding: heading teratas di dalam bab temuan, baris yang cocok pola penomoran, atau label judul
 * (mis. "Nama Finding"). Label field dikenali pada heading, awal baris paragraf, dan kolom pertama tabel.
 */
class Segmenter
{
    private array $config;

    /** @var array<string, string> label (huruf kecil) => key field */
    private array $labelMap = [];

    private string $labelRegex = '';

    /** @var array<string, string> label subfield (huruf kecil) => key subfield */
    private array $subMap = [];

    private string $subRegex = '';

    /** @var list<array<string, mixed>> */
    private array $findings = [];

    private ?int $cur = null;

    private ?string $field = null;

    /** @var array<string, array<int, array{0: int, 1: ?string}>> tableId => row => [finding, field] */
    private array $tableRows = [];

    /** @var array<string, array{finding: ?string, field: ?string, confidence: ?string, section_id: ?string}> */
    private array $imageLinks = [];

    /** @var list<array{code: string, location: ?string, message: string}> */
    private array $warnings = [];

    /** @param array<string, mixed> $config hasil TemplateConfig */
    public function __construct(array $config)
    {
        $this->config = $config;
        foreach ($config['fields'] ?? [] as $f) {
            foreach ($f['labels'] as $label) {
                $this->labelMap[mb_strtolower(trim($label))] = $f['key'];
            }
        }
        foreach ($config['subfields'] ?? [] as $f) {
            foreach ($f['labels'] as $label) {
                $this->subMap[mb_strtolower(trim($label))] = $f['key'];
            }
        }
        $this->labelRegex = self::alternation(array_keys($this->labelMap));
        $this->subRegex = self::alternation(array_keys($this->subMap));
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @return array{findings: list<array<string, mixed>>, sections: list<array>, image_links: array, warnings: list<array>, unmatched: int}
     */
    public function segment(array $blocks): array
    {
        $this->findings = [];
        $this->cur = null;
        $this->field = null;
        $this->tableRows = [];
        $this->imageLinks = [];
        $this->warnings = [];

        $sections = [];
        $sectionId = null;
        $hasChapter = $this->hasChapter($blocks);
        if (! $hasChapter) {
            $this->warn('Bab temuan tidak ditemukan berdasarkan profil template. Seluruh dokumen dipindai untuk mencari finding.');
        }
        $inChapter = ! $hasChapter;
        $chapterLevel = null;
        $findingLevel = null;

        foreach ($blocks as $b) {
            if ($b['type'] === 'heading') {
                $sectionId = 's'.(count($sections) + 1);
                $sections[] = ['id' => $sectionId, 'level' => $b['level'], 'heading' => $b['text'], 'order' => $b['order'], 'page' => $b['page'] ?? null];
            }
            $b['section_id'] = $sectionId;

            $firstLine = $b['type'] === 'heading' ? $b['text'] : ($b['type'] === 'paragraph' ? strtok($b['text'], "\n") : '');
            $singleLine = $b['type'] === 'heading' || ($b['type'] === 'paragraph' && ! str_contains($b['text'], "\n"));

            // Bab temuan dimulai.
            if ($singleLine && $this->matchesAny($firstLine, $this->config['findings_chapter_patterns'] ?? []) && ! $this->labelOf($firstLine)) {
                $this->close();
                $inChapter = true;
                $chapterLevel = $b['type'] === 'heading' ? $b['level'] : null;
                $findingLevel = null;

                continue;
            }
            if (! $inChapter) {
                if ($b['type'] === 'image') {
                    $this->linkImage($b, null, null, null);
                }

                continue;
            }
            // Bab penutup: berhenti memindai.
            if ($singleLine && $this->matchesAny($firstLine, $this->config['end_patterns'] ?? []) && ! $this->labelOf($firstLine)) {
                $this->close();
                $inChapter = false;

                continue;
            }

            match ($b['type']) {
                'heading' => $this->heading($b, $chapterLevel, $findingLevel, $inChapter),
                'paragraph' => $this->paragraph($b),
                'table' => $this->table($b),
                'image' => $this->image($b),
                default => null,
            };
        }
        $this->close();

        $findings = array_values(array_filter($this->findings, fn ($f) => $f['has_content']));
        foreach ($findings as $i => &$f) {
            $f = $this->finalize($f, $i + 1);
        }
        unset($f);
        if (! $findings) {
            $this->warn('Tidak ada finding yang cocok dengan profil template.');
        }

        // Kunci tautan gambar memakai ref finding final.
        $refs = [];
        foreach ($findings as $f) {
            $refs[$f['tmp']] = $f['ref'];
        }
        foreach ($this->imageLinks as $id => $link) {
            $this->imageLinks[$id]['finding'] = $link['finding'] !== null ? ($refs[$link['finding']] ?? null) : null;
            if ($this->imageLinks[$id]['finding'] === null) {
                $this->imageLinks[$id]['confidence'] = null;
            }
        }
        $unmatched = count(array_filter($findings, fn ($f) => ! $f['template_match']));
        $unlinked = count(array_filter($this->imageLinks, fn ($l) => $l['finding'] === null));
        if ($unlinked) {
            $this->warn("{$unlinked} gambar tidak terkait dengan finding mana pun dan ditandai \"tidak terkait\".");
        }

        return [
            'findings' => array_map(fn ($f) => array_diff_key($f, ['tmp' => 1, 'has_content' => 1]), $findings),
            'sections' => $sections,
            'image_links' => $this->imageLinks,
            'warnings' => $this->warnings,
            'unmatched' => $unmatched,
        ];
    }

    // ---------------------------------------------------------------- blok

    private function heading(array $b, ?int $chapterLevel, ?int &$findingLevel, bool &$inChapter): void
    {
        $text = $b['text'];
        if ($key = $this->labelOf($text)) {
            [$k, $value] = $key;
            $this->setField($k, $value, $b);

            return;
        }
        if ($chapterLevel !== null && $b['level'] <= $chapterLevel) {
            // Bab lain setelah bab temuan.
            $this->close();
            $inChapter = false;

            return;
        }
        $isStart = (($this->config['finding_start']['heading'] ?? false) && ($findingLevel === null || $b['level'] <= $findingLevel))
            || $this->matchesAny($text, $this->config['finding_start']['patterns'] ?? []);
        if ($isStart) {
            $findingLevel ??= $b['level'];
            $this->start($this->stripTitle($text), 'heading', $b);

            return;
        }
        $this->append($text, $b, false);
    }

    private function paragraph(array $b): void
    {
        $lines = explode("\n", $b['text']);
        $soft = ! empty($b['soft_wrap']);

        // Paragraf pendek yang cocok pola pembuka finding (dokumen tanpa style heading, hasil scan).
        // Judul panjang bisa terpotong menjadi 2-3 baris, jadi baris-barisnya digabung menjadi judul.
        $short = count($lines) <= 3 && mb_strlen($b['text']) <= 220 && ! preg_match('/[.;]\s*$/u', $b['text']);
        if ($short && ! $this->labelOf($lines[0]) && $this->matchesAny($lines[0], $this->config['finding_start']['patterns'] ?? [])) {
            $this->start($this->stripTitle(implode(' ', $lines)), 'pattern', $b);

            return;
        }

        $joinNext = false;
        foreach ($lines as $line) {
            if ($label = $this->labelOf($line)) {
                [$k, $value] = $label;
                $this->setField($k, $value, $b);
                $joinNext = false;

                continue;
            }
            // Baris lanjutan PDF digabung dengan spasi, kecuali sub-label, butir daftar, atau baris setelah titik dua.
            $newLine = ! $soft || ! $joinNext || $this->subOf($line) || preg_match('/^\s*[•\-*]\s/u', $line);
            $this->append($line, $b, ! $newLine);
            $joinNext = ! preg_match('/:\s*$/u', $line);
        }
    }

    private function table(array $b): void
    {
        $rows = $b['rows'];
        $labelRows = 0;
        foreach ($rows as $row) {
            if (isset($row[0]) && $this->labelOf($row[0], strict: true)) {
                $labelRows++;
            }
        }
        // Tabel label (kolom pertama berisi label field), mis. satu tabel per finding.
        if ($rows && $labelRows >= max(1, (int) ceil(count($rows) * 0.5))) {
            foreach ($rows as $r => $row) {
                $value = trim(implode("\n", array_filter(array_slice($row, 1), fn ($c) => trim($c) !== '')));
                if ($label = $this->labelOf($row[0], strict: true)) {
                    $this->setField($label[0], $value, $b);
                } else {
                    $this->append(trim($row[0].($value !== '' ? ': '.$value : '')), $b, false);
                }
                $this->tableRows[$b['id']][$r] = [$this->cur, $this->field];
            }
            $this->attachTable($b);

            return;
        }

        // Tabel isi (mis. tabel CVSS di dalam bagian CVSS Score): diratakan menjadi baris "kolom1: kolom2".
        foreach ($rows as $row) {
            $cells = array_values(array_filter($row, fn ($c) => trim($c) !== ''));
            if ($cells) {
                $this->append(count($cells) === 2 ? $cells[0].': '.$cells[1] : implode(' | ', $cells), $b, false);
            }
        }
        $this->attachTable($b);
    }

    private function image(array $b): void
    {
        // Gambar di dalam baris tabel label mengikuti field baris tersebut.
        if (isset($b['table_id'], $b['table_row']) && isset($this->tableRows[$b['table_id']][$b['table_row']])) {
            [$finding, $field] = $this->tableRows[$b['table_id']][$b['table_row']];
            $this->linkImage($b, $finding, $field, $field === 'evidence' ? 'high' : 'medium');

            return;
        }
        if ($this->cur === null) {
            $this->linkImage($b, null, null, null);

            return;
        }
        $this->linkImage($b, $this->cur, $this->field, $this->field === 'evidence' ? 'high' : ($this->field ? 'medium' : 'low'));
    }

    // ---------------------------------------------------------------- state finding

    private function start(string $title, string $source, array $b): void
    {
        $this->close();
        $this->findings[] = [
            'tmp' => count($this->findings),
            'title_source' => $source,
            'fields' => [],
            'raw' => [],
            'section_ids' => array_filter([$b['section_id'] ?? null]),
            'table_ids' => [],
            'image_ids' => [],
            'page' => $b['page'] ?? null,
            'order' => $b['order'],
            'has_content' => true,
        ];
        $this->cur = array_key_last($this->findings);
        $this->field = null;
        if ($title !== '') {
            $this->findings[$this->cur]['fields']['title'] = ['text' => $title, 'source' => $source, 'order' => $b['order'], 'page' => $b['page'] ?? null];
        }
        $this->findings[$this->cur]['raw'][] = $title;
    }

    private function setField(string $key, string $value, array $b): void
    {
        if ($key === 'title' && ($this->config['finding_start']['title_label'] ?? true)) {
            // Label judul membuka finding baru, kecuali finding saat ini baru dibuka oleh heading tanpa isi lain.
            $f = $this->cur !== null ? $this->findings[$this->cur] : null;
            $onlyHeadingTitle = $f && array_keys($f['fields']) === ['title'] && $f['title_source'] !== 'label'
                || $f && ! $f['fields'];
            if (! $onlyHeadingTitle) {
                $this->start($value, 'label', $b);
                $this->field = 'title';

                return;
            }
        }
        if ($this->cur === null) {
            // Label field sebelum pembuka finding: buat finding tanpa judul agar isi tidak hilang.
            $this->start('', 'none', $b);
        }
        $f = &$this->findings[$this->cur];
        if (isset($f['fields'][$key]) && $key !== 'title' && trim($f['fields'][$key]['text']) !== '') {
            $f['warnings'][] = "Label untuk field {$key} muncul lebih dari sekali; isinya digabung.";
            $f['fields'][$key]['text'] .= "\n".$value;
        } else {
            $f['fields'][$key] = ['text' => $value, 'source' => $key === 'title' ? 'label' : 'label', 'order' => $b['order'], 'page' => $b['page'] ?? null];
            if ($key === 'title') {
                $f['title_source'] = 'label';
            }
        }
        $f['raw'][] = $value;
        $this->field = $key;
    }

    private function append(string $text, array $b, bool $sameLine): void
    {
        $text = trim($text);
        if ($text === '' || $this->cur === null) {
            return;
        }
        $f = &$this->findings[$this->cur];
        $f['raw'][] = $text;
        $key = $this->field ?? '_unlabeled';
        if (! isset($f['fields'][$key])) {
            $f['fields'][$key] = ['text' => $text, 'source' => $key === '_unlabeled' ? 'unlabeled' : 'label', 'order' => $b['order'], 'page' => $b['page'] ?? null];

            return;
        }
        $current = $f['fields'][$key]['text'];
        $f['fields'][$key]['text'] = $current === '' ? $text : $current.($sameLine ? ' ' : "\n").$text;
    }

    private function attachTable(array $b): void
    {
        if ($this->cur !== null) {
            $this->findings[$this->cur]['table_ids'][] = $b['id'];
        }
    }

    private function linkImage(array $b, ?int $finding, ?string $field, ?string $confidence): void
    {
        $this->imageLinks[$b['id']] = ['finding' => $finding, 'field' => $field, 'confidence' => $confidence, 'section_id' => $b['section_id'] ?? null];
        if ($finding !== null) {
            $this->findings[$finding]['image_ids'][] = $b['id'];
        }
    }

    private function close(): void
    {
        $this->cur = null;
        $this->field = null;
    }

    // ---------------------------------------------------------------- hasil akhir

    private function finalize(array $f, int $ordinal): array
    {
        $text = fn (string $k) => isset($f['fields'][$k]) ? trim($f['fields'][$k]['text']) : null;
        $warnings = $f['warnings'] ?? [];
        $location = $f['page'] ? 'halaman '.$f['page'] : 'blok '.$f['order'];

        // Bukti temuan dapat berupa gambar saja (tanpa teks) di bawah label bukti.
        $evidenceImage = (bool) array_filter($this->imageLinks, fn ($l) => $l['finding'] === $f['tmp'] && $l['field'] === 'evidence');
        if ($evidenceImage && isset($f['fields']['evidence'])) {
            $f['fields']['evidence']['has_image'] = true;
        }
        $missing = [];
        foreach ($this->config['fields'] ?? [] as $field) {
            if ($field['key'] === 'evidence' && $evidenceImage) {
                continue;
            }
            if (! empty($field['required']) && ($text($field['key']) === null || $text($field['key']) === '')) {
                $missing[] = $field['labels'][0];
            }
        }
        foreach ($missing as $label) {
            $warnings[] = "Field \"{$label}\" tidak ditemukan.";
        }
        if (isset($f['fields']['_unlabeled'])) {
            $warnings[] = 'Sebagian isi finding tidak berada di bawah label yang dikenali template.';
        }

        $cvss = self::parseCvss((string) $text('cvss'));
        $resources = (string) $text('affected_resources');
        $subs = $this->parseSubfields($resources);
        $ref = 'f'.$ordinal;
        foreach ($warnings as $w) {
            $this->warnings[] = ['code' => 'FR-EXT-07', 'location' => $location, 'message' => "Finding {$ordinal}: {$w}"];
        }

        return [
            'tmp' => $f['tmp'],
            'has_content' => true,
            'ref' => $ref,
            'ordinal' => $ordinal,
            'title' => $text('title'),
            'description' => $text('description'),
            'cvss_score_raw' => $text('cvss') !== null ? mb_substr($text('cvss'), 0, 100) : null,
            'cvss_score' => $cvss['score'],
            'cvss_vector' => $cvss['vector'],
            'severity' => $cvss['severity'],
            'asset_type' => $subs['asset_type'] ?? null,
            'base_url' => $subs['base_url'] ?? null,
            'endpoint' => $subs['endpoint'] ?? null,
            'affected_resources' => $text('affected_resources'),
            'standards' => $text('standards'),
            'recommendation' => $text('recommendation'),
            'evidence_text' => $text('evidence'),
            'risk' => $text('risk'),
            'raw_text' => implode("\n", array_filter($f['raw'], fn ($l) => $l !== '')),
            'fields' => array_map(fn ($v) => ['present' => trim($v['text']) !== '' || ! empty($v['has_image']), 'source' => $v['source'], 'page' => $v['page'], 'order' => $v['order']], $f['fields']),
            'template_match' => ! $missing,
            'warnings' => $warnings,
            'section_ids' => array_values(array_unique($f['section_ids'])),
            'table_ids' => array_values(array_unique($f['table_ids'])),
            'image_ids' => array_values(array_unique($f['image_ids'])),
            'page' => $f['page'],
        ];
    }

    /** @return array{score: ?string, vector: ?string, severity: ?string} */
    public static function parseCvss(string $text): array
    {
        $vector = null;
        if (preg_match('~CVSS:(?:3\.[01]|4\.0)(?:/[A-Za-z]{1,3}:[A-Za-z])+~', $text, $m)) {
            $vector = $m[0];
        } elseif (preg_match('~\bAV:[NALP](?:/[A-Za-z]{1,3}:[A-Za-z])+~', $text, $m)) {
            $vector = $m[0];
        }
        // Skor: angka 0.0–10.0 di luar vector, diutamakan yang didahului kata skor/score.
        $plain = $vector ? str_replace($vector, ' ', $text) : $text;
        $plain = preg_replace('~CVSS\s*:?\s*v?\s*[34](\.\d)?~i', ' ', $plain) ?? $plain;
        $score = null;
        if (preg_match('~(?:skor|score|nilai)[^0-9\n]{0,20}(10(?:[.,]0)?|\d[.,]\d)(?![\d.])~iu', $plain, $m)
            || preg_match('~(?<![\d.])(10(?:[.,]0)?|\d[.,]\d)(?![\d.])~u', $plain, $m)) {
            $score = str_replace(',', '.', $m[1]);
            $score = number_format((float) $score, 1, '.', '');
        }
        $severity = null;
        $map = ['critical' => 'Critical', 'kritis' => 'Critical', 'high' => 'High', 'tinggi' => 'High', 'medium' => 'Medium',
            'sedang' => 'Medium', 'menengah' => 'Medium', 'low' => 'Low', 'rendah' => 'Low', 'none' => 'None', 'informational' => 'None', 'informasi' => 'None'];
        if (preg_match('~\b('.implode('|', array_keys($map)).')\b~iu', $plain, $m)) {
            $severity = $map[mb_strtolower($m[1])];
        }

        return ['score' => $score, 'vector' => $vector, 'severity' => $severity];
    }

    /** @return array<string, string> */
    private function parseSubfields(string $text): array
    {
        $out = [];
        if ($this->subRegex === '') {
            return $out;
        }
        foreach (explode("\n", $text) as $line) {
            if ($sub = $this->subOf($line)) {
                [$key, $value] = $sub;
                if ($value !== '') {
                    $out[$key] = isset($out[$key]) ? $out[$key]."\n".$value : $value;
                }
            }
        }

        return $out;
    }

    // ---------------------------------------------------------------- pencocokan

    /**
     * Label field di awal baris: "Label", "Label:", "Label: isi", atau (label multi-kata) "Label isi".
     *
     * @return array{0: string, 1: string}|null [key, isi setelah label]
     */
    private function labelOf(string $line, bool $strict = false): ?array
    {
        if ($this->labelRegex === '') {
            return null;
        }
        $line = $this->stripTitleNumber(trim(preg_replace('/^\s*[•\-*]\s+/u', '', $line) ?? $line));
        if (! preg_match('~^('.$this->labelRegex.')\s*(?:[:：]\s*(.*)|$|\s+(.+))$~isu', $line, $m)) {
            return null;
        }
        $label = mb_strtolower($m[1]);
        $rest = trim(($m[2] ?? '') !== '' ? $m[2] : ($m[3] ?? ''));
        // Tanpa titik dua, label satu kata yang diikuti teks dianggap kalimat biasa (mis. "Deskripsi singkat ...").
        if (! $strict && ($m[3] ?? '') !== '' && ! str_contains($label, ' ')) {
            return null;
        }
        if ($strict && ($m[3] ?? '') !== '') {
            return null; // sel tabel label berisi label saja
        }

        return [$this->labelMap[$label], $rest];
    }

    /** @return array{0: string, 1: string}|null */
    private function subOf(string $line): ?array
    {
        if ($this->subRegex === '') {
            return null;
        }
        $line = trim(preg_replace('/^\s*[•\-*]\s+/u', '', $line) ?? $line);
        if (! preg_match('~^('.$this->subRegex.')\s*[:：]\s*(.*)$~isu', $line, $m)) {
            return null;
        }

        return [$this->subMap[mb_strtolower($m[1])], trim($m[2])];
    }

    private function hasChapter(array $blocks): bool
    {
        foreach ($blocks as $b) {
            $line = $b['type'] === 'heading' ? $b['text'] : ($b['type'] === 'paragraph' && ! str_contains($b['text'], "\n") ? $b['text'] : null);
            if ($line !== null && $this->matchesAny($line, $this->config['findings_chapter_patterns'] ?? []) && ! $this->labelOf($line)) {
                return true;
            }
        }

        return false;
    }

    private function matchesAny(string $text, array $patterns): bool
    {
        foreach ($patterns as $p) {
            if (preg_match(TemplateConfig::regex($p), trim($text))) {
                return true;
            }
        }

        return false;
    }

    private function stripTitle(string $text): string
    {
        return trim($this->stripTitleNumber($text));
    }

    private function stripTitleNumber(string $text): string
    {
        $pattern = $this->config['title_strip'] ?? null;

        return $pattern ? (preg_replace(TemplateConfig::regex($pattern), '', $text, 1) ?? $text) : $text;
    }

    private function warn(string $message, ?string $location = null): void
    {
        $this->warnings[] = ['code' => 'FR-EXT-07', 'location' => $location, 'message' => $message];
    }

    /** @param list<string> $labels */
    private static function alternation(array $labels): string
    {
        usort($labels, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a)); // label terpanjang dicoba lebih dulu

        return implode('|', array_map(fn ($l) => str_replace(' ', '\s+', preg_quote($l, '~')), $labels));
    }
}
