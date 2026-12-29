<?php

namespace App\Services\Sanitization;

/**
 * DESIGN 16.4 langkah 1: menemukan nilai sensitif dalam teks.
 * Jenis: kunci privat, JWT, kunci API, kredensial (kata sandi, token, cookie, Authorization), email, IP, hostname,
 * dan daftar kata dari konfigurasi. Hasil berupa rentang (offset byte) yang tidak saling tumpang tindih.
 *
 * Mode `ocr` lebih longgar karena OCR sering membaca "=" sebagai "-" (mis. "password-bebas").
 * Pola tidak menjamin cakupan penuh (DESIGN 16.4): pemeriksaan manusia tetap diperlukan.
 */
class SensitiveDetector
{
    /** Ekstensi file yang juga berupa TLD: "login.php" bukan hostname. */
    private const FILE_EXTENSIONS = ['php', 'html', 'htm', 'js', 'mjs', 'json', 'xml', 'txt', 'asp', 'aspx', 'jsp', 'css', 'png', 'jpg',
        'jpeg', 'gif', 'svg', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'log', 'conf', 'cfg', 'ini', 'yml', 'yaml', 'sql', 'bak', 'old', 'tmp',
        'exe', 'dll', 'bat', 'ps1', 'py', 'rb', 'java', 'class', 'jar', 'war', 'ts', 'md', 'csv', 'env', 'lock', 'map', 'gz', 'tar', 'rar',
        'zip', 'sh', 'go', 'rs', 'cs', 'vue', 'twig', 'tpl', 'inc', 'pem', 'crt', 'key', 'cer'];

    /** Nama parameter yang nilainya dianggap rahasia. */
    private const SECRET_KEYS = 'password|passwd|passwort|pwd|pass|kata\s?sandi|sandi|secret|client[_-]?secret|api[_-]?key|apikey|'
        .'access[_-]?key|secret[_-]?key|private[_-]?key|access[_-]?token|refresh[_-]?token|id[_-]?token|auth[_-]?token|token|'
        .'session(?:[_-]?id)?|sessid|phpsessid|jsessionid|asp\.net_sessionid|sid|otp|pin';

    /** @var list<string> */
    private array $words;

    /** @var list<string> */
    private array $allow;

