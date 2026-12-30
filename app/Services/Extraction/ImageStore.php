<?php

namespace App\Services\Extraction;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * DOC-09 / DESIGN 5.5: gambar langsung ditulis ke storage privat; yang disimpan hanya referensinya.
 * Semua kunci yang ditulis dicatat agar dapat dihapus bila ekstraksi gagal.
 */
class ImageStore
{
    public const OCR_MIME = ['image/png', 'image/jpeg', 'image/gif', 'image/bmp', 'image/tiff', 'image/webp'];

    /** @var list<string> */
    private array $written = [];

    /** @param int|string $scope ID revisi, atau nama folder sementara untuk ekstraksi KB */
    public function __construct(private readonly int|string $scope) {}

    /**
     * Simpan isi gambar. Isi langsung dilepas dari memori oleh pemanggil.
     *
     * @return array{storage_key: string, mime: string, width: ?int, height: ?int, size: int}
     */
    public function put(string $bytes, ?string $hintExt = null): array
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: 'application/octet-stream';
        $ext = match ($mime) {
            'image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif', 'image/bmp', 'image/x-ms-bmp' => 'bmp',
            'image/tiff' => 'tif', 'image/webp' => 'webp', 'image/x-emf', 'image/emf' => 'emf', 'image/x-wmf', 'image/wmf' => 'wmf',
            default => preg_replace('/[^a-z0-9]/', '', strtolower((string) $hintExt)) ?: 'bin',
        };
        $size = @getimagesizefromstring($bytes) ?: null;

        $key = "images/{$this->scope}/".Str::uuid().".{$ext}";
        Storage::disk(config('documents.disk'))->put($key, $bytes);
        $this->written[] = $key;

        return ['storage_key' => $key, 'mime' => $mime, 'width' => $size[0] ?? null, 'height' => $size[1] ?? null, 'size' => strlen($bytes)];
    }

    public function putFile(string $path, ?string $hintExt = null): array
    {
        $bytes = (string) file_get_contents($path);
        $result = $this->put($bytes, $hintExt);
        unset($bytes);

        return $result;
    }

    public function absolutePath(string $key): string
    {
        return Storage::disk(config('documents.disk'))->path($key);
    }

    public static function ocrable(string $mime): bool
    {
        return in_array($mime, self::OCR_MIME, true);
    }

    public function discard(): void
    {
        Storage::disk(config('documents.disk'))->delete($this->written);
        $this->written = [];
    }
}
