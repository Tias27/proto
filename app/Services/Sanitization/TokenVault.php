<?php

namespace App\Services\Sanitization;

use App\Models\ReportRevision;
use App\Models\SanitizationMap;

/**
 * DESIGN 16.4 langkah 2, FR-SAN-01, FR-SAN-03: nilai sensitif diganti token seperti [[IP_01]].
 * Token konsisten dalam satu laporan, termasuk antar revisi, sehingga perbandingan revisi tetap bermakna.
 * Nilai asli hanya tersimpan terenkripsi (cast `encrypted`); pencarian memakai HMAC, bukan nilai asli.
 */
class TokenVault
{
    public const TOKEN_PATTERN = '~\[\[([A-Z]+)_(\d{2,})\]\]~';

    /** @var array<string, string> hash => token */
    private array $byHash = [];

    /** @var array<string, string> token => nilai asli (hanya di memori proses) */
    private array $values = [];

    /** @var array<string, int> */
    private array $counters = [];

    /** @var array<string, array{token: string, value: string, type: string, hash: string}> */
    private array $pending = [];

    /** @var array<string, true> token yang sudah tercatat untuk revisi ini */
    private array $ownTokens = [];

    public function __construct(private readonly ReportRevision $revision)
    {
        $maps = SanitizationMap::query()
            ->whereIn('revision_id', ReportRevision::where('report_id', $revision->report_id)->select('id'))
            ->orderBy('id')->get();
        foreach ($maps as $map) {
            $this->byHash[$map->value_hash] ??= $map->token;
            $this->values[$map->token] ??= $map->value_encrypted;
            if ($map->revision_id === $revision->id) {
                $this->ownTokens[$map->token] = true;
            }
            if (preg_match(self::TOKEN_PATTERN, $map->token, $m)) {
                $this->counters[$m[1]] = max($this->counters[$m[1]] ?? 0, (int) $m[2]);
            }
        }
    }

    public function token(string $type, string $value): string
    {
        $hash = self::hash($type, $value);
        $token = $this->byHash[$hash] ?? null;
        if ($token === null) {
            $this->counters[$type] = ($this->counters[$type] ?? 0) + 1;
            $token = sprintf('[[%s_%02d]]', $type, $this->counters[$type]);
            $this->byHash[$hash] = $token;
            $this->values[$token] = $value;
        }
        if (! isset($this->ownTokens[$token])) {
            $this->pending[$token] = ['token' => $token, 'value' => $this->values[$token], 'type' => $type, 'hash' => $hash];
        }

        return $token;
    }

    /** Simpan pemetaan baru untuk revisi ini. Dipanggil di dalam transaksi pemanggil. */
    public function persist(): int
    {
        foreach ($this->pending as $row) {
            SanitizationMap::create([
                'revision_id' => $this->revision->id, 'token' => $row['token'], 'value_encrypted' => $row['value'],
                'value_hash' => $row['hash'], 'data_type' => $row['type'],
            ]);
            $this->ownTokens[$row['token']] = true;
        }
        $count = count($this->pending);
        $this->pending = [];

        return $count;
    }

    /** FR-SAN-01: kembalikan token ke nilai asli, hanya di sisi aplikasi (mis. saat menampilkan hasil AI). */
    public function restore(string $text): string
    {
        return preg_replace_callback(self::TOKEN_PATTERN, fn ($m) => $this->values[$m[0]] ?? $m[0], $text) ?? $text;
    }

    /** @return array<string, int> jumlah token unik per jenis untuk revisi ini (tanpa nilai) */
    public function stats(): array
    {
        $stats = [];
        foreach (array_keys($this->ownTokens + $this->pending) as $token) {
            preg_match(self::TOKEN_PATTERN, $token, $m);
            $stats[$m[1]] = ($stats[$m[1]] ?? 0) + 1;
        }
        ksort($stats);

        return $stats;
    }

    public static function hash(string $type, string $value): string
    {
        $normalized = in_array($type, ['DOMAIN', 'EMAIL', 'WORD'], true) ? mb_strtolower($value) : $value;

        return hash_hmac('sha256', $type.'|'.$normalized, (string) config('app.key'));
    }
}