    public function __construct(?array $words = null, ?array $domainAllowlist = null)
    {
        $words ??= (array) config('sanitization.words', []);
        // Frasa panjang dicocokkan lebih dulu.
        usort($words, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        $this->words = array_values(array_filter($words, fn ($w) => is_string($w) && mb_strlen(trim($w)) >= 2));
        $this->allow = array_merge(
            $domainAllowlist ?? (array) config('sanitization.domain_allowlist', []),
            (array) config('sanitization.non_host_terms', []),
        );
    }

    /**
     * @return list<array{start: int, length: int, type: string, value: string}>
     */
    public function find(string $text, bool $ocr = false): array
    {
        if ($text === '') {
            return [];
        }
        $sep = $ocr ? '\s*[:=\-\~]\s*' : '\s*[:=]\s*';
        $candidates = [];
        $add = function (string $type, int $priority, string $regex, int|string $group = 0, ?\Closure $accept = null) use ($text, &$candidates) {
            if (! preg_match_all($regex, $text, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                return;
            }
            foreach ($all as $m) {
                if (! isset($m[$group]) || $m[$group][1] < 0 || $m[$group][0] === '') {
                    continue;
                }
                [$value, $offset] = $m[$group];
                // Nilai yang sudah memuat token tidak dideteksi ulang.
                if (preg_match('~\[\[[A-Z]+_\d+\]\]~', $value) || ($accept && ! $accept($value, $m))) {
                    continue;
                }
                $candidates[] = ['start' => $offset, 'length' => strlen($value), 'type' => $type, 'value' => $value, 'priority' => $priority];
            }
        };

        // 1. Blok kunci privat.
        $add('KEY', 1, '~-----BEGIN [A-Z0-9 ]*PRIVATE KEY-----.*?(?:-----END [A-Z0-9 ]*PRIVATE KEY-----|\z)~s');
        // 2. JWT (tiga bagian base64url, diawali header JSON "eyJ").
        $add('JWT', 2, '~eyJ[A-Za-z0-9_\-]{4,}\.[A-Za-z0-9_\-]{3,}\.[A-Za-z0-9_\-]{3,}~');
        // 3. Kunci API dengan format dikenal.
        $add('KEY', 3, '~(?<![A-Za-z0-9])(?:AKIA|ASIA)[0-9A-Z]{16}(?![A-Za-z0-9])~');
        $add('KEY', 3, '~(?<![A-Za-z0-9])(?:gh[pousr]_[A-Za-z0-9]{30,}|github_pat_[A-Za-z0-9_]{30,}|xox[abprs]-[A-Za-z0-9-]{10,}|AIza[0-9A-Za-z_\-]{35}|sk-[A-Za-z0-9_\-]{20,}|glpat-[A-Za-z0-9_\-]{20})~');
        // 4. Header Authorization dan kredensial di URL.
        $add('SECRET', 4, '~\b(?:Bearer|Basic|Token|Digest)\s+([A-Za-z0-9._\~+/=\-]{8,})~i', 1);
        $add('SECRET', 4, '~[a-z][a-z0-9+.\-]*://([^/\s:@]+:[^/\s@]+)@~i', 1);
        // 5. Pasangan nama=nilai untuk parameter rahasia (form, query, JSON, header, teks "Password: ...").
        $add('SECRET', 5, '~(?<![A-Za-z0-9_])["\']?(?:'.self::SECRET_KEYS.')["\']?'.$sep.'["\']?([^\s"\'&;,<>(){}\[\]]{2,})~iu', 1);
        // 6. Nilai Cookie dan Set-Cookie.
        $cookieSep = $ocr ? '[=\-]' : '=';
        $add('SECRET', 6, '~(?:^|\n)\s*(?:Set-)?Cookie'.$sep.'(?:[^=;\s]+?'.$cookieSep.')?([^;\s]{4,})~i', 1);
        // 7. Email.
        $add('EMAIL', 7, '~[A-Za-z0-9._%+\-]+@[A-Za-z0-9](?:[A-Za-z0-9\-]{0,61}[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9\-]{0,61}[A-Za-z0-9])?)+~');
        // 8. IPv4 dan IPv6.
        $add('IP', 8, '~(?<![\d.])(?:(?:25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d)\.){3}(?:25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d)(?![\d]|\.\d)~');
        $add('IP', 8, '~(?<![0-9A-Fa-f:])(?:[0-9A-Fa-f]{0,4}:){2,7}[0-9A-Fa-f]{0,4}(?![0-9A-Fa-f:])~', 0,
            fn ($v) => substr_count($v, ':') >= 2 && filter_var(trim($v, '[]'), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false && preg_match('~[0-9A-Fa-f]~', $v));
        // 9. Hostname di URL dan hostname berdiri sendiri (keputusan: semua hostname).
        $isHost = fn (string $v) => $this->isHostname($v);
        $add('DOMAIN', 9, '~[a-z][a-z0-9+.\-]*://(?:[^/\s@]+@)?([A-Za-z0-9](?:[A-Za-z0-9\-]*[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9\-]*[A-Za-z0-9])?)+)~i', 1,
            fn ($v) => ! filter_var($v, FILTER_VALIDATE_IP) && $isHost($v));
        $add('DOMAIN', 10, '~(?<![A-Za-z0-9_\-./\\\\@])((?:[A-Za-z0-9](?:[A-Za-z0-9\-]{0,61}[A-Za-z0-9])?\.)+[A-Za-z]{2,24})(?![A-Za-z0-9_\-]|\.[A-Za-z0-9])~', 1, $isHost);
        // 10. Daftar kata dari konfigurasi.
        foreach ($this->words as $word) {
            $add('WORD', 11, '~(?<![\pL\pN])'.preg_quote($word, '~').'(?![\pL\pN])~iu');
        }

        return $this->resolve($candidates);
    }

    /** Apakah teks berisi data sensitif yang belum menjadi token (pemeriksaan kelengkapan, BR-14). */
    public function hasSensitive(string $text, bool $ocr = false): bool
    {
        return $this->find($text, $ocr) !== [];
    }

    private function isHostname(string $value): bool
    {
        $host = strtolower(rtrim($value, '.'));
        $tld = substr(strrchr($host, '.') ?: '', 1);
        if ($tld === '' || ! preg_match('~^[a-z]{2,24}$~', $tld) || in_array($tld, self::FILE_EXTENSIONS, true)) {
            return false;
        }
        $first = strstr($host, '.', true);
        if (substr_count($host, '.') === 1 && in_array($first, (array) config('sanitization.non_host_prefixes', []), true)) {
            return false;
        }
        foreach ($this->allow as $allowed) {
            if ($allowed !== '' && ($host === $allowed || str_ends_with($host, '.'.$allowed))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Pilih rentang yang tidak tumpang tindih: prioritas lebih tinggi lalu rentang lebih panjang menang.
     *
     * @param  list<array{start: int, length: int, type: string, value: string, priority: int}>  $candidates
     * @return list<array{start: int, length: int, type: string, value: string}>
     */
    private function resolve(array $candidates): array
    {
        usort($candidates, fn ($a, $b) => [$a['priority'], -$a['length'], $a['start']] <=> [$b['priority'], -$b['length'], $b['start']]);
        $taken = [];
        foreach ($candidates as $c) {
            $end = $c['start'] + $c['length'];
            foreach ($taken as $t) {
                if ($c['start'] < $t['start'] + $t['length'] && $t['start'] < $end) {
                    continue 2;
                }
            }
            unset($c['priority']);
            $taken[] = $c;
        }
        usort($taken, fn ($a, $b) => $a['start'] <=> $b['start']);

        return $taken;
    }
}
