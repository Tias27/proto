<?php

namespace App\Services\Extraction;

use App\Services\Documents\ToolChecker;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * DOC-09: setiap proses CLI dijalankan dengan batas waktu, karena Windows tidak mendukung timeout job lewat pcntl.
 * Argumen dikirim sebagai array (tanpa shell), sehingga path file tidak dapat menyisipkan perintah.
 */
class CliRunner
{
    public function __construct(private readonly ToolChecker $tools) {}

    /**
     * @param  list<string>  $args
     * @return array{stdout: string, stderr: string, exit: int}
     *
     * @throws ExtractionFailed
     */
    public function run(string $tool, array $args, ?int $timeout = null, ?string $cwd = null, bool $allowFailure = false): array
    {
        if (! $this->tools->available($tool)) {
            throw ExtractionFailed::toolMissing("Alat {$tool} tidak tersedia.");
        }

        $process = new Process([config("documents.tools.$tool"), ...$args], $cwd);
        $process->setTimeout($timeout ?? config('documents.process_timeout'));
        if ($tool === 'tesseract' && config('documents.tessdata_prefix')) {
            $process->setEnv(['TESSDATA_PREFIX' => config('documents.tessdata_prefix'), 'OMP_THREAD_LIMIT' => '1']);
        }

        try {
            $process->run();
        } catch (ProcessTimedOutException) {
            throw ExtractionFailed::tooLarge("{$tool} melewati batas waktu.");
        } catch (Throwable $e) {
            throw ExtractionFailed::toolMissing("{$tool} gagal dijalankan: ".$e->getMessage());
        }

        $result = ['stdout' => $process->getOutput(), 'stderr' => $process->getErrorOutput(), 'exit' => (int) $process->getExitCode()];
        if (! $allowFailure && $result['exit'] !== 0) {
            throw ExtractionFailed::unreadable("{$tool} keluar dengan kode {$result['exit']}: ".mb_substr(trim($result['stderr']), 0, 300));
        }

        return $result;
    }
}
