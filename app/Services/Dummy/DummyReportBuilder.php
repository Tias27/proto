<?php

namespace App\Services\Dummy;

use App\Services\Extraction\CliRunner;
use App\Services\Extraction\DocumentConverter;
use Illuminate\Support\Facades\File;
use PhpOffice\PhpWord\Element\Section;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Style\Language;

/**
 * Membuat laporan dummy (SEC-16) dalam format DOCX, DOC, PDF, dan PDF hasil scan.
 * Setiap dokumen diberi label DATA DUMMY di judul, pembuka, dan footer.
 *
 * Dua tata letak finding:
 * - heading: judul finding sebagai Heading 2, tiap bagian sebagai Heading 3.
 * - tabel: satu tabel dua kolom per finding (label | isi).
 */
class DummyReportBuilder
{
    private const LABELS = [
        'title' => 'Nama Finding',
        'description' => 'Deskripsi',
        'cvss' => 'CVSS Score',
        'resources' => 'Sumber Daya Terpengaruh',
        'standards' => 'Standar',
        'recommendation' => 'Rekomendasi',
        'evidence' => 'Bukti Temuan',
        'risk' => 'Risiko',
    ];

    private string $workDir;

    public function __construct(private readonly DocumentConverter $converter, private readonly CliRunner $cli) {}

    /**
     * @return list<string> path file yang dibuat
     */
    public function build(string $outDir): array
    {
        File::ensureDirectoryExists($outDir);
        $this->workDir = $outDir.DIRECTORY_SEPARATOR.'_gambar';
        File::ensureDirectoryExists($this->workDir);

        $files = [];
        $files[] = $a = $this->docx($outDir.'/dummy-lengkap-heading.docx', 'heading', DummyReportData::complete(), 'Aplikasi Portal Pelanggan');
        $files[] = $b = $this->docx($outDir.'/dummy-bermasalah-tabel.docx', 'tabel', DummyReportData::problematic(), 'Aplikasi Helpdesk dan API');
        $files[] = $this->rename($this->converter->convert($a, 'pdf', $outDir), $outDir.'/dummy-lengkap-heading.pdf');
        $files[] = $this->rename($this->converter->convert($b, 'pdf', $outDir), $outDir.'/dummy-bermasalah-tabel.pdf');
        $files[] = $this->rename($this->converter->convert($a, 'doc', $outDir), $outDir.'/dummy-lengkap-heading.doc');
        $files[] = $this->docx($outDir.'/dummy-bermasalah-tabel-revisi.docx', 'tabel', DummyReportData::revised(), 'Aplikasi Helpdesk dan API');

        $short = $this->docx($this->workDir.'/scan-sumber.docx', 'heading', array_slice(DummyReportData::complete(), 0, 2), 'Aplikasi Portal Pelanggan (Scan)');
        $files[] = $this->scannedPdf($short, $outDir.'/dummy-scan.pdf');

        File::deleteDirectory($this->workDir);

        return $files;
    }

