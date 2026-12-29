<?php

namespace App\Services\Documents;

use Symfony\Component\Process\Process;
use Throwable;

/** DOC-13: verifikasi keberadaan LibreOffice, Poppler, Tesseract, dan ekstensi PHP. */
class ToolChecker
{
    public const TOOLS = [
        'pdftotext' => ['Poppler pdftotext', ['-v']],
        'pdfimages' => ['Poppler pdfimages', ['-v']],
        'pdftoppm' => ['Poppler pdftoppm', ['-v']],
        'pdfinfo' => ['Poppler pdfinfo', ['-v']],
        'pdftohtml' => ['Poppler pdftohtml', ['-v']],
        'tesseract' => ['Tesseract OCR', ['--version']],
        'soffice' => ['LibreOffice', ['--version']],
    ];

    public const EXTENSIONS = ['fileinfo', 'zip', 'xml', 'gd', 'pdo_mysql', 'mbstring', 'openssl'];

    /** @return array<string, array{label: string, ok: bool, version: ?string}> */
    public function status(bool $fresh = false): array
    {
        // Disimpan di file agar tidak menjalankan proses CLI pada setiap request (berlaku 1 jam).
        $file = storage_path('framework/tools-status.json');
        if (! $fresh && is_file($file) && filemtime($file) > time() - 3600) {
            $cached = json_decode((string) file_get_contents($file), true);
            if (is_array($cached) && ($cached['fingerprint'] ?? null) === $this->fingerprint()) {
                return $cached['status'];
            }
        }
        $status = $this->probe();
        file_put_contents($file, json_encode(['fingerprint' => $this->fingerprint(), 'checked_at' => now()->toIso8601String(), 'status' => $status]));

        return $status;
    }

    private function fingerprint(): string
    {
        return md5(json_encode([config('documents.tools'), config('documents.tessdata_prefix')]));
    }

    public function available(string $tool): bool
    {
        return $this->status()[$tool]['ok'] ?? false;
    }

    /** @return array<string, array{label: string, ok: bool, version: ?string}> */
    private function probe(): array
    {
        $result = [];
        foreach (self::TOOLS as $key => [$label, $args]) {
            $result[$key] = ['label' => $label, 'ok' => false, 'version' => null];
            try {
                $process = new Process([config("documents.tools.$key"), ...$args]);
                $process->setTimeout(60);
                if ($key === 'tesseract' && config('documents.tessdata_prefix')) {
                    $process->setEnv(['TESSDATA_PREFIX' => config('documents.tessdata_prefix')]);
                }
                $process->run();
                $out = trim($process->getOutput()."\n".$process->getErrorOutput());
                if ($process->isSuccessful() || preg_match('/version\s+[\d.]+/i', $out)) {
                    $result[$key]['ok'] = true;
                    preg_match('/(\d+\.\d+(?:\.\d+)*)/', $out, $m);
                    $result[$key]['version'] = $m[1] ?? null;
                }
            } catch (Throwable) {
                // alat tidak ditemukan: ok tetap false (ERR-04)
            }
        }
        if ($result['tesseract']['ok']) {
            $langs = $this->tesseractLanguages();
            $missing = array_diff(['ind', 'eng'], $langs);
            if ($missing) {
                $result['tesseract']['ok'] = false;
                $result['tesseract']['version'] .= ' (paket bahasa kurang: '.implode(', ', $missing).')';
            }
        }
        foreach (self::EXTENSIONS as $ext) {
            $result["ext:$ext"] = ['label' => "Ekstensi PHP $ext", 'ok' => extension_loaded($ext), 'version' => phpversion($ext) ?: null];
        }

        return $result;
    }

    /** @return list<string> */
    private function tesseractLanguages(): array
    {
        try {
            $p = new Process([config('documents.tools.tesseract'), '--list-langs']);
            $p->setTimeout(30);
            if (config('documents.tessdata_prefix')) {
                $p->setEnv(['TESSDATA_PREFIX' => config('documents.tessdata_prefix')]);
            }
            $p->run();
            $lines = preg_split('/\R/', trim($p->getOutput()));

            return array_values(array_filter(array_map('trim', array_slice($lines, 1))));
        } catch (Throwable) {
            return [];
        }
    }
}
