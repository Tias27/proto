<?php

namespace App\Services\Dummy;

/**
 * DATA DUMMY (SEC-16). Seluruh nama, domain, alamat IP, dan kredensial di file ini fiktif.
 * Domain memakai TLD .test (RFC 2606) dan IP privat. Dipakai untuk menguji ekstraksi dan validasi.
 *
 * Format finding mengikuti permintaan pengguna: Nama Finding, Deskripsi, CVSS Score,
 * Sumber Daya Terpengaruh (Base URL dan Endpoint untuk web/API), Standar (OWASP dan CWE), Rekomendasi,
 * Bukti Temuan, Risiko.
 *
 * Varian "bermasalah" sengaja memuat cacat (ditandai di `defects`) untuk menguji validasi tahap berikutnya.
 * Varian "revisi" adalah laporan bermasalah yang sama (5 finding, urutan sama) dengan seluruh cacat diperbaiki,
 * untuk diunggah sebagai revisi dan menguji perbandingan revisi (FR-REV-02).
 */
class DummyReportData
{
    public const COMPANY = 'PT Contoh Dummy Sejahtera (FIKTIF)';

    /** @return list<array<string, mixed>> */
    public static function complete(): array
    {
        return [
            [
                'title' => 'SQL Injection pada Parameter username di Endpoint Login',
                'description' => 'Parameter username pada form login tidak divalidasi dan langsung digabungkan ke dalam query SQL. Penyerang tanpa autentikasi dapat menyisipkan payload SQL untuk melewati autentikasi dan membaca isi basis data.',
                'cvss' => ['score' => '9.8', 'severity' => 'Critical', 'vector' => 'CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H'],
                'asset_type' => 'Web Application',
                'base_url' => 'https://portal.dummy-corp.test',
                'endpoint' => 'POST /auth/login',
                'standards' => ['OWASP Top 10 2021: A03:2021 - Injection', 'CWE-89: Improper Neutralization of Special Elements used in an SQL Command'],
                'recommendation' => 'Gunakan parameterized query atau prepared statement untuk seluruh akses basis data, validasi input di sisi server, dan batasi hak akun basis data aplikasi.',
                'evidence' => 'Payload berikut berhasil melewati autentikasi dan mengembalikan sesi akun admin.',
                'evidence_lines' => ['POST /auth/login HTTP/1.1', 'Host: portal.dummy-corp.test', 'Content-Type: application/x-www-form-urlencoded', '', "username=admin'--&password=bebas", '', 'HTTP/1.1 302 Found', 'Location: /dashboard', 'Set-Cookie: session=eyJhbGciOiJIUzI1NiJ9.ZHVtbXk.c2lnbmF0dXJl'],
                'risk' => 'Penyerang dapat mengambil alih akun administrator, membaca seluruh data pelanggan, dan mengubah atau menghapus data pada basis data.',
            ],
            [
                'title' => 'Reflected Cross-Site Scripting pada Parameter q di Halaman Pencarian',
                'description' => 'Nilai parameter q pada halaman pencarian ditampilkan kembali ke halaman tanpa encoding HTML. Penyerang dapat membuat tautan berisi skrip yang dijalankan di browser korban saat tautan dibuka.',
                'cvss' => ['score' => '6.1', 'severity' => 'Medium', 'vector' => 'CVSS:3.1/AV:N/AC:L/PR:N/UI:R/S:C/C:L/I:L/A:N'],
                'asset_type' => 'Web Application',
                'base_url' => 'https://portal.dummy-corp.test',
                'endpoint' => 'GET /search?q=',
                'standards' => ['OWASP Top 10 2021: A03:2021 - Injection', 'CWE-79: Improper Neutralization of Input During Web Page Generation (Cross-site Scripting)'],
                'recommendation' => 'Lakukan output encoding sesuai konteks HTML untuk setiap data dari pengguna dan terapkan Content-Security-Policy yang membatasi eksekusi skrip inline.',
                'evidence' => 'Skrip pada parameter q tampil tanpa encoding pada respons halaman.',
                'evidence_lines' => ['GET /search?q=<script>alert(document.domain)</script> HTTP/1.1', 'Host: portal.dummy-corp.test', '', 'HTTP/1.1 200 OK', 'Content-Type: text/html', '', '<p>Hasil pencarian untuk: <script>alert(document.domain)</script></p>'],
                'risk' => 'Penyerang dapat mencuri sesi pengguna, melakukan aksi atas nama korban, atau menampilkan konten palsu pada aplikasi.',
            ],
            [
                'title' => 'Insecure Direct Object Reference pada Endpoint Detail Invoice',
                'description' => 'Endpoint detail invoice hanya memeriksa apakah pengguna sudah login, tetapi tidak memeriksa kepemilikan invoice. Pengguna dapat membaca invoice milik pengguna lain dengan mengganti nilai id.',
                'cvss' => ['score' => '6.5', 'severity' => 'Medium', 'vector' => 'CVSS:3.1/AV:N/AC:L/PR:L/UI:N/S:U/C:H/I:N/A:N'],
                'asset_type' => 'API',
                'base_url' => 'https://api.dummy-corp.test/v1',
                'endpoint' => 'GET /invoices/{id}',
                'standards' => ['OWASP Top 10 2021: A01:2021 - Broken Access Control', 'CWE-639: Authorization Bypass Through User-Controlled Key'],
                'recommendation' => 'Periksa kepemilikan objek di sisi server pada setiap permintaan dan gunakan pengenal yang tidak mudah ditebak.',
                'evidence' => 'Akun uji A (id pelanggan 1001) berhasil membaca invoice milik pelanggan 1002.',
                'evidence_lines' => ['GET /v1/invoices/50231 HTTP/1.1', 'Host: api.dummy-corp.test', 'Authorization: Bearer eyJhbGciOiJIUzI1NiJ9.dXNlcjEwMDE.dGVzdA', '', 'HTTP/1.1 200 OK', '{"invoice_id":50231,"customer_id":1002,"email":"pelanggan.b@dummy-corp.test","total":1250000}'],
                'risk' => 'Data keuangan dan data pribadi seluruh pelanggan dapat dibaca oleh pengguna terautentikasi mana pun.',
            ],
            [
                'title' => 'Informasi Sensitif pada Pesan Error Endpoint Profil Pengguna',
                'description' => 'Saat menerima input yang tidak valid, endpoint profil mengembalikan stack trace lengkap berisi path server, versi framework, dan alamat IP internal basis data.',
                'cvss' => ['score' => '5.3', 'severity' => 'Medium', 'vector' => 'CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:L/I:N/A:N'],
                'asset_type' => 'API',
                'base_url' => 'https://api.dummy-corp.test/v1',
                'endpoint' => 'GET /users/profile?id=abc',
                'standards' => ['OWASP Top 10 2021: A05:2021 - Security Misconfiguration', 'CWE-209: Generation of Error Message Containing Sensitive Information'],
                'recommendation' => 'Nonaktifkan mode debug di production, tampilkan pesan error umum, dan simpan detail error hanya di log internal.',
                'evidence' => 'Respons error memuat stack trace dan alamat basis data internal.',
                'evidence_lines' => ['GET /v1/users/profile?id=abc HTTP/1.1', 'Host: api.dummy-corp.test', '', 'HTTP/1.1 500 Internal Server Error', 'SQLSTATE[HY000] [2002] Connection refused (10.20.30.40:3306)', '#0 /var/www/dummy-api/vendor/framework/src/Database.php(112)'],
                'risk' => 'Penyerang memperoleh informasi arsitektur internal yang mempermudah serangan lanjutan terhadap server dan basis data.',
            ],
            [
                'title' => 'Header Keamanan HTTP Tidak Dikonfigurasi pada Aplikasi Portal',
                'description' => 'Respons aplikasi portal tidak menyertakan header Content-Security-Policy, X-Frame-Options, dan Strict-Transport-Security, sehingga perlindungan bawaan browser tidak aktif.',
                'cvss' => ['score' => '3.1', 'severity' => 'Low', 'vector' => 'CVSS:3.1/AV:N/AC:H/PR:N/UI:R/S:U/C:L/I:N/A:N'],
                'asset_type' => 'Web Application',
                'base_url' => 'https://portal.dummy-corp.test',
                'endpoint' => 'GET /',
                'standards' => ['OWASP Top 10 2021: A05:2021 - Security Misconfiguration', 'CWE-693: Protection Mechanism Failure'],
                'recommendation' => 'Tambahkan header Content-Security-Policy, X-Frame-Options: DENY, dan Strict-Transport-Security pada konfigurasi web server.',
                'evidence' => 'Header respons halaman utama tidak memuat header keamanan.',
                'evidence_lines' => ['GET / HTTP/1.1', 'Host: portal.dummy-corp.test', '', 'HTTP/1.1 200 OK', 'Server: nginx', 'Content-Type: text/html; charset=UTF-8', 'Set-Cookie: session=abc123; path=/'],
                'risk' => 'Aplikasi lebih rentan terhadap clickjacking, downgrade protokol, dan dampak serangan XSS menjadi lebih besar.',
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    public static function problematic(): array
    {
        return [
            [
                'title' => 'Temuan Keamanan',
                'defects' => ['NAME_TOO_GENERIC', 'CVSS_SCORE_MISMATCH'],
                'description' => 'Ada celah pada aplikasi.',
                'cvss' => ['score' => '9.8', 'severity' => 'Critical', 'vector' => 'CVSS:3.1/AV:N/AC:L/PR:L/UI:N/S:U/C:H/I:N/A:N'],
                'asset_type' => 'API',
                'base_url' => 'https://api.dummy-corp.test/v1',
                'endpoint' => 'GET /orders/{id}',
                'standards' => ['OWASP Top 10 2021: A01:2021 - Broken Access Control', 'CWE-639: Authorization Bypass Through User-Controlled Key'],
                'recommendation' => 'Perbaiki aplikasi.',
                'evidence' => 'Data pesanan milik akun lain dapat dibaca.',
                'evidence_lines' => ['GET /v1/orders/7781 HTTP/1.1', 'Host: api.dummy-corp.test', '', 'HTTP/1.1 200 OK', '{"order_id":7781,"customer_id":2044}'],
                'risk' => 'Data pesanan pelanggan dapat bocor.',
            ],
            [
                'title' => 'Stored Cross-Site Scripting pada Kolom Komentar Tiket',
                'defects' => ['FIELD_MISSING:risk'],
                'description' => 'Isi kolom komentar tiket disimpan tanpa sanitasi dan ditampilkan kepada petugas helpdesk tanpa encoding HTML.',
                'cvss' => ['score' => '5.4', 'severity' => 'Medium', 'vector' => 'CVSS:3.1/AV:N/AC:L/PR:L/UI:R/S:C/C:L/I:L/A:N'],
                'asset_type' => 'Web Application',
                'base_url' => 'https://helpdesk.dummy-corp.test',
                'endpoint' => 'POST /tickets/{id}/comments',
                'standards' => ['OWASP Top 10 2021: A03:2021 - Injection', 'CWE-79: Improper Neutralization of Input During Web Page Generation (Cross-site Scripting)'],
                'recommendation' => 'Sanitasi input komentar dan lakukan output encoding saat menampilkan komentar.',
                'evidence' => 'Skrip pada komentar dijalankan saat petugas membuka tiket.',
                'evidence_lines' => ['POST /tickets/88/comments HTTP/1.1', 'Host: helpdesk.dummy-corp.test', '', 'body=<img src=x onerror=alert(1)>', '', 'HTTP/1.1 201 Created'],
                'risk' => null,
            ],
            [
                'title' => 'Tidak Ada Penguncian Akun Setelah Percobaan Login Gagal Berulang',
                'defects' => ['STD_FORMAT_INVALID', 'CWE_MISSING'],
                'description' => 'Endpoint login menerima percobaan kata sandi tanpa batas tanpa penguncian akun atau CAPTCHA, sehingga serangan brute force dapat dilakukan.',
                'cvss' => ['score' => '7.5', 'severity' => 'High', 'vector' => 'CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:N/A:N'],
                'asset_type' => 'Web Application',
                'base_url' => 'https://portal.dummy-corp.test',
                'endpoint' => 'POST /auth/login',
                'standards' => ['OWASP A7'],
                'recommendation' => 'Terapkan pembatasan percobaan login, penguncian akun sementara, dan autentikasi multi-faktor.',
                'evidence' => '500 percobaan login berturut-turut tidak diblokir.',
                'evidence_lines' => ['Request 1..500: POST /auth/login', 'Response: HTTP/1.1 401 Unauthorized (tanpa blokir)', 'Request 501: password=Rahasia123', 'Response: HTTP/1.1 302 Found'],
                'risk' => 'Akun pengguna dengan kata sandi lemah dapat diambil alih melalui brute force.',
            ],
            [
                'title' => 'Tidak Ada Pembatasan Permintaan pada Endpoint Kirim Ulang OTP',
                'defects' => ['EV_NO_IMAGE'],
                'description' => 'Endpoint kirim ulang OTP dapat dipanggil berulang kali tanpa batas sehingga dapat menghabiskan kuota SMS dan mengganggu pengguna.',
                'cvss' => ['score' => '5.3', 'severity' => 'Medium', 'vector' => 'CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:N/I:N/A:L'],
                'asset_type' => 'API',
                'base_url' => 'https://api.dummy-corp.test/v1',
                'endpoint' => 'POST /otp/resend',
                'standards' => ['OWASP API Security Top 10 2023: API4:2023 - Unrestricted Resource Consumption', 'CWE-770: Allocation of Resources Without Limits or Throttling'],
                'recommendation' => 'Terapkan rate limiting per nomor telepon dan per alamat IP pada endpoint OTP.',
                'evidence' => 'Lihat lampiran.',
                'evidence_lines' => null,
                'risk' => 'Biaya SMS meningkat dan pengguna dapat menerima pesan OTP berulang yang mengganggu.',
            ],
            [
                'title' => 'Open Redirect pada Parameter next di Halaman Logout',
                'defects' => ['SEVERITY_BAND_MISMATCH', 'FIELD_MISSING:endpoint'],
                'description' => 'Parameter next pada halaman logout menerima URL eksternal mana pun dan mengalihkan pengguna tanpa validasi.',
                'cvss' => ['score' => '5.4', 'severity' => 'High', 'vector' => 'CVSS:3.1/AV:N/AC:L/PR:N/UI:R/S:U/C:L/I:L/A:N'],
                'asset_type' => 'Web Application',
                'base_url' => 'https://portal.dummy-corp.test',
                'endpoint' => null,
                'standards' => ['OWASP Top 10 2021: A01:2021 - Broken Access Control', 'CWE-601: URL Redirection to Untrusted Site (Open Redirect)'],
                'recommendation' => 'Batasi tujuan redirect pada daftar URL internal yang diizinkan.',
                'evidence' => 'Pengguna dialihkan ke domain luar setelah logout.',
                'evidence_lines' => ['GET /logout?next=https://phishing.attacker.test HTTP/1.1', '', 'HTTP/1.1 302 Found', 'Location: https://phishing.attacker.test'],
                'risk' => 'Penyerang dapat memanfaatkan domain resmi untuk mengarahkan korban ke halaman phishing.',
            ],
        ];
    }

    /**
     * Perbaikan dari problematic(): finding dan urutannya sama, setiap cacat di `defects` sudah diperbaiki.
     *
     * @return list<array<string, mixed>>
     */
    public static function revised(): array
    {
        return [
            [
                'title' => 'Insecure Direct Object Reference pada Endpoint Detail Pesanan',
                'description' => 'Endpoint detail pesanan hanya memeriksa apakah pengguna sudah login, tetapi tidak memeriksa apakah pesanan tersebut milik pengguna yang meminta. Pengguna terautentikasi dapat membaca pesanan milik pelanggan lain dengan mengganti nilai id pada URL.',
                'cvss' => ['score' => '6.5', 'severity' => 'Medium', 'vector' => 'CVSS:3.1/AV:N/AC:L/PR:L/UI:N/S:U/C:H/I:N/A:N'],
                'asset_type' => 'API',
                'base_url' => 'https://api.dummy-corp.test/v1',
                'endpoint' => 'GET /orders/{id}',
                'standards' => ['OWASP Top 10 2021: A01:2021 - Broken Access Control', 'CWE-639: Authorization Bypass Through User-Controlled Key'],
                'recommendation' => 'Periksa kepemilikan pesanan di sisi server pada setiap permintaan dengan mencocokkan customer_id pesanan dengan pengguna dari token sesi, lalu kembalikan 404 bila tidak cocok.',
                'evidence' => 'Akun uji A (id pelanggan 2043) berhasil membaca pesanan 7781 milik pelanggan 2044 dengan mengganti nilai id pada URL.',
                'evidence_lines' => ['GET /v1/orders/7781 HTTP/1.1', 'Host: api.dummy-corp.test', 'Authorization: Bearer eyJhbGciOiJIUzI1NiJ9.dXNlcjIwNDM.dGVzdA', '', 'HTTP/1.1 200 OK', '{"order_id":7781,"customer_id":2044,"alamat":"Jl. Fiktif No. 1"}'],
                'risk' => 'Data pesanan dan alamat seluruh pelanggan dapat dibaca oleh pengguna terautentikasi mana pun, sehingga terjadi kebocoran data pribadi.',
            ],
            [
                'title' => 'Stored Cross-Site Scripting pada Kolom Komentar Tiket',
                'description' => 'Isi kolom komentar tiket disimpan tanpa sanitasi dan ditampilkan kepada petugas helpdesk tanpa encoding HTML. Skrip yang disisipkan pelapor tiket dijalankan di browser petugas setiap kali tiket dibuka.',
                'cvss' => ['score' => '5.4', 'severity' => 'Medium', 'vector' => 'CVSS:3.1/AV:N/AC:L/PR:L/UI:R/S:C/C:L/I:L/A:N'],
                'asset_type' => 'Web Application',
                'base_url' => 'https://helpdesk.dummy-corp.test',
                'endpoint' => 'POST /tickets/{id}/comments',
                'standards' => ['OWASP Top 10 2021: A03:2021 - Injection', 'CWE-79: Improper Neutralization of Input During Web Page Generation (Cross-site Scripting)'],
                'recommendation' => 'Sanitasi input komentar di sisi server, lakukan output encoding sesuai konteks HTML saat menampilkan komentar, dan terapkan Content-Security-Policy yang membatasi skrip inline.',
                'evidence' => 'Komentar berisi payload img onerror tersimpan, lalu skrip dijalankan saat petugas membuka tiket 88.',
                'evidence_lines' => ['POST /tickets/88/comments HTTP/1.1', 'Host: helpdesk.dummy-corp.test', '', 'body=<img src=x onerror=alert(1)>', '', 'HTTP/1.1 201 Created', '', 'GET /tickets/88 (akun petugas) -> alert(1) dijalankan'],
                'risk' => 'Penyerang dapat mencuri sesi petugas helpdesk dan melakukan aksi atas nama petugas, termasuk membaca seluruh tiket pelanggan.',
            ],
            [
                'title' => 'Tidak Ada Penguncian Akun Setelah Percobaan Login Gagal Berulang',
                'description' => 'Endpoint login menerima percobaan kata sandi tanpa batas tanpa penguncian akun atau CAPTCHA, sehingga serangan brute force dapat dilakukan.',
                'cvss' => ['score' => '7.5', 'severity' => 'High', 'vector' => 'CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:N/A:N'],
                'asset_type' => 'Web Application',
                'base_url' => 'https://portal.dummy-corp.test',
                'endpoint' => 'POST /auth/login',
                'standards' => ['OWASP Top 10 2021: A07:2021 - Identification and Authentication Failures', 'CWE-307: Improper Restriction of Excessive Authentication Attempts'],
                'recommendation' => 'Terapkan pembatasan percobaan login, penguncian akun sementara, dan autentikasi multi-faktor.',
                'evidence' => '500 percobaan login berturut-turut tidak diblokir dan percobaan ke-501 berhasil masuk.',
                'evidence_lines' => ['Request 1..500: POST /auth/login', 'Response: HTTP/1.1 401 Unauthorized (tanpa blokir)', 'Request 501: password=Rahasia123', 'Response: HTTP/1.1 302 Found'],
                'risk' => 'Akun pengguna dengan kata sandi lemah dapat diambil alih melalui brute force.',
            ],
            [
                'title' => 'Tidak Ada Pembatasan Permintaan pada Endpoint Kirim Ulang OTP',
                'description' => 'Endpoint kirim ulang OTP dapat dipanggil berulang kali tanpa batas sehingga dapat menghabiskan kuota SMS dan mengganggu pengguna.',
                'cvss' => ['score' => '5.3', 'severity' => 'Medium', 'vector' => 'CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:N/I:N/A:L'],
                'asset_type' => 'API',
                'base_url' => 'https://api.dummy-corp.test/v1',
                'endpoint' => 'POST /otp/resend',
                'standards' => ['OWASP API Security Top 10 2023: API4:2023 - Unrestricted Resource Consumption', 'CWE-770: Allocation of Resources Without Limits or Throttling'],
                'recommendation' => 'Terapkan rate limiting per nomor telepon dan per alamat IP pada endpoint OTP.',
                'evidence' => '100 permintaan kirim ulang OTP dalam satu menit ke nomor uji seluruhnya diterima dengan status 200.',
                'evidence_lines' => ['POST /v1/otp/resend HTTP/1.1', 'Host: api.dummy-corp.test', '{"phone":"+62800000000"}', '', 'Request 1..100 dalam 60 detik', 'Response: HTTP/1.1 200 OK {"sent":true} (tanpa batas)'],
                'risk' => 'Biaya SMS meningkat dan pengguna dapat menerima pesan OTP berulang yang mengganggu.',
            ],
            [
                'title' => 'Open Redirect pada Parameter next di Halaman Logout',
                'description' => 'Parameter next pada halaman logout menerima URL eksternal mana pun dan mengalihkan pengguna tanpa validasi.',
                'cvss' => ['score' => '5.4', 'severity' => 'Medium', 'vector' => 'CVSS:3.1/AV:N/AC:L/PR:N/UI:R/S:U/C:L/I:L/A:N'],
                'asset_type' => 'Web Application',
                'base_url' => 'https://portal.dummy-corp.test',
                'endpoint' => 'GET /logout?next=',
                'standards' => ['OWASP Top 10 2021: A01:2021 - Broken Access Control', 'CWE-601: URL Redirection to Untrusted Site (Open Redirect)'],
                'recommendation' => 'Batasi tujuan redirect pada daftar URL internal yang diizinkan.',
                'evidence' => 'Pengguna dialihkan ke domain luar setelah logout.',
                'evidence_lines' => ['GET /logout?next=https://phishing.attacker.test HTTP/1.1', '', 'HTTP/1.1 302 Found', 'Location: https://phishing.attacker.test'],
                'risk' => 'Penyerang dapat memanfaatkan domain resmi untuk mengarahkan korban ke halaman phishing.',
            ],
        ];
    }
}
