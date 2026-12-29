<?php

namespace Tests\Unit;

use App\Services\Sanitization\ImageRedactor;
use App\Services\Sanitization\SensitiveDetector;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// FR-SAN-01, DESIGN 16.4 langkah 1: pola sensitif. Data di bawah fiktif.
class SensitiveDetectorTest extends TestCase
{
    private function mark(string $text, bool $ocr = false, array $words = []): string
    {
        $out = $text;
        foreach (array_reverse((new SensitiveDetector($words, []))->find($text, $ocr)) as $hit) {
            $out = substr_replace($out, '['.$hit['type'].']', $hit['start'], $hit['length']);
        }

        return $out;
    }

    /** @return array<string, array{string, string}> */
    public static function samples(): array
    {
        return [
            'host header' => ['Host: portal.dummy-corp.test', 'Host: [DOMAIN]'],
            'url hanya hostname' => ['https://api.dummy-corp.test/v1/users?id=1', 'https://[DOMAIN]/v1/users?id=1'],
            'semua hostname termasuk publik' => ['Lihat https://owasp.org/Top10/', 'Lihat https://[DOMAIN]/Top10/'],
            'kata sandi di form' => ["username=admin'--&password=bebas", "username=admin'--&password=[SECRET]"],
            'kata sandi teks' => ['Kata sandi: Rahasia123', 'Kata sandi: [SECRET]'],
            'jwt di cookie' => ['Set-Cookie: session=eyJhbGciOiJIUzI1NiJ9.ZHVtbXk.c2lnbmF0dXJl', 'Set-Cookie: session=[JWT]'],
            'bearer' => ['Authorization: Bearer abcdef1234567890xyz', 'Authorization: Bearer [SECRET]'],
            'email json' => ['{"email":"pelanggan.b@dummy-corp.test"}', '{"email":"[EMAIL]"}'],
            'ipv4 dengan port' => ['Connection refused (10.20.30.40:3306)', 'Connection refused ([IP]:3306)'],
            'ipv6' => ['dari fe80::1 dan 2001:db8::8a2e:370:7334', 'dari [IP] dan [IP]'],
            'kredensial url' => ['https://user:p4ss@10.0.0.5:8443/admin', 'https://[SECRET]@[IP]:8443/admin'],
            'kunci aws' => ['api_key=AKIAIOSFODNN7EXAMPLE', 'api_key=[KEY]'],
            'kunci privat' => ["-----BEGIN RSA PRIVATE KEY-----\nMIIBOg==\n-----END RSA PRIVATE KEY-----", '[KEY]'],
            'bukan data sensitif' => ['OWASP A03:2021, CWE-89, CVSS 9.8 AV:N/AC:L, Apache 2.4.49, Node.js, ASP.NET, login.php, 10:20:30',
                'OWASP A03:2021, CWE-89, CVSS 9.8 AV:N/AC:L, Apache 2.4.49, Node.js, ASP.NET, login.php, 10:20:30'],
            'ekspresi kode' => ['<script>alert(document.cookie)</script> window.location', '<script>alert(document.cookie)</script> window.location'],
            'path file' => ['#0 /var/www/app/src/Database.php(112)', '#0 /var/www/app/src/Database.php(112)'],
            'token tidak dideteksi ulang' => ['password=[[SECRET_01]] Cookie: s=[[JWT_01]] Host: [[DOMAIN_01]]', 'password=[[SECRET_01]] Cookie: s=[[JWT_01]] Host: [[DOMAIN_01]]'],
        ];
    }

    #[DataProvider('samples')]
    public function test_detects_sensitive_values(string $text, string $expected): void
    {
        $this->assertSame($expected, $this->mark($text));
    }

    public function test_ocr_mode_tolerates_misread_separators(): void
    {
        $this->assertSame('password-[SECRET] session-[JWT]', $this->mark('password-bebas session-eyJhbGci0iJIUzI1NiJ9.ZHVtbXk.c21nbmFedxJ1', true));
        $this->assertSame('password-bebas', $this->mark('password-bebas'));
    }

    public function test_configured_words_and_allowlist(): void
    {
        $this->assertSame('Klien [WORD] (cabang [WORD])', $this->mark('Klien PT Contoh Dummy Sejahtera (cabang Contoh Dummy)', false, ['Contoh Dummy', 'PT Contoh Dummy Sejahtera']));
        $allowed = new SensitiveDetector([], ['owasp.org']);
        $this->assertSame([], $allowed->find('https://cheatsheetseries.owasp.org/x dan owasp.org'));
    }

    public function test_redaction_boxes_cover_only_sensitive_words(): void
    {
        $words = [
            ['t' => 'Host:', 'x' => 10, 'y' => 10, 'w' => 40, 'h' => 12, 'c' => 95],
            ['t' => 'portal.dummy-corp.test', 'x' => 60, 'y' => 11, 'w' => 180, 'h' => 12, 'c' => 95],
            ['t' => 'POST', 'x' => 10, 'y' => 40, 'w' => 30, 'h' => 12, 'c' => 95],
            ['t' => '/auth/login', 'x' => 50, 'y' => 40, 'w' => 90, 'h' => 12, 'c' => 95],
            ['t' => 'password=bebas', 'x' => 10, 'y' => 70, 'w' => 140, 'h' => 12, 'c' => 95],
        ];
        $boxes = (new ImageRedactor(new SensitiveDetector([], [])))->boxes($words);

        $this->assertCount(2, $boxes);
        $this->assertContains([60, 11, 240, 23], $boxes);
        // Hanya bagian nilai pada "password=bebas" (plus satu karakter cadangan) yang ditutup.
        $partial = collect($boxes)->first(fn ($b) => $b[1] === 70);
        $this->assertGreaterThanOrEqual(90, $partial[0]);
        $this->assertSame(150, $partial[2]);
    }
}
