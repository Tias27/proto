<?php

namespace App\Services\Extraction;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/** Folder kerja sementara di storage privat. Selalu dihapus setelah dipakai. */
class TempDir
{
    public readonly string $path;

    public function __construct()
    {
        $this->path = storage_path('app/private/tmp/'.Str::uuid());
        File::ensureDirectoryExists($this->path);
    }

    public function file(string $name): string
    {
        return $this->path.DIRECTORY_SEPARATOR.$name;
    }

    public function cleanup(): void
    {
        File::deleteDirectory($this->path);
    }
}
