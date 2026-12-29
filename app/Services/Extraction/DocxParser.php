<?php

namespace App\Services\Extraction;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use XMLReader;
use ZipArchive;

/**
 * DOC-02 / DESIGN 5.1: baca DOCX langsung dari arsip ZIP.
 * document.xml dibaca per blok dengan XMLReader (DOC-09) sehingga dokumen besar tidak dimuat utuh ke memori.
 * Heading dari style/outline level, tabel dengan penanda sel gabungan (FR-EXT-02),
 * gambar dari relasi r:embed ke word/media (FR-EXT-03), dan peringatan DOC-08.
 */
class DocxParser
{
    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private const R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const A = 'http://schemas.openxmlformats.org/drawingml/2006/main';

    private const V = 'urn:schemas-microsoft-com:vml';

    private ZipArchive $zip;

    /** @var array<string, array{target: string, external: bool}> */
    private array $rels = [];

    /** @var array<string, int> styleId => level heading */
    private array $headingStyles = [];

    private ExtractedDocument $doc;

    private ImageStore $images;

    private int $paragraphNo = 0;

    /** @var array<string, int> peringatan yang sudah dicatat per kode, agar tidak berulang ratusan kali */
    private array $warned = [];

    public function parse(string $path, ImageStore $images, string $sourceFormat = 'docx'): ExtractedDocument
    {
        $this->doc = new ExtractedDocument($sourceFormat);
        $this->images = $images;
        $this->zip = new ZipArchive;
        if ($this->zip->open($path, ZipArchive::RDONLY) !== true || $this->zip->locateName('word/document.xml') === false) {
            throw ExtractionFailed::unreadable('Arsip DOCX tidak dapat dibuka.');
        }

        try {
            $this->rels = $this->readRels();
            $this->headingStyles = $this->readHeadingStyles();
            $this->doc->pageCount = $this->readPageCount();
            $this->checkAuxiliaryParts();
            $this->readBody($path);
        } finally {
            $this->zip->close();
        }

        return $this->doc;
    }

