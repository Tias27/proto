<?php

namespace Tests\Support;

use App\Models\TemplateProfile;
use App\Services\Documents\ToolChecker;
use App\Services\Dummy\DummyReportBuilder;
use App\Services\Extraction\TemplateConfig;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\SkippedWithMessageException;

/**
 * Laporan dummy hasil `reports:dummy`, dibuat sekali lalu disimpan di storage/framework/testing (tidak di-commit).
 * Tes yang memakainya dilewati bila alat CLI (LibreOffice, Poppler, Tesseract) belum terpasang.
 */
trait DummyFixtures
{
    private static ?string $fixtureDir = null;

    protected function dummyFile(string $name): string
    {
        $missing = array_values(array_filter(array_keys(ToolChecker::TOOLS), fn ($tool) => ! app(ToolChecker::class)->available($tool)));
        if ($missing) {
            throw new SkippedWithMessageException('Alat CLI belum tersedia: '.implode(', ', $missing));
        }
        $dir = storage_path('framework/testing/dummy-fixtures');
        if (! is_file($dir.'/'.$name)) {
            app(DummyReportBuilder::class)->build($dir);
        }

        return $dir.'/'.$name;
    }

    protected function dummyUpload(string $name): UploadedFile
    {
        $path = $this->dummyFile($name);
        $mime = match (pathinfo($name, PATHINFO_EXTENSION)) {
            'pdf' => 'application/pdf',
            'doc' => 'application/msword',
            default => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        };

        return new UploadedFile($path, $name, $mime, null, true);
    }

    protected function activeTemplate(): TemplateProfile
    {
        return TemplateProfile::create(['name' => 'Format Finding Dummy', 'version' => 1, 'config' => TemplateConfig::dummyDefault(),
            'is_active' => true, 'is_dummy' => true]);
    }
}
