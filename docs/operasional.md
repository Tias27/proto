# Panduan Operasional DevQC

Dokumen ini untuk orang yang menjalankan DevQC, baik di laptop pengembang (Laragon) maupun di server kantor. Isinya: proses yang harus terus berjalan, pengaturan di `.env`, dan perintah perawatan.

## 1. Proses yang harus berjalan

Selain web server, DevQC butuh dua proses latar belakang. Tanpa keduanya, sebagian fitur diam tanpa pesan error.

| Proses | Perintah | Akibat bila tidak berjalan |
|---|---|---|
| Worker antrean | `php artisan queue:work` | Laporan yang diunggah tertahan di status "Sedang diproses". Ekstraksi dan validasi AI tidak pernah dimulai. |
| Scheduler | Lokal: `php artisan schedule:work`. Server: `php artisan schedule:run` tiap menit lewat cron atau Task Scheduler Windows. | Penghapusan file sesuai masa simpan tidak berjalan. |

Di server, worker antrean sebaiknya dijalankan oleh pengelola proses (misalnya NSSM di Windows atau Supervisor di Linux), supaya otomatis hidup lagi setelah restart.

## 2. Masa simpan data (FR-RET-01, FR-RET-02)

Durasi diatur per kategori dalam hari. Sampai perusahaan menetapkannya (PRD T-05), semua durasi **belum ditetapkan** dan tidak ada file yang dihapus.

| Kategori | Variabel `.env` | Nilai saat ini | Yang dihapus |
|---|---|---|---|
| File laporan | `RETENTION_REPORT_FILES_DAYS` | Belum ditetapkan | File asli yang diunggah dan hasil konversi PDF. |
| Gambar hasil ekstraksi | `RETENTION_IMAGES_DAYS` | Belum ditetapkan | Gambar bukti, versi asli dan versi sensor. |
| Hasil validasi | `RETENTION_RESULTS_DAYS` | Belum ditetapkan | Tidak ada. Hasil validasi akan disimpan atau dianonimkan, tetapi pilihannya belum diputuskan (FR-RET-02). |

Nilai di tabel `settings` dengan kunci `retention.<nama>` (misalnya `retention.report_files_days`) menimpa nilai `.env`.

Cara kerja penghapusan:
- Berjalan setiap hari pukul 02.00 lewat scheduler (`routes/console.php`).
- Revisi yang masih diproses dilewati.
- Metadata laporan, revisi, dan finding tetap disimpan. Hanya filenya yang dihapus, lalu baris file ditandai `purged_at`.
- Setiap penghapusan tercatat di Log Aktivitas: `retention.file_purged` per file laporan, dan `retention.images_purged` per revisi untuk gambar.
- Penghapusan tidak dapat dibatalkan, dan tidak ada tombol penghapusan di aplikasi.
- Di aplikasi, gambar yang sudah dihapus tampil sebagai "sudah dihapus sesuai masa simpan", dan tombol unduh file asli disembunyikan.

Perintah manual:

```
php artisan retention:purge --dry-run   # hanya menghitung yang akan dihapus
php artisan retention:purge             # menghapus
```

## 3. Tahap reviewer (PRD 16.4)

| Variabel | Nilai | Arti |
|---|---|---|
| `REVIEW_ENABLED` | `false` (default) | Fokus pentester. Laporan tanpa perbaikan besar langsung "Lolos pemeriksaan". Akun reviewer tidak dapat dipakai. |
| `REVIEW_ENABLED` | `true` | Alur review PRD 16 berlaku penuh. |

Setelah beralih dari `true` ke `false`, jalankan `php artisan reports:approve-pending`. Perintah ini menyatakan laporan yang tertinggal di "Menunggu review" sebagai lolos pemeriksaan.

## 4. Login lewat IP terdaftar (fitur demo)

`IP_LOGIN_ENABLED=true` dan `IP_LOGIN_RULES="<IP/CIDR>=<email>;..."`. Fitur ini selalu mati di production, hanya berlaku untuk akun aktif, dan setiap login dicatat sebagai `auth.login_ip`.

Siapa pun yang memakai komputer atau jaringan yang terdaftar bisa ikut masuk. Jangan aktifkan di luar demo.

## 5. Identitas aplikasi

`APP_NAME` (nama sistem, saat ini DevQC) dan `APP_COMPANY` (nama perusahaan) tampil di halaman login dan sidebar. Setelah mengubahnya, jalankan `php artisan config:clear`.