    private function readBody(string $path): void
    {
        $uri = 'zip://'.str_replace('\\', '/', realpath($path) ?: $path).'#word/document.xml';
        $reader = new XMLReader;
        if (! @$reader->open($uri, null, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE)) {
            throw ExtractionFailed::unreadable('document.xml tidak dapat dibaca.');
        }

        try {
            // Maju ke w:body, lalu baca anak langsungnya satu per satu.
            while (@$reader->read()) {
                if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'body' && $reader->namespaceURI === self::W) {
                    break;
                }
            }
            if ($reader->localName !== 'body') {
                throw ExtractionFailed::unreadable('Isi dokumen (w:body) tidak ditemukan.');
            }
            $depth = $reader->depth;
            if (! $reader->isEmptyElement) {
                @$reader->read();
                while ($reader->depth > $depth) {
                    if ($reader->nodeType === XMLReader::ELEMENT && $reader->depth === $depth + 1) {
                        $node = $reader->expand();
                        if ($node instanceof DOMElement) {
                            $dom = new DOMDocument;
                            $this->block($dom->importNode($node, true));
                        }
                        if (! @$reader->next()) {
                            break;
                        }

                        continue;
                    }
                    if (! @$reader->read()) {
                        break;
                    }
                }
            }
        } finally {
            $reader->close();
        }
        if (libxml_get_last_error()) {
            libxml_clear_errors();
        }
    }

    private function block(DOMNode $node): void
    {
        if (! $node instanceof DOMElement || $node->namespaceURI !== self::W) {
            return;
        }
        match ($node->localName) {
            'p' => $this->paragraph($node),
            'tbl' => $this->table($node),
            // Content control: proses isinya.
            'sdt' => $this->children($node, 'sdtContent'),
            'customXml' => $this->eachChild($node),
            default => null,
        };
    }

    private function children(DOMElement $node, string $wrapper): void
    {
        foreach ($node->childNodes as $c) {
            if ($c instanceof DOMElement && $c->localName === $wrapper) {
                $this->eachChild($c);
            }
        }
    }

    private function eachChild(DOMElement $node): void
    {
        foreach ($node->childNodes as $c) {
            $this->block($c);
        }
    }

    private function paragraph(DOMElement $p): void
    {
        $this->paragraphNo++;
        [$text, $imageIds] = $this->paragraphContent($p);
        $level = $this->headingLevel($p);

        if ($level !== null && $text !== '') {
            $this->doc->heading($text, $level);
        } else {
            $this->doc->paragraph($text);
        }
        foreach ($imageIds as [$id, $image]) {
            $this->doc->image($id, $image + ['paragraph' => $this->paragraphNo]);
        }
    }

    /** @return array{0: string, 1: list<array{0: string, 1: array}>} */
    private function paragraphContent(DOMElement $p): array
    {
        $text = '';
        $images = [];
        $this->walk($p, $text, $images);

        return [$text, $images];
    }

    /** Telusuri isi paragraf secara berurutan. */
    private function walk(DOMNode $node, string &$text, array &$images): void
    {
        foreach ($node->childNodes as $c) {
            if (! $c instanceof DOMElement) {
                continue;
            }
            $ns = $c->namespaceURI;
            $name = $c->localName;

            if ($ns === self::W) {
                switch ($name) {
                    case 't':
                        $text .= $c->textContent;

                        continue 2;
                    case 'tab':
                        $text .= "\t";

                        continue 2;
                    case 'br':
                    case 'cr':
                        $text .= "\n";

                        continue 2;
                    case 'noBreakHyphen':
                        $text .= '-';

                        continue 2;
                    case 'instrText':
                    case 'delText':
                    case 'pPr':
                    case 'rPr':
                        continue 2; // kode field, teks terhapus (tracked changes), properti
                    case 'txbxContent':
                        $this->warnOnce('DOC-08', 'Kotak teks (text box) tidak dibaca sebagai isi laporan.', $this->location());

                        continue 2;
                    case 'object':
                        $this->warnOnce('DOC-08-OBJ', 'Objek tertanam (embedded object) tidak dapat dibaca.', $this->location());
                        break;
                    case 'footnoteReference':
                    case 'endnoteReference':
                        continue 2;
                }
            }
            if ($ns === self::A && $name === 'blip') {
                $this->collectImage($c->getAttributeNS(self::R, 'embed') ?: $c->getAttributeNS(self::R, 'link'), $images);

                continue;
            }
            if ($ns === self::V && $name === 'imagedata') {
                $this->collectImage($c->getAttributeNS(self::R, 'id'), $images);

                continue;
            }
            if ($ns === self::V && $name === 'textbox') {
                $this->warnOnce('DOC-08', 'Kotak teks (text box) tidak dibaca sebagai isi laporan.', $this->location());

                continue;
            }
            if ($ns === 'http://schemas.openxmlformats.org/markup-compatibility/2006' && $name === 'Fallback') {
                continue; // konten alternatif lama; isi utama sudah dibaca dari Choice
            }
            $this->walk($c, $text, $images);
        }
    }

    private function collectImage(string $rid, array &$images): void
    {
        $rel = $this->rels[$rid] ?? null;
        if (! $rid || ! $rel) {
            return;
        }
        if ($rel['external']) {
            $this->warnOnce('DOC-08-LINK', 'Gambar bertaut eksternal tidak diambil.', $this->location());

            return;
        }
        $bytes = $this->zip->getFromName($rel['target']);
        if ($bytes === false) {
            $this->doc->warn('DOC-12', 'Gambar tidak ditemukan di arsip dokumen.', $this->location());

            return;
        }
        $image = $this->images->put($bytes, pathinfo($rel['target'], PATHINFO_EXTENSION));
        unset($bytes);
        $images[] = [$this->doc->nextImageId(), $image];
    }

    private function table(DOMElement $tbl): void
    {
        $rows = [];
        $merged = [];
        $rowImages = [];
        $pendingImages = [];

        foreach ($this->childElements($tbl, 'tr') as $r => $tr) {
            $row = [];
            foreach ($this->childElements($tr, 'tc') as $tc) {
                $col = count($row);
                $span = 1;
                $vmerge = null;
                foreach ($this->childElements($tc, 'tcPr') as $pr) {
                    foreach ($this->childElements($pr, 'gridSpan') as $g) {
                        $span = max(1, (int) $g->getAttributeNS(self::W, 'val'));
                    }
                    foreach ($this->childElements($pr, 'vMerge') as $v) {
                        $vmerge = $v->getAttributeNS(self::W, 'val') ?: 'continue';
                    }
                }

                $parts = [];
                foreach ($tc->childNodes as $child) {
                    if (! $child instanceof DOMElement) {
                        continue;
                    }
                    if ($child->localName === 'p') {
                        $this->paragraphNo++;
                        [$t, $imgs] = $this->paragraphContent($child);
                        $parts[] = $t;
                        foreach ($imgs as $img) {
                            $rowImages[$r][] = $img[0];
                            $pendingImages[] = [$img[0], $img[1] + ['paragraph' => $this->paragraphNo, 'table_row' => $r]];
                        }
                    } elseif ($child->localName === 'tbl') {
                        // Tabel bersarang diratakan menjadi teks.
                        $this->warnOnce('DOC-12-NESTED', 'Tabel bersarang diratakan menjadi teks.', $this->location());
                        $parts[] = $this->flattenTable($child);
                    }
                }

                if ($vmerge === 'continue') {
                    $merged[] = ['row' => $r, 'col' => $col, 'kind' => 'vertical_continue'];
                    $row[] = '';
                } else {
                    if ($vmerge === 'restart') {
                        $merged[] = ['row' => $r, 'col' => $col, 'kind' => 'vertical_start'];
                    }
                    $row[] = trim(implode("\n", $parts));
                }
                if ($span > 1) {
                    $merged[] = ['row' => $r, 'col' => $col, 'kind' => 'horizontal', 'span' => $span];
                    for ($i = 1; $i < $span; $i++) {
                        $row[] = '';
                    }
                }
            }
            $rows[] = $row;
        }

        $tableId = $this->doc->table($rows, 'high', null, $merged, $rowImages);
        foreach ($pendingImages as [$id, $image]) {
            $this->doc->image($id, $image + ['table_id' => $tableId]);
        }
    }

    private function flattenTable(DOMElement $tbl): string
    {
        $lines = [];
        foreach ($this->childElements($tbl, 'tr') as $tr) {
            $cells = [];
            foreach ($this->childElements($tr, 'tc') as $tc) {
                $cells[] = trim(preg_replace('/\s+/u', ' ', $tc->textContent) ?? '');
            }
            $lines[] = implode(' | ', $cells);
        }

        return implode("\n", $lines);
    }

    /** @return list<DOMElement> */
    private function childElements(DOMElement $node, string $name): array
    {
        $out = [];
        foreach ($node->childNodes as $c) {
            if ($c instanceof DOMElement && $c->localName === $name && $c->namespaceURI === self::W) {
                $out[] = $c;
            }
        }

        return $out;
    }

    private function headingLevel(DOMElement $p): ?int
    {
        foreach ($this->childElements($p, 'pPr') as $pr) {
            foreach ($this->childElements($pr, 'outlineLvl') as $o) {
                $v = (int) $o->getAttributeNS(self::W, 'val');
                if ($v < 9) {
                    return $v + 1;
                }
            }
            foreach ($this->childElements($pr, 'pStyle') as $s) {
                $id = $s->getAttributeNS(self::W, 'val');

                return $this->headingStyles[$id] ?? self::levelFromName($id);
            }
        }

        return null;
    }

    private static function levelFromName(string $name): ?int
    {
        $n = strtolower(str_replace(' ', '', $name));
        if ($n === 'title' || $n === 'judul') {
            return 1;
        }

        return preg_match('/^(heading|judul|kop)(\d)$/', $n, $m) ? (int) $m[2] : null;
    }

    /** @return array<string, int> */
    private function readHeadingStyles(): array
    {
        $xml = $this->zip->getFromName('word/styles.xml');
        if ($xml === false) {
            return [];
        }
        $dom = $this->loadXml($xml);
        if (! $dom) {
            return [];
        }
        $xp = new DOMXPath($dom);
        $xp->registerNamespace('w', self::W);
        $levels = [];
        $basedOn = [];
        foreach ($xp->query('//w:style[@w:type="paragraph"]') as $style) {
            /** @var DOMElement $style */
            $id = $style->getAttributeNS(self::W, 'styleId');
            $name = $xp->evaluate('string(w:name/@w:val)', $style);
            $outline = $xp->evaluate('string(w:pPr/w:outlineLvl/@w:val)', $style);
            $level = $outline !== '' && (int) $outline < 9 ? (int) $outline + 1 : (self::levelFromName($name) ?? self::levelFromName($id));
            if ($level !== null) {
                $levels[$id] = $level;
            }
            $parent = $xp->evaluate('string(w:basedOn/@w:val)', $style);
            if ($parent !== '') {
                $basedOn[$id] = $parent;
            }
        }
        // Style turunan dari heading ikut menjadi heading (satu tingkat).
        foreach ($basedOn as $id => $parent) {
            if (! isset($levels[$id]) && isset($levels[$parent])) {
                $levels[$id] = $levels[$parent];
            }
        }

        return $levels;
    }

    /** @return array<string, array{target: string, external: bool}> */
    private function readRels(): array
    {
        $xml = $this->zip->getFromName('word/_rels/document.xml.rels');
        $dom = $xml !== false ? $this->loadXml($xml) : null;
        if (! $dom) {
            return [];
        }
        $rels = [];
        foreach ($dom->getElementsByTagName('Relationship') as $rel) {
            /** @var DOMElement $rel */
            $target = $rel->getAttribute('Target');
            $external = $rel->getAttribute('TargetMode') === 'External';
            if (! $external) {
                $target = self::resolve('word/', $target);
            }
            $rels[$rel->getAttribute('Id')] = ['target' => $target, 'external' => $external];
        }

        return $rels;
    }

    private static function resolve(string $base, string $target): string
    {
        if (str_starts_with($target, '/')) {
            return ltrim($target, '/');
        }
        $parts = [];
        foreach (explode('/', $base.$target) as $seg) {
            if ($seg === '..') {
                array_pop($parts);
            } elseif ($seg !== '' && $seg !== '.') {
                $parts[] = $seg;
            }
        }

        return implode('/', $parts);
    }

    private function readPageCount(): ?int
    {
        $xml = $this->zip->getFromName('docProps/app.xml');
        if ($xml !== false && preg_match('#<(?:\w+:)?Pages>(\d+)</#', $xml, $m)) {
            return (int) $m[1];
        }

        return null;
    }

    /** DOC-08: bagian dokumen yang tidak dibaca dicatat sebagai peringatan. */
    private function checkAuxiliaryParts(): void
    {
        foreach (['word/footnotes.xml' => 'Catatan kaki', 'word/endnotes.xml' => 'Catatan akhir'] as $part => $label) {
            $xml = $this->zip->getFromName($part);
            // id -1 dan 0 adalah pemisah bawaan, bukan catatan sungguhan.
            if ($xml !== false && preg_match('/<w:(?:footnote|endnote)(?![^>]*w:type=)[^>]*w:id="[1-9]/', $xml)) {
                $this->doc->warn('DOC-08', "{$label} tidak dibaca sebagai isi laporan.");
            }
        }
        if ($this->zip->locateName('word/comments.xml') !== false) {
            $this->doc->warn('DOC-08', 'Komentar pada dokumen tidak dibaca.');
        }
        for ($i = 0; $i < $this->zip->numFiles; $i++) {
            $name = (string) $this->zip->getNameIndex($i);
            if (preg_match('#^word/(header|footer)\d*\.xml$#', $name)) {
                // Hanya diperingatkan bila header/footer benar-benar berisi teks.
                $xml = (string) $this->zip->getFromName($name);
                if (preg_match_all('#<w:t(?:\s[^>]*)?>([^<]+)</w:t>#', $xml, $m) && trim(implode('', $m[1])) !== '') {
                    $this->doc->warn('DOC-08', 'Header dan footer tidak dibaca sebagai isi laporan.');
                    break;
                }
            }
        }
    }

    private function loadXml(string $xml): ?DOMDocument
    {
        $dom = new DOMDocument;
        $prev = libxml_use_internal_errors(true);
        $ok = $dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        return $ok ? $dom : null;
    }

    private function location(): string
    {
        return 'paragraf '.$this->paragraphNo;
    }

    private function warnOnce(string $key, string $message, ?string $location): void
    {
        $this->warned[$key] = ($this->warned[$key] ?? 0) + 1;
        if ($this->warned[$key] === 1) {
            $this->doc->warn(explode('-', $key)[0].'-'.explode('-', $key)[1], $message, $location);
        }
    }
}