    /** @param list<array<string, mixed>> $findings */
    private function docx(string $path, string $layout, array $findings, string $project): string
    {
        $word = new PhpWord;
        $word->getSettings()->setThemeFontLang(new Language('id-ID'));
        $word->setDefaultFontName('Calibri');
        $word->setDefaultFontSize(11);
        $word->addTitleStyle(1, ['size' => 16, 'bold' => true]);
        $word->addTitleStyle(2, ['size' => 13, 'bold' => true]);
        $word->addTitleStyle(3, ['size' => 11, 'bold' => true]);

        $s = $word->addSection();
        $s->addFooter()->addText('DATA DUMMY - dokumen pengujian, seluruh isi fiktif.', ['size' => 8]);
        $s->addText('LAPORAN PENETRATION TESTING (DATA DUMMY)', ['size' => 18, 'bold' => true]);
        $s->addText($project.' - '.DummyReportData::COMPANY, ['size' => 12]);
        $s->addText('Dokumen ini adalah data dummy untuk pengujian sistem validasi laporan. Seluruh nama perusahaan, domain, alamat IP, akun, dan data di dalamnya fiktif.', ['italic' => true]);

        $s->addTitle('1. Ringkasan Eksekutif', 1);
        $s->addText('Pengujian dilakukan terhadap aplikasi web dan API milik '.DummyReportData::COMPANY.'. Ditemukan '.count($findings).' finding dengan tingkat risiko beragam.');
        $s->addTitle('2. Ruang Lingkup', 1);
        $s->addText('Target pengujian: https://portal.dummy-corp.test, https://helpdesk.dummy-corp.test, dan https://api.dummy-corp.test/v1.');
        $s->addTitle('3. Hasil Temuan', 1);

        foreach ($findings as $i => $f) {
            $layout === 'heading' ? $this->headingFinding($s, $i + 1, $f) : $this->tableFinding($s, $i + 1, $f);
        }

        $s->addTitle('4. Kesimpulan', 1);
        $s->addText('Seluruh finding perlu ditindaklanjuti sesuai prioritas risiko. Dokumen ini adalah DATA DUMMY.');

        IOFactory::createWriter($word, 'Word2007')->save($path);

        return $path;
    }

    private function headingFinding(Section $s, int $no, array $f): void
    {
        $s->addTitle("3.{$no} {$f['title']}", 2);
        $s->addTitle(self::LABELS['description'], 3);
        $s->addText($f['description']);
        $s->addTitle(self::LABELS['cvss'], 3);
        $table = $s->addTable(['borderSize' => 6, 'borderColor' => '999999', 'cellMargin' => 60]);
        foreach ([['Skor', $f['cvss']['score'].' ('.$f['cvss']['severity'].')'], ['Vector', $f['cvss']['vector']]] as [$k, $v]) {
            $table->addRow();
            $table->addCell(2500)->addText($k, ['bold' => true]);
            $table->addCell(6500)->addText($v);
        }
        $s->addTitle(self::LABELS['resources'], 3);
        foreach ($this->resourceLines($f) as $line) {
            $s->addText($line);
        }
        $s->addTitle(self::LABELS['standards'], 3);
        foreach ($f['standards'] as $std) {
            $s->addListItem($std);
        }
        $s->addTitle(self::LABELS['recommendation'], 3);
        $s->addText($f['recommendation']);
        $s->addTitle(self::LABELS['evidence'], 3);
        $s->addText($f['evidence']);
        if ($f['evidence_lines']) {
            $s->addImage($this->evidenceImage($f['evidence_lines'], "f{$no}"), ['width' => 430]);
            $s->addText("Gambar {$no}. Bukti {$f['title']}", ['italic' => true, 'size' => 9]);
        }
        if ($f['risk'] !== null) {
            $s->addTitle(self::LABELS['risk'], 3);
            $s->addText($f['risk']);
        }
    }

    private function tableFinding(Section $s, int $no, array $f): void
    {
        $s->addTitle("Finding {$no}", 2);
        $table = $s->addTable(['borderSize' => 6, 'borderColor' => '999999', 'cellMargin' => 80]);
        $row = function (string $label, callable|string $content) use ($table) {
            $table->addRow();
            $table->addCell(2600, ['bgColor' => 'EEEEEE'])->addText($label, ['bold' => true]);
            $cell = $table->addCell(6400);
            is_callable($content) ? $content($cell) : $cell->addText($content);
        };
        $row(self::LABELS['title'], $f['title']);
        $row(self::LABELS['description'], $f['description']);
        $row(self::LABELS['cvss'], $f['cvss']['score'].' ('.$f['cvss']['severity'].') '.$f['cvss']['vector']);
        $row(self::LABELS['resources'], function ($cell) use ($f) {
            foreach ($this->resourceLines($f) as $line) {
                $cell->addText($line);
            }
        });
        $row(self::LABELS['standards'], function ($cell) use ($f) {
            foreach ($f['standards'] as $std) {
                $cell->addText($std);
            }
        });
        $row(self::LABELS['recommendation'], $f['recommendation']);
        $row(self::LABELS['evidence'], function ($cell) use ($f, $no) {
            $cell->addText($f['evidence']);
            if ($f['evidence_lines']) {
                $cell->addImage($this->evidenceImage($f['evidence_lines'], "t{$no}"), ['width' => 300]);
            }
        });
        if ($f['risk'] !== null) {
            $row(self::LABELS['risk'], $f['risk']);
        }
        $s->addTextBreak();
    }

    /** @return list<string> */
    private function resourceLines(array $f): array
    {
        return array_values(array_filter([
            'Jenis Aset: '.$f['asset_type'],
            'Base URL: '.$f['base_url'],
            $f['endpoint'] ? 'Endpoint: '.$f['endpoint'] : null,
        ]));
    }

    /** Gambar bukti berupa tangkapan layar teks HTTP palsu (dapat dibaca OCR). */
    private function evidenceImage(array $lines, string $name): string
    {
        $font = collect(['C:/Windows/Fonts/consola.ttf', 'C:/Windows/Fonts/cour.ttf', '/usr/share/fonts/truetype/dejavu/DejaVuSansMono.ttf'])
            ->first(fn ($f) => is_file($f));
        $size = 15;
        $lineHeight = 26;
        $width = 1100;
        $height = 60 + $lineHeight * (count($lines) + 1);

        $img = imagecreatetruecolor($width, $height);
        $bg = imagecolorallocate($img, 255, 255, 255);
        $fg = imagecolorallocate($img, 20, 20, 20);
        $bar = imagecolorallocate($img, 220, 224, 230);
        imagefilledrectangle($img, 0, 0, $width, $height, $bg);
        imagefilledrectangle($img, 0, 0, $width, 34, $bar);
        $title = 'Burp Suite (DATA DUMMY) - Repeater';
        $font ? imagettftext($img, 12, 0, 14, 23, $fg, $font, $title) : imagestring($img, 4, 14, 10, $title, $fg);

        foreach ($lines as $i => $line) {
            $y = 70 + $i * $lineHeight;
            $font ? imagettftext($img, $size, 0, 20, $y, $fg, $font, $line) : imagestring($img, 5, 20, $y - 14, $line, $fg);
        }

        $path = $this->workDir.DIRECTORY_SEPARATOR."bukti-{$name}.png";
        imagepng($img, $path);
        imagedestroy($img);

        return $path;
    }

    /** PDF tanpa lapisan teks: setiap halaman berupa gambar (simulasi hasil scan, DOC-05). */
    private function scannedPdf(string $docx, string $target): string
    {
        $pdf = $this->converter->convert($docx, 'pdf', $this->workDir);
        $prefix = $this->workDir.DIRECTORY_SEPARATOR.'hal';
        $this->cli->run('pdftoppm', ['-r', '150', '-png', $pdf, $prefix]);
        $pages = glob($prefix.'*.png') ?: [];
        sort($pages);

        $word = new PhpWord;
        $section = $word->addSection(['marginTop' => 0, 'marginBottom' => 0, 'marginLeft' => 0, 'marginRight' => 0]);
        foreach ($pages as $i => $page) {
            if ($i > 0) {
                $section->addPageBreak();
            }
            $section->addImage($page, ['width' => 595, 'height' => 841]);
        }
        $imagesDocx = $this->workDir.DIRECTORY_SEPARATOR.'scan-gambar.docx';
        IOFactory::createWriter($word, 'Word2007')->save($imagesDocx);

        return $this->rename($this->converter->convert($imagesDocx, 'pdf', $this->workDir), $target);
    }

    private function rename(string $from, string $to): string
    {
        if (realpath($from) !== realpath($to)) {
            File::move($from, $to);
        }

        return $to;
    }
}
