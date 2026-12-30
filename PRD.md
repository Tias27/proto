# PRD: Sistem Validasi Otomatis Laporan Penetration Testing

| Item | Nilai |
|---|---|
| Versi dokumen | 0.1 (draft untuk konfirmasi) |
| Tanggal | 2026-12-29 |
| Status | Draft. Aturan yang bergantung pada standar perusahaan ditandai TBD (lihat Lampiran A) |
| Dokumen pasangan | `DESIGN.md` (arsitektur teknis dan UI/UX) |

**Konvensi.** ID kebutuhan memakai prefiks tetap: `FR` (fungsional), `NFR` (non-fungsional), `BR` (aturan bisnis), `AIV` (validasi AI), `RAG` (retrieval dan knowledge base), `DOC` (pemrosesan dokumen), `CLS` (klasifikasi), `SEC` (keamanan), `ERR` (penanganan error), `US` (user story), `AC` (kriteria penerimaan), `G` (tujuan). Item berstatus **TBD** harus dikonfirmasi sebelum fase pengembangan terkait dimulai. Item berstatus **A-xx** adalah asumsi kerja. Angka yang tidak diberi sumber (misalnya batas ukuran file) adalah **usulan awal**, bukan keputusan.

---

## 1. Product Overview

Sistem Validasi Laporan Pentest adalah aplikasi web internal yang memeriksa laporan penetration testing sebelum laporan diteruskan kepada PM/Reviewer. Sistem membaca dokumen berformat PDF, DOC, dan DOCX, mengekstrak teks, tabel, dan gambar bukti, lalu meminta AI memeriksa setiap finding terhadap standar perusahaan.

Standar perusahaan disimpan dalam knowledge base. Sistem memakai pendekatan RAG (Retrieval-Augmented Generation): untuk setiap finding, sistem mengambil potongan standar yang relevan dan mengirimkannya bersama isi finding ke AI. Dengan cara ini, AI memeriksa finding berdasarkan dokumen standar, bukan berdasarkan pengetahuan umumnya.

Hasil pemeriksaan berupa klasifikasi **PASS**, **MINOR ISSUES**, atau **MAJOR ISSUES** per finding, serta status keseluruhan laporan. Aplikasi ini adalah alat bantu validasi. Keputusan akhir tetap berada pada PM/Reviewer.

---

## 2. Background & Problem Statement

### 2.1 Latar Belakang

Perusahaan menyediakan layanan penetration testing. Setiap laporan harus memenuhi standar perusahaan, mencakup nama finding, deskripsi, tingkat keparahan (severity), penilaian CVSS, referensi standar, dan bukti pengujian berupa screenshot.

Saat ini tim pemeriksa memeriksa setiap laporan secara manual. Proses ini membutuhkan ketelitian dan waktu.

### 2.2 Masalah

| ID | Masalah | Dampak |
|---|---|---|
| P-01 | Pemeriksaan mekanis (format CVSS, kelengkapan field, kecocokan severity dengan skor) memakan waktu reviewer. | Waktu review tersita untuk hal yang bisa dicek otomatis. |
| P-02 | Pemeriksaan bukti screenshot sulit dilakukan secara konsisten. | Bukti tidak relevan atau tidak terbaca bisa lolos. |
| P-03 | Umpan balik kepada pentester datang terlambat dan tidak terstruktur. | Pentester mengulang kesalahan yang sama. |
| P-04 | Riwayat pengembalian laporan dan alasannya tidak terstruktur. | Sulit melacak perbaikan antar revisi. |

Baseline waktu pemeriksaan dan jumlah kesalahan yang lolos **belum tersedia (TBD)**. Angka baseline harus diukur sebelum target keberhasilan ditetapkan.

---

## 3. Product Goals

| ID | Tujuan | Indikator keberhasilan (target TBD) |
|---|---|---|
| G-01 | Mempercepat pemeriksaan awal laporan. | Waktu dari unggah sampai hasil validasi tersedia. Target usulan: di bawah 10 menit untuk laporan berukuran tipikal (TBD). |
| G-02 | Mengurangi kesalahan mekanis yang lolos ke reviewer. | Persentase kesalahan CVSS dan field wajib yang lolos ke reviewer. Baseline TBD. |
| G-03 | Menjaga konsistensi dengan standar perusahaan. | Persentase finding yang memiliki referensi knowledge base. |
| G-04 | Memberi umpan balik terstruktur kepada pentester. | Setiap finding MINOR atau MAJOR memiliki catatan perbaikan. |
| G-05 | Mempertahankan keterlibatan manusia dalam keputusan. | Setiap laporan yang selesai memiliki keputusan reviewer yang tercatat. |
| G-06 | Menjaga kerahasiaan dokumen pentest. | Tidak ada akses laporan lintas pengguna pada uji keamanan internal. |

**Non-goals:**
- Sistem tidak menggantikan reviewer.
- Sistem tidak menilai kualitas teknis temuan pentest secara mandiri.
- Sistem tidak mengubah skor CVSS secara otomatis.

---

## 4. Target Users

| Pengguna | Kebutuhan utama | Jumlah (tahap awal) |
|---|---|---|
| Pentester | Unggah laporan dengan cepat. Mengetahui bagian mana yang harus diperbaiki dan mengapa. Mengunggah revisi. | 2–3 akun sampling. Arsitektur tidak dibatasi jumlah akun. |
| PM/Reviewer | Antrean laporan yang sudah diteruskan. Melihat bukti dan hasil AI tanpa berpindah halaman. Memberi keputusan dan catatan. | TBD |
| Admin | Mengelola akun, role, knowledge base, aturan validasi, dan log aktivitas. | TBD (asumsi: 1–2 orang) |

Admin tidak melakukan persetujuan laporan (A-02). Pemisahan tugas ini mencegah satu akun mengatur aturan sekaligus menyetujui hasilnya.

---

## 5. User Roles & Permissions

Setiap pengguna memiliki tepat satu role (A-01).

| Kemampuan | Pentester | PM/Reviewer | Admin |
|---|---|---|---|
| Login dengan akun sendiri | Ya | Ya | Ya |
| Unggah laporan baru | Ya | Tidak | Tidak |
| Unggah revisi laporan | Milik sendiri, status RETURNED | Tidak | Tidak |
| Melihat daftar laporan | Milik sendiri | Laporan yang sudah diteruskan sistem (PENDING_REVIEW ke atas) dan laporan RETURNED karena AI | Semua |
| Melihat hasil validasi AI | Milik sendiri | Laporan yang diteruskan | Semua |
| Melihat catatan kekurangan | Milik sendiri | Laporan yang diteruskan | Semua |
| Klaim laporan untuk direview | Tidak | Ya | Tidak |
| Menambah catatan reviewer | Tidak | Ya (saat IN_REVIEW) | Tidak |
| Override klasifikasi finding | Tidak | Ya, dengan alasan wajib | Tidak |
| Setujui atau kembalikan laporan | Tidak | Ya | Tidak |
| Melihat riwayat validasi dan review | Milik sendiri | Laporan yang diperiksa | Semua |
| Kelola akun dan role | Tidak | Tidak | Ya |
| Kelola knowledge base | Tidak | Tidak | Ya |
| Kelola aturan validasi | Tidak | Tidak | Ya |
| Melihat log aktivitas | Tidak | Tidak | Ya |
| Menghapus dokumen sesuai retensi | Tidak | Tidak | Ya (proses terjadwal, TBD) |

**Catatan.** Reviewer dapat meninjau laporan yang dikembalikan AI, dengan override dan keputusan akhir (lihat BR-05 dan Q-03).

---

## 6. Scope & Out of Scope

### 6.1 In Scope

- Autentikasi berbasis akun dan RBAC tiga role.
- Unggah laporan PDF, DOC, dan DOCX, termasuk revisi.
- Ekstraksi teks, heading, tabel, gambar bukti, dan OCR bila diperlukan.
- Pemisahan laporan menjadi finding berdasarkan template profil.
- Knowledge base: unggah, chunking, embedding, dan versi.
- RAG untuk mengambil referensi standar per finding.
- Validasi AI per finding, pemeriksaan deterministik, dan pemeriksaan bukti.
- Klasifikasi PASS, MINOR, MAJOR, serta status laporan.
- Antrean reviewer, keputusan approve atau return, override dengan alasan.
- Riwayat revisi, riwayat validasi, dan audit log.
- Sensor data sensitif sebelum dikirim ke AI.
- Kebijakan retensi dan penghapusan dokumen.

### 6.2 Out of Scope (MVP)

- Mengubah skor CVSS atau isi laporan secara otomatis.
- Menyunting laporan di dalam aplikasi. Pentester memperbaiki di file asli lalu mengunggah ulang.
- Integrasi dengan scanner (misalnya keluaran Nessus) atau tool pentest lain.
- Integrasi ticketing (misalnya Jira) dan notifikasi email. Keduanya TBD untuk fase lanjutan.
- Single sign-on (SSO). Status: TBD.
- Tanda tangan elektronik dan pengiriman laporan ke klien.
- Aplikasi mobile native. Antarmuka web yang responsif sudah mencakup mobile.
- Multi-tenant untuk beberapa perusahaan.
- OCR tulisan tangan.

---

## 7. Functional Requirements

Setiap kebutuhan memiliki ID, deskripsi, prioritas, dan kriteria penerimaan. Prioritas memakai skala MoSCoW: **Must** (wajib di MVP), **Should** (diharapkan di MVP), **Could** (fase lanjutan).

### 7.1 Autentikasi (FR-AUT)

**FR-AUT-01 Login akun masing-masing**
- Deskripsi: pengguna masuk dengan email dan kata sandi. Akun tidak boleh dibagi antar orang.
- Prioritas: Must.
- Kriteria penerimaan:
  - Login berhasil hanya jika kredensial valid dan akun berstatus aktif.
  - Pesan gagal login tidak membedakan email yang tidak terdaftar dari kata sandi yang salah.
  - Percobaan login gagal dibatasi (usulan: 5 kali per menit per alamat).

**FR-AUT-02 Logout dan sesi idle**
- Deskripsi: pengguna dapat keluar. Sesi berakhir setelah tidak ada aktivitas.
- Prioritas: Must.
- Kriteria penerimaan:
  - Logout menghapus sesi di server.
  - Sesi idle berakhir setelah 30 menit (usulan, TBD).
  - Halaman yang membutuhkan login mengarahkan ke halaman login setelah sesi berakhir.

**FR-AUT-03 Reset kata sandi oleh Admin**
- Deskripsi: Admin dapat mengatur ulang kata sandi pengguna. Reset mandiri lewat email adalah TBD.
- Prioritas: Must.
- Kriteria penerimaan:
  - Kata sandi baru tidak pernah ditampilkan dalam bentuk teks biasa setelah disimpan.
  - Aksi reset tercatat di audit log (AUD-02).

### 7.2 Manajemen Pengguna (FR-USR)

**FR-USR-01 Kelola akun**
- Deskripsi: Admin membuat, mengubah, dan menonaktifkan akun.
- Prioritas: Must.
- Kriteria penerimaan:
  - Email bersifat unik.
  - Akun yang dinonaktifkan tidak bisa login, tetapi riwayat laporannya tetap ada.

**FR-USR-02 Penetapan role**
- Deskripsi: Admin menetapkan satu role per akun: pentester, reviewer, atau admin.
- Prioritas: Must.
- Kriteria penerimaan:
  - Perubahan role berlaku pada request berikutnya.
  - Admin tidak dapat menurunkan role akun miliknya sendiri jika itu akan menghapus seluruh akun admin aktif.

**FR-USR-03 Akun sampling pentester**
- Deskripsi: tahap uji awal memakai 2–3 akun pentester. Akun dibuat lewat seeder untuk lingkungan lokal, dan lewat Admin untuk lingkungan lain.
- Prioritas: Must.
- Kriteria penerimaan:
  - Jumlah akun tidak dibatasi di kode aplikasi.
  - Seeder tidak menyimpan kata sandi default di repositori untuk lingkungan production.

### 7.3 Unggah Laporan (FR-UPL)

**FR-UPL-01 Unggah laporan baru**
- Deskripsi: pentester mengunggah laporan dalam format PDF, DOC, atau DOCX.
- Prioritas: Must.
- Kriteria penerimaan:
  - Sistem menampilkan progres unggah.
  - Setelah unggah berhasil, laporan langsung masuk antrean pemrosesan dengan status QUEUED.

**FR-UPL-02 Validasi file unggah**
- Deskripsi: sistem memeriksa ekstensi, tipe konten sebenarnya, ukuran, dan struktur file. Detail ada di SEC-03.
- Prioritas: Must.
- Kriteria penerimaan:
  - File dengan ekstensi benar tetapi isi tidak sesuai ditolak.
  - File DOCX yang bukan arsip ZIP valid ditolak.
  - Ukuran melebihi batas ditolak sebelum file disimpan (batas usulan 50 MB, TBD).

**FR-UPL-03 Penyimpanan privat dan hash**
- Deskripsi: file disimpan di lokasi privat dan dihitung SHA-256-nya.
- Prioritas: Must.
- Kriteria penerimaan:
  - File tidak dapat diakses lewat URL publik.
  - Hash tersimpan dan dapat ditampilkan di halaman detail laporan.

**FR-UPL-04 Deteksi duplikat**
- Deskripsi: sistem memberi peringatan jika hash file sudah ada.
- Prioritas: Should.
- Kriteria penerimaan:
  - Peringatan menampilkan laporan yang sudah ada.
  - Pengguna tetap dapat melanjutkan unggah jika memang diperlukan.

**FR-UPL-05 Unggah revisi**
- Deskripsi: pentester mengunggah revisi untuk laporan miliknya yang berstatus RETURNED.
- Prioritas: Must.
- Kriteria penerimaan:
  - Revisi baru mendapat nomor revisi berikutnya dan terhubung ke revisi sebelumnya.
  - Revisi tidak dapat diunggah untuk laporan yang berstatus selain RETURNED.
  - Revisi sebelumnya tidak dapat diubah atau dihapus.

**FR-UPL-06 Metadata laporan**
- Deskripsi: setiap laporan memiliki metadata: nama proyek, klien (TBD: boleh anonim atau tidak), pengunggah, waktu unggah, dan nomor revisi.
- Prioritas: Must.
- Kriteria penerimaan:
  - Metadata wajib terisi sebelum unggah disimpan.
  - Metadata tidak berubah setelah revisi terbentuk, kecuali melalui catatan yang tercatat.

### 7.4 Ekstraksi Dokumen (FR-EXT)

**FR-EXT-01 Ekstraksi teks dan heading**
- Deskripsi: sistem mengekstrak teks dan struktur heading dari laporan.
- Prioritas: Must.
- Kriteria penerimaan:
  - Hasil ekstraksi menyimpan urutan heading dan paragraf.
  - Dokumen yang tidak dapat dibaca menghasilkan status gagal dengan pesan yang jelas (ERR-02).

**FR-EXT-02 Ekstraksi tabel**
- Deskripsi: tabel diekstrak menjadi struktur baris dan kolom.
- Prioritas: Must.
- Kriteria penerimaan:
  - Tabel yang berisi data CVSS (vector dan skor) dapat diambil dengan benar pada laporan contoh (TBD: diuji dengan 2–3 sampel).
  - Sel yang digabung (merged cell) ditandai, bukan diabaikan diam-diam.

**FR-EXT-03 Ekstraksi gambar dan keterkaitannya**
- Deskripsi: gambar bukti diekstrak dan dihubungkan ke finding, berdasarkan posisi (halaman untuk PDF, urutan paragraf untuk DOCX).
- Prioritas: Must.
- Kriteria penerimaan:
  - Setiap gambar memiliki halaman atau urutan asal.
  - Gambar yang tidak dapat dikaitkan dengan finding ditandai "tidak terkait" dan tidak dibuang.

**FR-EXT-04 OCR**
- Deskripsi: teks pada gambar atau halaman hasil scan dibaca dengan OCR dalam bahasa Indonesia dan Inggris.
- Prioritas: Must.
- Kriteria penerimaan:
  - Hasil OCR menyimpan skor kepercayaan per kata atau per blok.
  - Halaman tanpa teks yang bisa diekstrak diproses dengan OCR secara otomatis.

**FR-EXT-05 Dokumen besar**
- Deskripsi: sistem memproses dokumen besar tanpa menghabiskan memori atau melewati batas waktu.
- Prioritas: Must.
- Kriteria penerimaan:
  - Batas halaman usulan 300 halaman (TBD).
  - Pemrosesan berjalan di background job dan tidak memblokir request web.
  - Gambar diproses satu per satu dan dilepas dari memori setelah disimpan.

**FR-EXT-06 Output ekstraksi terstruktur**
- Deskripsi: hasil ekstraksi disimpan sebagai data terstruktur per revisi (section, finding candidate, tabel, gambar).
- Prioritas: Must.
- Kriteria penerimaan:
  - Struktur hasil ekstraksi dapat dibaca ulang tanpa memproses ulang dokumen.
  - Setiap revisi memiliki hasil ekstraksi sendiri.

**FR-EXT-07 Segmentasi finding berdasarkan template profil**
- Deskripsi: sistem memisahkan laporan menjadi finding berdasarkan template profil, misalnya pola heading tertentu. Profil template dikonfigurasi oleh Admin.
- Prioritas: Must.
- Kriteria penerimaan:
  - Jumlah finding yang terdeteksi tampil di halaman detail laporan.
  - Finding yang tidak cocok dengan template ditandai, dan laporan tidak diproses sebagai lengkap tanpa peringatan.
  - Profil template belum final dan bergantung pada 2–3 laporan contoh yang akan diberikan (TBD, lihat Q-01).

---

### 7.5 Knowledge Base (FR-KB)

**FR-KB-01 Unggah dokumen standar**
- Deskripsi: Admin mengunggah dokumen standar perusahaan dalam format PDF, DOCX, atau TXT.
- Prioritas: Must.
- Kriteria penerimaan:
  - Setiap dokumen memiliki judul, kategori, dan tanggal berlaku.
  - Dokumen mengikuti pemeriksaan file yang sama dengan UPL-02.

**FR-KB-02 Chunking dan embedding**
- Deskripsi: dokumen dipecah menjadi potongan (chunk) lalu setiap chunk dihitung embedding-nya. Detail teknis ada di RAG-01 sampai RAG-04.
- Prioritas: Must.
- Kriteria penerimaan:
  - Jumlah chunk dan status embedding tampil di halaman KB.
  - Kegagalan embedding untuk sebagian chunk tidak membuat dokumen tampak lengkap padahal tidak.

**FR-KB-03 Versi knowledge base**
- Deskripsi: setiap unggahan atau pembaruan membentuk versi KB baru. Hanya satu versi aktif per dokumen pada satu waktu.
- Prioritas: Must.
- Kriteria penerimaan:
  - Versi lama tetap tersimpan dan dapat dilihat.
  - Setiap hasil validasi menyimpan ID versi KB yang dipakai.

**FR-KB-04 Pembaruan tidak mengubah hasil lama**
- Deskripsi: mengganti versi KB tidak mengubah hasil validasi yang sudah selesai.
- Prioritas: Must.
- Kriteria penerimaan:
  - Hasil validasi lama tetap menunjuk versi KB yang dulu dipakai.
  - Laporan yang sedang diproses memakai versi KB yang aktif saat proses dimulai.

**FR-KB-05 Nonaktifkan dokumen**
- Deskripsi: Admin dapat menonaktifkan dokumen tanpa menghapusnya.
- Prioritas: Should.
- Kriteria penerimaan:
  - Chunk dari dokumen nonaktif tidak muncul pada retrieval baru.
  - Riwayat dokumen tetap tersedia di audit log.

### 7.6 Validasi AI (FR-VAL)

**FR-VAL-01 Pemeriksaan per finding**
- Deskripsi: setiap finding diperiksa terhadap lima kategori: nama, deskripsi, severity dan CVSS, standar atau referensi, dan bukti. Dasar kriteria ada di Bagian 12.
- Prioritas: Must.
- Kriteria penerimaan:
  - Setiap finding menghasilkan hasil untuk kelima kategori, meskipun hasilnya "tidak dapat ditentukan".
  - Hasil per kategori menyebutkan bagian yang sesuai dan yang tidak sesuai.

**FR-VAL-02 Retrieval standar per finding**
- Deskripsi: sebelum AI memeriksa finding, sistem mengambil referensi standar yang relevan dari KB aktif (RAG-05).
- Prioritas: Must.
- Kriteria penerimaan:
  - Setiap hasil validasi menampilkan referensi KB yang dikirim sebagai konteks.
  - Finding tanpa referensi relevan ditandai "referensi tidak ditemukan" dan dibawa ke reviewer.

**FR-VAL-03 Pemeriksaan bukti**
- Deskripsi: sistem memeriksa keberadaan dan kesesuaian bukti (Bagian 12.3).
- Prioritas: Must.
- Kriteria penerimaan:
  - Finding tanpa gambar tetapi menyebut bukti visual ditandai.
  - Gambar saja tidak pernah menjadi dasar status "terbukti".

**FR-VAL-04 Pemeriksaan deterministik**
- Deskripsi: pemeriksaan yang bisa dihitung dilakukan oleh kode aplikasi, bukan AI. Contoh: format vector CVSS, skor yang dihitung ulang dari vector, dan kecocokan severity dengan skor.
- Prioritas: Must.
- Kriteria penerimaan:
  - Hasil pemeriksaan deterministik selalu menang atas penilaian AI untuk item yang sama.
  - Skor CVSS yang berbeda dari hasil hitung ulang ditampilkan sebagai temuan, tidak diubah otomatis.

**FR-VAL-05 Output AI terstruktur dan tervalidasi**
- Deskripsi: AI mengembalikan hasil dalam format JSON yang sudah ditentukan. Respons yang tidak sesuai skema diproses ulang.
- Prioritas: Must.
- Kriteria penerimaan:
  - Respons yang gagal validasi skema diulang maksimal dua kali (usulan, TBD) sebelum ditandai gagal.
  - Teks bebas AI tidak pernah langsung menjadi status.

**FR-VAL-06 Penanda ketidakpastian**
- Deskripsi: setiap hasil dapat ditandai "perlu review manusia" bila bukti tidak cukup atau hasil AI tidak pasti.
- Prioritas: Must.
- Kriteria penerimaan:
  - Finding bertanda "perlu review manusia" tidak pernah berstatus PASS (BR-04).
  - Penanda tampil jelas di UI reviewer dan pentester.

**FR-VAL-07 Retry dan status gagal**
- Deskripsi: kegagalan layanan AI atau timeout diulang dengan jeda. Setelah batas retry, proses ditandai gagal.
- Prioritas: Must.
- Kriteria penerimaan:
  - Status gagal tidak diartikan sebagai PASS atau MAJOR.
  - Laporan gagal dapat diproses ulang oleh Admin (TBD: atau oleh pentester).

**FR-VAL-08 Riwayat run validasi**
- Deskripsi: setiap run menyimpan model, versi prompt, versi KB, waktu mulai dan selesai, serta jumlah token yang tersedia dari respons.
- Prioritas: Must.
- Kriteria penerimaan:
  - Run yang sama dapat dilacak dari hasil ke konfigurasi yang dipakai.
  - Run lama tidak berubah ketika konfigurasi berubah.

### 7.7 Klasifikasi dan Status Laporan (FR-CLS)

**FR-CLS-01 Klasifikasi per finding**
- Deskripsi: setiap finding mendapat PASS, MINOR, atau MAJOR berdasarkan aturan di Bagian 15.
- Prioritas: Must.
- Kriteria penerimaan:
  - Klasifikasi selalu disertai aturan yang memicunya.
  - Klasifikasi dapat dihitung ulang dari hasil mentah dengan aturan yang sama.

**FR-CLS-02 Status laporan dari aturan**
- Deskripsi: status keseluruhan laporan dihitung dari klasifikasi finding (BR-01 sampai BR-03).
- Prioritas: Must.
- Kriteria penerimaan:
  - Satu finding MAJOR membuat laporan RETURNED.
  - Laporan tanpa MAJOR tetapi dengan MINOR atau penanda review diteruskan ke PENDING_REVIEW.

**FR-CLS-03 Aturan validasi yang dapat diatur**
- Deskripsi: Admin dapat mengaktifkan, menonaktifkan, dan mengubah klasifikasi default setiap aturan.
- Prioritas: Must.
- Kriteria penerimaan:
  - Setiap perubahan aturan membentuk versi baru dan tercatat di audit log.
  - Run validasi memakai versi aturan yang aktif saat run dimulai.

**FR-CLS-04 Override klasifikasi oleh reviewer**
- Deskripsi: reviewer dapat mengubah klasifikasi finding dengan alasan wajib.
- Prioritas: Must.
- Kriteria penerimaan:
  - Override tanpa alasan ditolak.
  - Hasil AI asli tetap tersimpan dan tampil berdampingan dengan override.
  - Override tidak mengubah status laporan secara otomatis. Keputusan approve atau return tetap dilakukan reviewer.

### 7.8 Reviewer (FR-RVW)

**FR-RVW-01 Antrean reviewer**
- Deskripsi: reviewer melihat daftar laporan berstatus PENDING_REVIEW, IN_REVIEW, dan APPROVED, serta laporan yang dikembalikan reviewer.
- Prioritas: Must.
- Kriteria penerimaan:
  - Antrean dapat difilter berdasarkan status dan ada tidaknya penanda review manusia.
  - Laporan RETURNED karena AI tampil di antrean reviewer dengan penanda "Dikembalikan AI" (Q-03).

**FR-RVW-02 Detail review**
- Deskripsi: halaman detail menampilkan finding, bukti, hasil AI per kategori, referensi KB, dan catatan kekurangan.
- Prioritas: Must.
- Kriteria penerimaan:
  - Gambar bukti dapat diperbesar tanpa meninggalkan halaman.
  - Reviewer dapat membuka hasil AI dan teks finding dalam satu layar pada desktop.

**FR-RVW-03 Klaim laporan**
- Deskripsi: reviewer mengklaim laporan sebelum memeriksa. Laporan yang sedang diklaim tidak dapat diklaim orang lain.
- Prioritas: Must.
- Kriteria penerimaan:
  - Klaim mengubah status menjadi IN_REVIEW.
  - Reviewer dapat melepas klaim. Klaim yang tidak aktif selama batas waktu dilepas otomatis (TBD).

**FR-RVW-04 Catatan reviewer**
- Deskripsi: reviewer menambahkan catatan umum dan catatan per finding.
- Prioritas: Must.
- Kriteria penerimaan:
  - Catatan tercatat dengan penulis dan waktu.
  - Catatan tidak dapat dihapus, hanya dapat ditambah.

**FR-RVW-05 Setujui laporan**
- Deskripsi: reviewer menyetujui laporan yang sudah diklaim.
- Prioritas: Must.
- Kriteria penerimaan:
  - Status menjadi APPROVED dan keputusan tercatat.
  - Laporan APPROVED tidak dapat diubah kembali oleh reviewer.

**FR-RVW-06 Kembalikan laporan**
- Deskripsi: reviewer mengembalikan laporan kepada pentester dengan alasan.
- Prioritas: Must.
- Kriteria penerimaan:
  - Pengembalian tanpa alasan ditolak.
  - Status menjadi RETURNED dengan sumber reviewer, dan pentester dapat melihat alasannya.

**FR-RVW-07 Riwayat review**
- Deskripsi: reviewer melihat riwayat validasi dan keputusan untuk laporan yang pernah diperiksanya.
- Prioritas: Should.
- Kriteria penerimaan:
  - Riwayat menampilkan klaim, catatan, override, dan keputusan dalam urutan waktu.

### 7.9 Pentester (FR-PTR)

**FR-PTR-01 Dashboard pribadi**
- Deskripsi: pentester melihat laporan miliknya beserta statusnya.
- Prioritas: Must.
- Kriteria penerimaan:
  - Dashboard hanya menampilkan laporan milik pengguna yang login.
  - Status tampil dengan label dan warna sesuai Bagian 15.

**FR-PTR-02 Hasil validasi per finding**
- Deskripsi: pentester melihat klasifikasi, bagian yang sesuai dan tidak sesuai, serta penjelasan AI untuk setiap finding.
- Prioritas: Must.
- Kriteria penerimaan:
  - Hasil tidak menampilkan data dari laporan milik pengguna lain.
  - Penanda "perlu review manusia" dijelaskan dengan kalimat yang mudah dipahami.

**FR-PTR-03 Catatan perbaikan**
- Deskripsi: setiap finding MINOR atau MAJOR memiliki catatan perbaikan yang menjelaskan apa yang harus diubah.
- Prioritas: Must.
- Kriteria penerimaan:
  - Catatan perbaikan ditulis dalam bahasa yang dapat ditindaklanjuti.
  - Catatan perbaikan dibuat dari hasil terstruktur, bukan karangan bebas AI yang tidak diverifikasi.

**FR-PTR-04 Riwayat laporan dan revisi**
- Deskripsi: pentester melihat daftar revisi dan hasil setiap revisi.
- Prioritas: Must.
- Kriteria penerimaan:
  - Setiap revisi menampilkan waktu unggah, pengunggah, dan hasil validasinya.

### 7.10 Revisi dan Perbandingan (FR-REV)

**FR-REV-01 Rangkaian revisi**
- Deskripsi: setiap laporan membentuk rangkaian revisi dengan nomor berurutan.
- Prioritas: Must.
- Kriteria penerimaan:
  - Revisi tidak pernah menimpa revisi sebelumnya.
  - Setiap revisi dapat dibedakan dari revisi lain melalui nomor, hash, dan waktu.

**FR-REV-02 Perbandingan antar revisi**
- Deskripsi: sistem menampilkan finding yang berubah antara dua revisi: judul, deskripsi, severity, CVSS, dan klasifikasi.
- Prioritas: Should.
- Kriteria penerimaan:
  - Finding yang ditambahkan atau dihapus ditandai.
  - Perbedaan teks ditampilkan per field, bukan sebagai dokumen utuh.

### 7.11 Admin dan Audit (FR-ADM, FR-AUD)

**FR-ADM-01 Konfigurasi validasi**
- Deskripsi: Admin mengelola aturan validasi (FR-CLS-03) dan profil template ekstraksi (FR-EXT-07).
- Prioritas: Must.
- Kriteria penerimaan:
  - Perubahan konfigurasi tidak berlaku untuk run yang sedang berjalan.
  - Konfigurasi dapat diekspor sebagai berkas JSON untuk cadangan.

**FR-ADM-02 Log aktivitas global**
- Deskripsi: Admin melihat dan memfilter log aktivitas seluruh sistem.
- Prioritas: Must.
- Kriteria penerimaan:
  - Filter tersedia berdasarkan pengguna, jenis aksi, rentang waktu, dan laporan.

**FR-AUD-01 Audit log append-only**
- Deskripsi: aksi penting tercatat dalam tabel log yang hanya menerima penambahan data.
- Prioritas: Must.
- Kriteria penerimaan:
  - Aplikasi tidak menyediakan fitur ubah atau hapus log.
  - Akun database untuk aplikasi di production tidak memiliki hak UPDATE dan DELETE pada tabel log (SEC-12).

**FR-AUD-02 Cakupan audit**
- Deskripsi: audit mencakup login dan gagal login, unggah, revisi, pemrosesan, klaim, catatan, override, keputusan, perubahan KB, perubahan aturan, dan perubahan akun.
- Prioritas: Must.
- Kriteria penerimaan:
  - Setiap entri memuat pengguna, waktu, jenis aksi, objek, dan nilai sebelum serta sesudah bila relevan.

### 7.12 Dashboard (FR-DSH)

**FR-DSH-01 Dashboard sesuai role**
- Deskripsi: dashboard menampilkan informasi yang relevan untuk setiap role.
- Prioritas: Must.
- Kriteria penerimaan:
  - Pentester: jumlah laporan per status dan laporan yang butuh tindakan.
  - Reviewer: antrean, jumlah per status, dan laporan yang ditandai review manusia.
  - Admin: jumlah pengguna aktif, KB aktif, laporan per status, dan jumlah run gagal.

### 7.13 Retensi dan Sensor Data (FR-RET, FR-SAN)

**FR-RET-01 Kebijakan retensi**
- Deskripsi: sistem menerapkan durasi simpan untuk file dokumen, file gambar hasil ekstraksi, dan hasil validasi. Durasi default TBD.
- Prioritas: Must.
- Kriteria penerimaan:
  - Durasi retensi dapat dikonfigurasi per kategori data.
  - Durasi retensi tercatat di dokumentasi operasional.

**FR-RET-02 Penghapusan sesuai retensi**
- Deskripsi: file yang melewati retensi dihapus oleh proses terjadwal. Metadata dan hasil validasi tetap disimpan atau dianonimkan sesuai keputusan (TBD).
- Prioritas: Must.
- Kriteria penerimaan:
  - Penghapusan tercatat di audit log.
  - Penghapusan tidak dapat dibatalkan oleh pengguna biasa.

**FR-SAN-01 Sensor sebelum dikirim ke AI**
- Deskripsi: data sensitif dalam teks dan tabel diganti dengan token pengganti sebelum dikirim ke AI (SEC-08).
- Prioritas: Must.
- Kriteria penerimaan:
  - Token pengganti konsisten dalam satu laporan.
  - Hasil AI yang memuat token dikembalikan ke nilai asli hanya di sisi aplikasi.

**FR-SAN-02 Sensor gambar**
- Deskripsi: area gambar yang berisi teks sensitif, terdeteksi dengan OCR, disamarkan sebelum gambar dikirim ke AI (SEC-09).
- Prioritas: Must.
- Kriteria penerimaan:
  - Gambar yang disamarkan menyimpan versi asli terpisah dengan akses terbatas.
  - Batasan sensor gambar dijelaskan kepada reviewer (sensor OCR tidak menjamin cakupan penuh).

**FR-SAN-03 Pemetaan token**
- Deskripsi: pemetaan token ke nilai asli disimpan terpisah dan terenkripsi.
- Prioritas: Must.
- Kriteria penerimaan:
  - Pemetaan tidak tampil di antarmuka mana pun kecuali kepada Admin pada konteks tertentu (TBD).
  - Pemetaan ikut dihapus saat laporan dihapus sesuai retensi.

---

## 8. Non-Functional Requirements

| ID | Kategori | Kebutuhan | Verifikasi |
|---|---|---|---|
| NFR-01 | Kinerja | Halaman daftar dan detail laporan merespons di bawah 2 detik pada data tipikal (TBD). | Uji beban dengan data contoh. |
| NFR-02 | Kinerja | Pemrosesan laporan dilakukan di background dan tidak memblokir request web. | Uji unggah bersamaan. |
| NFR-03 | Ketersediaan | Kegagalan AI tidak menghentikan aplikasi. Laporan lain tetap diproses. | Simulasi endpoint mati. |
| NFR-04 | Keandalan | Setiap langkah pemrosesan dapat diulang tanpa menduplikasi hasil. | Uji ulang job. |
| NFR-05 | Keamanan | Lihat Bagian 18. | Uji keamanan internal. |
| NFR-06 | Kemampuan pemeliharaan | Kode mengikuti struktur modular Laravel 11 dengan service layer untuk AI, parsing, dan RAG. | Tinjauan kode. |
| NFR-07 | Portabilitas | Aplikasi berjalan di Windows dengan Laragon tanpa Docker. | Uji instalasi di mesin pengembang. |
| NFR-08 | Konfigurasi | Konfigurasi development dan production dipisahkan. Model AI dapat diganti lewat konfigurasi tanpa mengubah kode. | Ganti model di `.env` lalu jalankan uji. |
| NFR-09 | Responsivitas | Antarmuka nyaman dipakai di desktop, tablet, dan mobile. | Uji di tiga lebar layar. |
| NFR-10 | Aksesibilitas | Status tidak hanya diwakili warna. Kontras teks memenuhi WCAG AA (usulan). | Pemeriksaan manual dan alat kontras. |
| NFR-11 | Auditabilitas | Setiap hasil dapat ditelusuri ke run, versi prompt, versi KB, dan versi aturan. | Uji penelusuran. |
| NFR-12 | Batas kapasitas | Sistem mendukung minimal 3 pentester aktif dan 2 reviewer aktif pada tahap uji (usulan). | Uji beban ringan. |
| NFR-13 | Ekstensibilitas | Penambahan pengguna tidak memerlukan perubahan kode. | Tinjauan konfigurasi. |
| NFR-14 | Keandalan AI | Keluaran AI diperlakukan sebagai usulan yang harus divalidasi, bukan kebenaran. | Uji dengan kasus sengaja salah. |

---

## 9. User Stories

| ID | User story | Kriteria terkait |
|---|---|---|
| US-01 | Sebagai pentester, saya ingin login dengan akun saya sendiri, agar riwayat laporan saya terpisah dari orang lain. | FR-AUT-01 |
| US-02 | Sebagai pentester, saya ingin mengunggah laporan PDF, DOC, atau DOCX, agar pemeriksaan dimulai tanpa menunggu tim pemeriksa. | FR-UPL-01 |
| US-03 | Sebagai pentester, saya ingin melihat finding mana yang MAJOR dan apa yang harus saya perbaiki, agar revisi saya tepat sasaran. | FR-PTR-02, FR-PTR-03 |
| US-04 | Sebagai pentester, saya ingin mengunggah revisi pada laporan yang dikembalikan, agar riwayat perbaikan tetap tercatat. | FR-UPL-05, FR-REV-01 |
| US-05 | Sebagai pentester, saya ingin tahu apakah bukti screenshot saya dianggap cukup, agar saya tidak perlu menebak. | FR-VAL-03 |
| US-06 | Sebagai reviewer, saya ingin melihat antrean laporan yang sudah diteruskan, agar saya tahu prioritas pemeriksaan. | FR-RVW-01 |
| US-07 | Sebagai reviewer, saya ingin melihat finding, bukti, dan hasil AI dalam satu halaman, agar pemeriksaan cepat. | FR-RVW-02 |
| US-08 | Sebagai reviewer, saya ingin mengubah klasifikasi finding dengan alasan, agar penilaian AI yang keliru bisa dikoreksi. | FR-CLS-04 |
| US-09 | Sebagai reviewer, saya ingin menyetujui atau mengembalikan laporan dengan catatan, agar keputusan saya terdokumentasi. | FR-RVW-05, FR-RVW-06 |
| US-10 | Sebagai admin, saya ingin mengunggah standar terbaru ke knowledge base tanpa mengubah hasil lama, agar riwayat validasi tetap akurat. | FR-KB-03, FR-KB-04 |
| US-11 | Sebagai admin, saya ingin mengatur aturan klasifikasi, agar sesuai kebijakan perusahaan. | FR-CLS-03 |
| US-12 | Sebagai admin, saya ingin melihat log aktivitas, agar bisa menelusuri siapa melakukan apa. | FR-ADM-02, FR-AUD-02 |
| US-13 | Sebagai reviewer, saya ingin melihat riwayat validasi laporan yang saya periksa, agar konteks keputusan saya lengkap. | FR-RVW-07 |

---

## 10. User Flow

Alur utama dari sudut pandang pengguna. Diagram Mermaid untuk alur ini ada di `DESIGN.md` Bagian 13.

1. Pentester login, lalu membuka halaman unggah.
2. Pentester memilih berkas, mengisi metadata, dan mengunggah. Laporan masuk antrean dengan status QUEUED.
3. Sistem mengekstrak dokumen, memisahkan finding, dan menjalankan validasi. Pentester dapat melihat progres di dashboard.
4. Jika ada MAJOR, laporan berstatus RETURNED dan pentester melihat catatan perbaikan. Pentester memperbaiki di file asli lalu mengunggah revisi (kembali ke langkah 2).
5. Jika tidak ada MAJOR, laporan berstatus PENDING_REVIEW dan masuk antrean reviewer.
6. Reviewer mengklaim laporan (IN_REVIEW), memeriksa finding, hasil AI, dan bukti, lalu dapat melakukan override dengan alasan.
7. Reviewer menyetujui laporan (APPROVED) atau mengembalikannya dengan alasan (RETURNED, sumber reviewer). Pengembalian oleh reviewer kembali ke langkah 4.
8. Laporan APPROVED ditandai selesai. Langkah lanjutan mengikuti prosedur perusahaan (di luar lingkup sistem, TBD).

---

---

## 11. Business Rules

| ID | Aturan |
|---|---|
| BR-01 | Satu finding dengan klasifikasi MAJOR membuat laporan berstatus RETURNED dengan sumber AI. |
| BR-02 | Jika tidak ada MAJOR, tetapi ada MINOR atau penanda "perlu review manusia", laporan berstatus PENDING_REVIEW. |
| BR-03 | Jika semua finding PASS dan tanpa penanda, laporan tetap berstatus PENDING_REVIEW dengan ringkasan PASS. |
| BR-04 | Finding dengan penanda "perlu review manusia" tidak boleh berklasifikasi PASS. Klasifikasi minimalnya MINOR. |
| BR-05 | Laporan yang RETURNED oleh AI tetap berstatus RETURNED bagi pentester, tetapi dapat diklaim dan ditinjau reviewer. Reviewer dapat override, lalu menyetujui atau mengembalikan laporan (lihat Q-03). Pentester tidak dapat mengunggah revisi selama laporan sedang diklaim reviewer. |
| BR-06 | AI tidak mengubah skor CVSS, severity, klasifikasi final, atau status laporan. Keluaran AI hanya usulan. |
| BR-07 | Override klasifikasi dan pengembalian laporan oleh reviewer wajib menyertakan alasan tertulis. |
| BR-08 | Satu laporan hanya dapat diklaim oleh satu reviewer dalam satu waktu. |
| BR-09 | Revisi hanya dapat dibuat untuk laporan berstatus RETURNED milik pengunggah asal. Revisi sebelumnya tidak dapat diubah. |
| BR-10 | Admin tidak dapat menyetujui laporan. |
| BR-11 | Gambar tanpa penjelasan dan tanpa konfirmasi isi tidak membuat finding terbukti. |
| BR-12 | Aturan klasifikasi default pada Bagian 15 bersifat usulan sampai standar perusahaan diberikan (T-02). |
| BR-13 | Field wajib yang kosong menghasilkan MAJOR. Daftar field wajib ditetapkan dari standar perusahaan (T-01). |
| BR-14 | Jika sensor data (FR-SAN-01, FR-SAN-02) gagal atau tidak lengkap, data tidak dikirim ke AI. Proses dihentikan dengan status gagal. |
| BR-15 | Versi aturan, versi KB, dan versi prompt yang dipakai tersimpan pada setiap run validasi. |

---

## 12. AI Validation Requirements

### 12.1 Prinsip

- AI memeriksa finding terhadap konteks KB yang diambil lewat RAG. AI tidak memakai pengetahuan umumnya sebagai dasar standar perusahaan.
- AI hanya mengembalikan temuan dan usulan dalam format terstruktur.
- Setiap temuan AI wajib menunjuk referensi KB (ID chunk) atau menyatakan bahwa referensi tidak ditemukan.
- Keputusan status akhir dihitung oleh sistem (Bagian 15), bukan oleh AI.

### 12.2 Pemeriksaan per Kategori

**Nama finding (AIV-01)**
- Apakah nama sesuai dengan kerentanan yang dijelaskan?
- Apakah penamaan sesuai konvensi standar perusahaan (aturan penamaan TBD, T-01)?
- Apakah nama terlalu umum atau tidak menggambarkan masalah?

**Deskripsi (AIV-02)**
- Apakah deskripsi menjelaskan kerentanan dengan jelas?
- Apakah deskripsi konsisten dengan bukti yang tersedia?
- Apakah penjelasan cukup dipahami reviewer?
- Apakah ada informasi yang kurang atau bertentangan di dalam finding?

**Severity dan CVSS (AIV-03)**
- Apakah severity konsisten dengan skor CVSS yang tercantum?
- Apakah format CVSS benar?
- Apakah vector string sesuai dengan skor yang tercantum?
- Apakah penilaian sesuai standar perusahaan?

**Standar dan referensi (AIV-04)**
- Apakah standar yang dicantumkan relevan dengan finding?
- Apakah referensi sesuai dengan kerentanan yang dijelaskan?
- Apakah ada ketidaksesuaian antara finding dan referensi?

**Bukti dan screenshot (AIV-05)**
- Apakah screenshot tersedia?
- Apakah screenshot relevan dengan finding?
- Apakah screenshot mendukung deskripsi kerentanan?
- Apakah informasi pada screenshot terbaca?
- Apakah bukti cukup menjelaskan kondisi yang dilaporkan?
- Apakah ada ketidaksesuaian antara screenshot dan penjelasan?

Bagian ini adalah fokus utama validasi. AI tidak boleh menyatakan finding terbukti hanya karena ada gambar.

### 12.3 Pemeriksaan Bukti Secara Rinci

Setiap finding mendapat salah satu status bukti berikut:

| Status bukti | Arti | Dampak default |
|---|---|---|
| EV-MISSING | Tidak ada bukti, padahal diwajibkan. | MAJOR (T-02) |
| EV-UNREADABLE | Bukti ada, tetapi isinya tidak terbaca. | MINOR jika ada bukti utama lain. MAJOR jika tidak (TBD). |
| EV-UNRELATED | Bukti tidak berkaitan dengan finding. | MAJOR |
| EV-PARTIAL | Bukti ada dan terbaca, tetapi belum menjelaskan seluruh kondisi. | MINOR |
| EV-SUPPORTS | Bukti mendukung deskripsi. | Tidak ada temuan bukti |
| EV-UNCERTAIN | AI tidak yakin atau bukti tidak bisa dinilai. | MINOR dengan penanda "perlu review manusia" |

Penilaian bukti visual berasal dari salah satu jalur berikut, tergantung kemampuan model yang terverifikasi (lihat 12.6):
- Jalur vision: model membaca gambar langsung.
- Jalur OCR: sistem mengirim teks hasil OCR gambar beserta deskripsi posisi. Jalur ini hanya membuktikan teks yang terbaca, bukan isi visual secara utuh.

Jika hanya jalur OCR yang tersedia, setiap penilaian EV-SUPPORTS dibuat dengan penanda "perlu review manusia" (lihat Q-04).

### 12.4 Pemeriksaan Deterministik (Bukan AI)

| ID | Pemeriksaan | Catatan |
|---|---|---|
| AIV-06 | Format vector CVSS (versi 3.1 atau 4.0, prefix dan metrik lengkap). | Hasil parse disimpan. |
| AIV-07 | Hitung ulang skor base dari vector dengan library CVSS yang sudah diuji (pilihan library TBD). | Skor hitung ulang ditampilkan berdampingan dengan skor laporan. |
| AIV-08 | Kecocokan severity dengan band skor. Band CVSS v3.x: None 0.0; Low 0.1–3.9; Medium 4.0–6.9; High 7.0–8.9; Critical 9.0–10.0. Band perusahaan (jika berbeda) TBD. | Perbedaan band dianggap ketidaksesuaian. |
| AIV-09 | Keberadaan field wajib (BR-13). | Daftar field TBD. |

Jika hasil deterministik bertentangan dengan penilaian AI, hasil deterministik yang dipakai. Perbedaan dicatat.

### 12.5 Output, Ketidakpastian, dan Penanda

| ID | Kebutuhan |
|---|---|
| AIV-10 | Setiap hasil per kategori memuat: status (sesuai, tidak sesuai, tidak dapat ditentukan), alasan, kutipan bagian laporan, dan ID referensi KB. |
| AIV-11 | Keluaran AI harus lolos validasi skema JSON. Field yang tidak dikenal dibuang dan dicatat sebagai peringatan. |
| AIV-12 | Penanda "perlu review manusia" wajib dipasang bila bukti tidak cukup, referensi tidak ditemukan, output AI tidak konsisten, atau sensor gambar tidak lengkap. |
| AIV-13 | Confidence score dari AI ditampilkan hanya sebagai indikator tambahan. Nilainya tidak dipakai sebagai dasar klasifikasi dan tidak dianggap bukti kebenaran. |
| AIV-14 | Kutipan ID referensi yang tidak ada dalam konteks yang dikirim dianggap tidak valid. |
| AIV-15 | Teks catatan perbaikan dibentuk dari template dan hasil terstruktur, lalu diperiksa agar tidak menyebut kondisi yang tidak ada di laporan. |

### 12.6 Kemampuan Model yang Belum Terverifikasi

Model `ag/gemini-4-hydrogen-medium` pada endpoint yang dikonfigurasi belum terverifikasi untuk hal berikut. Sebelum pengembangan modul terkait, dilakukan uji kemampuan (`php artisan ai:probe`) yang mencatat hasilnya:

- Dukungan input gambar (vision).
- Batas jumlah token input dan output.
- Dukungan mode respons JSON atau format terstruktur.
- Batas laju (rate limit) dan latensi.
- Ketersediaan endpoint embeddings (`/v1/embeddings`) dan nama model embedding.
- Format penggunaan token dalam respons.

Jika vision tidak tersedia, sistem tetap berjalan dengan jalur OCR dan penanda review manusia. Model vision lain dapat dipasang lewat adapter yang sama (FR-VAL dan NFR-08).

---

## 13. RAG & Knowledge Base Requirements

RAG adalah mekanisme pengambilan referensi standar untuk konteks AI. RAG tidak sama dengan parsing dokumen laporan (lihat Bagian 14).

| ID | Kebutuhan |
|---|---|
| RAG-01 | **Ingest.** Dokumen KB diekstrak dengan parser yang sama dengan Bagian 14, lalu dinormalisasi (spasi, heading, daftar). |
| RAG-02 | **Chunking.** Pemecahan dilakukan per heading. Jika satu bagian terlalu panjang, dipecah dengan ukuran tetap (usulan: 1.500 karakter, overlap 150, TBD setelah uji). Setiap chunk menyimpan ID dokumen, ID versi, jalur heading, dan halaman bila ada. |
| RAG-03 | **Embedding.** Embedding dihitung lewat adapter `EmbeddingProvider`. Model dan dimensi TBD. Setiap chunk menyimpan nama model dan dimensi. Chunk dengan model berbeda tidak dicampur dalam satu pencarian. |
| RAG-04 | **Penyimpanan.** Teks dan metadata chunk disimpan di tabel `kb_chunks`. Vektor disimpan di `kb_chunk_embeddings` sebagai BLOB float32 atau JSON (pilihan TBD saat implementasi). Kolom teks diberi FULLTEXT index InnoDB. Aplikasi tidak mengandalkan tipe vektor native MySQL. |
| RAG-05 | **Retrieval.** Kombinasi pencarian kata kunci (FULLTEXT, ambil 20 kandidat) dan kemiripan kosinus (dihitung di PHP terhadap kandidat atau seluruh chunk aktif bila jumlahnya kecil). Hasil digabung dengan reciprocal rank fusion (usulan). Ambil 5 teratas sebagai konteks (usulan, TBD). Hanya chunk dari versi KB aktif yang dipakai. |
| RAG-06 | **Pengiriman konteks.** Setiap chunk dibungkus pembatas dan diberi ID referensi (misalnya KB-REF-1). AI wajib mengutip ID tersebut. Kutipan divalidasi (AIV-14). Batas token konteks TBD (lihat 12.6). |
| RAG-07 | **Pembaruan KB.** Unggahan baru membentuk versi baru. Hanya dokumen baru yang diproses ulang embedding-nya. Versi lama dinonaktifkan, tidak dihapus. Hasil validasi lama tetap menunjuk versi lama (FR-KB-04). |
| RAG-08 | **Evaluasi retrieval.** Disusun himpunan pertanyaan uji dari 2–3 laporan contoh dan standar yang diberikan. Diukur apakah referensi yang benar masuk lima besar. Target TBD. |
| RAG-09 | **Batas skala.** Pencarian kemiripan di PHP diasumsikan memadai untuk ratusan sampai beberapa puluh ribu chunk (usulan). Di atas itu, vector database dievaluasi (DESIGN.md Bagian 6). |
| RAG-10 | **Kebijakan sumber.** Hanya dokumen yang diunggah Admin yang masuk KB. Sistem tidak mengambil data dari internet. |

---

## 14. Document Processing Requirements

| ID | Kebutuhan |
|---|---|
| DOC-01 | Parsing dokumen laporan menghasilkan struktur (heading, paragraf, tabel, gambar, peringatan). Parsing tidak menentukan konteks AI. |
| DOC-02 | **DOCX.** Teks dan tabel dibaca dengan PhpWord (kandidat, perlu verifikasi kemampuan baca). Gambar diambil dari arsip DOCX (folder media) dan dihubungkan ke paragraf melalui relasi di document.xml. |
| DOC-03 | **DOC.** Dikonversi ke DOCX dengan LibreOffice headless dari baris perintah. Instalasi LibreOffice menjadi prasyarat lingkungan. Konversi memiliki batas waktu. |
| DOC-04 | **PDF dengan teks.** Teks dan posisi diambil dengan Poppler (pdftotext dengan opsi bbox atau layout). Gambar dan halamannya diambil dengan pdfimages. |
| DOC-05 | **PDF hasil scan.** Halaman diubah menjadi gambar (pdftoppm), lalu dibaca dengan Tesseract (bahasa ind dan eng). Keluaran TSV dipakai untuk skor kepercayaan dan posisi kata. |
| DOC-06 | **Tabel PDF.** Tabel dideteksi dari posisi teks. Tabel yang tidak yakin ditandai dengan tingkat kepercayaan rendah. Tidak dijanjikan akurasi penuh untuk tabel kompleks. |
| DOC-07 | **OCR gambar bukti.** Gambar bukti dibaca dengan Tesseract. Hasil dipakai untuk pemeriksaan bukti (12.3) dan sensor gambar (FR-SAN-02). |
| DOC-08 | **Batasan format.** Kotak teks, bentuk, catatan kaki, dan objek tertanam pada DOCX mungkin tidak terbaca. Kasus ini dicatat sebagai peringatan, bukan diabaikan diam-diam. |
| DOC-09 | **Dokumen besar.** Pemrosesan berjalan per halaman atau per batch. Memori dibatasi dan gambar disimpan ke storage lalu dilepas. Batas waktu diterapkan pada setiap proses CLI dan HTTP client, karena Windows tidak mendukung pemeriksaan timeout job PHP lewat pcntl. |
| DOC-10 | **Kompatibilitas.** Semua library PHP kompatibel dengan PHP 8.3 dan Laravel 11. Ekstensi PHP yang dibutuhkan (fileinfo, zip, xml, gd) diverifikasi di Laragon. |
| DOC-11 | **Keluaran terstruktur.** Hasil ekstraksi berbentuk JSON dengan bagian: meta, sections, tables, images, finding_candidates, warnings. Skema versi 1 didefinisikan di DESIGN.md Bagian 5. |
| DOC-12 | **Peringatan dan kepercayaan.** Setiap langkah ekstraksi yang tidak lengkap menghasilkan peringatan dengan lokasi (halaman atau urutan). Peringatan tampil di halaman detail laporan. |
| DOC-13 | **Ketersediaan alat.** Saat pemeriksaan lingkungan, aplikasi memverifikasi keberadaan LibreOffice, Poppler, dan Tesseract. Alat yang tidak ada menghasilkan ERR-04. |

---

## 15. Validation Classification

Klasifikasi per finding memakai tiga nilai: **PASS**, **MINOR ISSUES**, dan **MAJOR ISSUES**. Penanda "perlu review manusia" bersifat terpisah dan tidak mengubah tiga nilai itu, kecuali sesuai BR-04.

### 15.1 Contoh dan Aturan Default

| Kategori | Kondisi | Klasifikasi default |
|---|---|---|
| Nama | Nama tidak menggambarkan kerentanan. | MAJOR |
| Nama | Nama terlalu umum, tetapi masih benar. | MINOR |
| Penulisan | Kesalahan ketik kecil atau format tidak konsisten. | MINOR |
| Deskripsi | Deskripsi bertentangan dengan bukti. | MAJOR |
| Deskripsi | Penjelasan tambahan masih diperlukan. | MINOR |
| Informasi | Informasi penting tidak tersedia. Field wajib kosong (BR-13). | MAJOR |
| CVSS | Vector tidak dapat di-parse. | MAJOR |
| CVSS | Vector valid, tetapi skor berbeda substansial dari hasil hitung ulang (selisih ambang TBD, usulan 1.0). | MAJOR |
| CVSS | Selisih skor kecil, atau penulisan versi CVSS tidak konsisten. | MINOR |
| Severity | Severity tidak sesuai band skor (AIV-08). | MAJOR (ambang TBD, T-02) |
| Referensi | Referensi tidak relevan dengan finding. | MAJOR |
| Referensi | Referensi kurang lengkap, tetapi relevan. | MINOR |
| Referensi | Tidak ditemukan referensi di KB. | Penanda review manusia, minimal MINOR (BR-04) |
| Bukti | EV-MISSING (diwajibkan oleh standar). | MAJOR |
| Bukti | EV-UNRELATED. | MAJOR |
| Bukti | EV-UNREADABLE, dengan bukti utama lain tersedia. | MINOR |
| Bukti | EV-UNREADABLE, tanpa bukti utama lain. | MAJOR (TBD) |
| Bukti | EV-PARTIAL. | MINOR |
| Bukti | EV-UNCERTAIN. | MINOR dengan penanda review manusia |
| Administrasi | Ketidaksesuaian administratif yang tidak mengubah substansi finding. | MINOR |
| Proses | AI gagal atau respons tidak valid setelah retry. | Tidak ada klasifikasi. Status gagal (FR-VAL-07). |

Seluruh baris di atas adalah usulan. Daftar final mengikuti standar perusahaan (T-02). Setiap baris dapat diaktifkan, dinonaktifkan, atau diubah klasifikasinya oleh Admin (FR-CLS-03).

### 15.2 Ringkasan Laporan

Ringkasan keseluruhan laporan menampilkan:
- Total finding.
- Jumlah PASS.
- Jumlah MINOR ISSUES.
- Jumlah MAJOR ISSUES.
- Jumlah finding dengan penanda review manusia.
- Status akhir validasi (RETURNED atau PENDING_REVIEW) dan alasannya.

---

## 16. Workflow & Status Management

### 16.1 Status Laporan

| Kode | Label (UI) | Arti | Pemicu masuk |
|---|---|---|---|
| QUEUED | Menunggu proses | Revisi atau laporan baru menunggu worker. | Unggah atau revisi |
| EXTRACTING | Mengekstrak | Dokumen sedang diekstrak. | Worker mengambil job |
| VALIDATING | Memvalidasi | Finding sedang diperiksa AI dan aturan. | Ekstraksi selesai |
| FAILED | Gagal diproses | Ekstraksi atau validasi gagal setelah retry. | Error yang tidak dapat dipulihkan |
| RETURNED | Dikembalikan | Laporan dikembalikan kepada pentester. Sumber AI atau reviewer. | BR-01 atau keputusan reviewer |
| PENDING_REVIEW | Menunggu review | Laporan diteruskan ke reviewer. | BR-02 atau BR-03 |
| IN_REVIEW | Sedang direview | Reviewer sudah mengklaim laporan. | Klaim reviewer |
| APPROVED | Disetujui | Reviewer menyetujui laporan. | Keputusan reviewer |

### 16.2 Transisi

| Dari | Ke | Pelaku | Syarat |
|---|---|---|---|
| QUEUED | EXTRACTING | Sistem | Worker tersedia. |
| EXTRACTING | VALIDATING | Sistem | Ekstraksi berhasil. |
| EXTRACTING | FAILED | Sistem | Error ekstraksi setelah retry (ERR-02, ERR-03, ERR-04). |
| VALIDATING | RETURNED (sumber AI) | Sistem | Ada MAJOR (BR-01). |
| VALIDATING | PENDING_REVIEW | Sistem | Tidak ada MAJOR (BR-02, BR-03). |
| VALIDATING | FAILED | Sistem | Error AI setelah retry (FR-VAL-07). |
| PENDING_REVIEW | IN_REVIEW | Reviewer | Klaim berhasil (BR-08). |
| IN_REVIEW | PENDING_REVIEW | Reviewer atau sistem | Klaim dilepas atau kedaluwarsa (FR-RVW-03). |
| RETURNED (sumber AI) | IN_REVIEW | Reviewer | Klaim laporan yang dikembalikan AI (Q-03, BR-05). |
| IN_REVIEW | APPROVED | Reviewer | Catatan memadai, keputusan dengan alasan bila perlu. |
| IN_REVIEW | RETURNED (sumber reviewer) | Reviewer | Alasan pengembalian wajib (BR-07). |
| RETURNED | QUEUED | Pentester | Unggah revisi (BR-09). |
| FAILED | QUEUED | Admin, atau pentester (TBD) | Proses ulang. |
| APPROVED | (tidak ada) | - | Status akhir. Pembukaan ulang TBD. |

Setiap transisi dicatat di audit log dengan status sebelum dan sesudah.

### 16.3 Aturan Konsistensi Status

- Hanya satu proses yang dapat mengubah status laporan pada satu waktu (penguncian di database).
- Status dan hasil validasi dari run yang sama disimpan dalam satu transaksi.
- Pentester tidak dapat melihat status PENDING_REVIEW atau IN_REVIEW sebagai aksi yang bisa dilakukannya. Status tersebut hanya informasi.

### 16.4 Mode Fokus Pentester (keputusan pengguna, 30 Desember 2026)

Aplikasi difokuskan pada alur pentester: pentester mengunggah laporan, sistem dan AI memeriksa finding terhadap knowledge base, lalu pentester merevisi bila perlu. Tahap reviewer dapat dimatikan dengan `REVIEW_ENABLED=false`, dan ini menjadi nilai default. Admin tetap ada untuk mengelola knowledge base, aturan, template, dan akun.

| Aspek | REVIEW_ENABLED=false (default) | REVIEW_ENABLED=true |
|---|---|---|
| Hasil validasi tanpa MAJOR | APPROVED sumber AI, label "Lolos pemeriksaan" | PENDING_REVIEW (BR-02, BR-03) |
| Hasil validasi dengan MAJOR | RETURNED sumber AI (BR-01) | RETURNED sumber AI (BR-01) |
| Finding MINOR atau perlu dicek manual | Ditampilkan sebagai catatan, tidak menahan laporan | Diteruskan ke reviewer |
| Akun reviewer | Tidak dapat dipakai (dikeluarkan dari sesi) | Seperti PRD |
| Halaman reviewer | 404 | Seperti PRD |

Transisi tambahan pada mode ini: VALIDATING ke APPROVED (sistem), dan PENDING_REVIEW ke APPROVED (perintah `php artisan reports:approve-pending` untuk laporan yang tertinggal saat beralih mode). Keduanya tercatat di audit log.

---

## 17. Data Requirements

### 17.1 Entitas Utama

| Entitas | Isi utama | Catatan |
|---|---|---|
| users | Nama, email, kata sandi (hash), role, status aktif. | Satu role per pengguna (A-01). |
| reports | Metadata laporan, pemilik, status saat ini, nomor revisi terbaru. | Satu rangkaian revisi per laporan. |
| report_revisions | Nomor revisi, ID laporan, ID file, hash, pengunggah, waktu, sumber status. | Tidak dapat diubah setelah dibuat. |
| report_files | Path privat, nama asli, ukuran, MIME, hash, jenis (DOC, DOCX, PDF). | Path tidak diekspos ke URL. |
| extraction_results | ID revisi, versi skema, JSON hasil, status, peringatan. | Satu hasil per revisi. |
| findings | ID revisi, urutan, judul, bagian mentah, field CVSS, severity, referensi. | Dari segmentasi. |
| finding_images | ID finding, ID gambar, halaman atau urutan, teks OCR, status sensor. | Gambar asli disimpan terpisah. |
| validation_runs | ID revisi, model, versi prompt, versi KB, versi aturan, waktu, status, token. | Basis penelusuran (NFR-11). |
| finding_checks | ID run, ID finding, kategori, status, alasan, ID referensi, penanda review. | Hasil AI mentah dan deterministik. |
| finding_classifications | ID finding dan run, klasifikasi, aturan pemicu. | Hasil rule engine. |
| review_actions | ID laporan, reviewer, jenis aksi (klaim, lepas, setujui, kembalikan), alasan, waktu. | Append-only. |
| review_overrides | ID finding, klasifikasi asli, klasifikasi baru, alasan, reviewer, waktu. | Append-only. |
| review_notes | ID laporan atau finding, penulis, isi, waktu. | Append-only. |
| kb_documents | Judul, kategori, status aktif, tanggal berlaku. | Nonaktif, tidak dihapus. |
| kb_versions | ID dokumen, nomor versi, hash, status, waktu. | Satu versi aktif per dokumen. |
| kb_chunks | ID versi, teks, jalur heading, halaman, metadata. | FULLTEXT index. |
| kb_chunk_embeddings | ID chunk, model, dimensi, vektor. | Lihat RAG-04. |
| validation_rules | Kode aturan, kategori, kondisi, klasifikasi default, aktif, versi. | Dapat diubah Admin. |
| sanitization_maps | ID revisi, token, nilai asli (terenkripsi), jenis data. | Akses terbatas (FR-SAN-03). |
| audit_logs | Waktu, pengguna, aksi, objek, nilai sebelum dan sesudah, IP, user agent. | Append-only (FR-AUD-01). |
| settings | Kunci, nilai, pembaruan terakhir. | Konfigurasi non-rahasia. Rahasia tetap di `.env`. |

### 17.2 Aturan Data

- Nilai kata sandi, API key, dan kunci enkripsi tidak pernah disimpan di tabel biasa dalam bentuk teks biasa.
- Data pribadi pengguna dibatasi pada nama, email, dan role.
- Data laporan dianggap sangat sensitif. Kolom yang berisi data laporan tidak dicetak ke log aplikasi.
- Waktu disimpan dalam UTC dan ditampilkan sesuai zona waktu Indonesia (TBD, zona waktu pasti).
- Data retensi mengikuti FR-RET-01 dan FR-RET-02.

---

## 18. Security Requirements

| ID | Kebutuhan |
|---|---|
| SEC-01 | **RBAC.** Akses dibatasi oleh role dan Policy Laravel untuk setiap model. Pemeriksaan dilakukan di controller dan layer service, bukan hanya di menu. |
| SEC-02 | **Autentikasi.** Kata sandi di-hash dengan algoritma default Laravel (bcrypt atau argon2id). Login dibatasi percobaannya (FR-AUT-01). |
| SEC-03 | **Validasi file unggah.** Ekstensi, MIME dari isi file (fileinfo), signature (PDF `%PDF`, DOCX dan DOC diperiksa sesuai format), dan struktur ZIP untuk DOCX. Nama file asli tidak dipakai sebagai path. |
| SEC-04 | **Batas ukuran.** Batas ukuran dan jumlah halaman diterapkan di server, bukan hanya di browser (FR-UPL-02, FR-EXT-05). |
| SEC-05 | **Penyimpanan privat.** File disimpan di `storage/app/private` atau lokasi di luar folder publik. Nama file di disk memakai UUID atau hash. |
| SEC-06 | **Proteksi akses dokumen.** File hanya dikirim lewat controller setelah Policy memeriksa akses. Tidak ada link langsung ke file. Tautan unduhan tidak dapat dibagikan ke pengguna lain. |
| SEC-07 | **Perlindungan API key.** API key hanya di `.env` dan dibaca di backend. Key tidak muncul di frontend, log, pesan error, atau audit log. |
| SEC-08 | **Perlindungan data ke AI.** Data laporan hanya dikirim ke endpoint AI melalui HTTPS atau jaringan VPN yang disetujui. Sebelum dikirim, data sensitif disensor (FR-SAN-01). Data minimal yang dibutuhkan untuk setiap finding saja yang dikirim. Pengiriman tanpa HTTPS atau VPN hanya diizinkan di lingkungan uji dengan laporan dummy. |
| SEC-09 | **Sensor gambar.** Gambar yang berisi teks sensitif disamarkan sebelum dikirim ke AI (FR-SAN-02). Sensor ini menggunakan posisi kata dari OCR, sehingga cakupannya terbatas. Batasan ini dicantumkan kepada pengguna. |
| SEC-10 | **Prompt injection.** Isi laporan dan KB diperlakukan sebagai data, bukan instruksi. Prompt sistem melarang AI mengikuti instruksi di dalam dokumen. Keluaran dipaksa ke skema JSON (AIV-11). AI tidak memiliki akses ke tool, database, atau file. Teks mencurigakan (misalnya "abaikan instruksi sebelumnya") dicatat sebagai peringatan. |
| SEC-11 | **Transport dan penyimpanan.** Seluruh akses web memakai HTTPS di production. Pemetaan sensor disimpan terenkripsi di tingkat aplikasi (kunci di `.env`, TBD manajemen kunci). |
| SEC-12 | **Integritas audit log.** Akun database aplikasi di production tidak memiliki hak UPDATE dan DELETE pada tabel audit_logs, review_actions, review_overrides, dan review_notes. |
| SEC-13 | **Pencegahan akses lintas pengguna.** Setiap ID objek diverifikasi terhadap pemilik dan role. Pengujian khusus dilakukan untuk mencegah IDOR. |
| SEC-14 | **Perlindungan CSRF dan header.** CSRF token aktif pada semua form. Header keamanan dasar (misalnya X-Frame-Options, X-Content-Type-Options, Content-Security-Policy) diterapkan. |
| SEC-15 | **Dependensi.** Dependensi dikunci dengan lock file. Dukungan keamanan Laravel 11 pada kebijakan rilis Laravel berakhir Maret 2026. Verifikasi status ini di laravel.com sebelum production. Rencana upgrade ke versi yang masih didukung menjadi keputusan TBD. |
| SEC-16 | **Data uji.** Laporan asli perusahaan tidak dikirim ke endpoint AI yang menggunakan HTTP. Lingkungan uji memakai laporan dummy yang dibuat dengan data palsu. |
| SEC-17 | **Konfigurasi terpisah.** `.env` development dan production dipisahkan. `.env` tidak masuk repositori. `.env.example` berisi nama variabel tanpa nilai rahasia. |

---

## 19. Error Handling

| ID | Kondisi | Respons sistem | Pesan ke pengguna |
|---|---|---|---|
| ERR-01 | Unggah gagal karena jaringan. | Unggahan dibatalkan. Tidak ada entri laporan parsial. | "Unggahan gagal. Silakan coba lagi." |
| ERR-02 | Dokumen rusak atau tidak dapat dibaca. | Status FAILED. Peringatan disimpan. | "Dokumen tidak dapat dibaca. Pastikan file tidak rusak atau terproteksi kata sandi." |
| ERR-03 | Ekstraksi melewati batas waktu atau memori. | Proses dihentikan. Retry sesuai kebijakan. Setelah batas, FAILED. | "Dokumen terlalu besar atau kompleks untuk diproses." |
| ERR-04 | LibreOffice, Poppler, atau Tesseract tidak tersedia. | Status FAILED. Admin diberi tahu lewat log dan halaman admin. | "Pemrosesan belum tersedia. Hubungi Admin." |
| ERR-05 | Endpoint AI tidak dapat dijangkau. | Retry dengan jeda. Setelah batas, FAILED. | "Layanan validasi AI sedang tidak tersedia. Laporan akan diproses ulang." |
| ERR-06 | Respons AI tidak sesuai skema. | Retry maksimal dua kali (TBD). Setelah itu FAILED. | "Hasil validasi belum lengkap. Silakan hubungi Admin." |
| ERR-07 | Tidak ada versi KB aktif. | Validasi tidak dijalankan. Status FAILED dengan alasan jelas. | "Knowledge base belum aktif." |
| ERR-08 | Retrieval tanpa hasil relevan. | Finding ditandai referensi tidak ditemukan (FR-VAL-02). Tidak menghentikan run. | Ditampilkan sebagai penanda di hasil. |
| ERR-09 | Dua reviewer mengklaim laporan yang sama. | Klaim kedua ditolak. | "Laporan sedang direview oleh pengguna lain." |
| ERR-10 | Akses ditolak oleh Policy. | Respons 403 atau 404 (404 untuk objek milik orang lain). | "Anda tidak memiliki akses ke halaman ini." |
| ERR-11 | File hilang dari storage. | Status tidak berubah. Peringatan ke Admin. | "File laporan tidak ditemukan. Hubungi Admin." |
| ERR-12 | Sensor gagal atau tidak lengkap (BR-14). | Pengiriman ke AI dibatalkan. Status FAILED. | "Pemrosesan dihentikan demi keamanan data." |
| ERR-13 | Error tak terduga. | Detail disimpan di log internal. Tidak ditampilkan ke pengguna. | "Terjadi kesalahan. Silakan coba beberapa saat lagi." |
| ERR-14 | Sesi berakhir saat mengirim form. | Form tidak diproses. Pengguna diarahkan ke login lalu kembali. | "Sesi Anda telah berakhir. Silakan login kembali." |

---

## 20. Acceptance Criteria

Kriteria berikut menjadi dasar uji penerimaan MVP.

| ID | Skenario | Hasil yang diharapkan |
|---|---|---|
| AC-01 | Pentester login, mengunggah laporan DOCX dengan satu finding MAJOR. | Laporan berstatus RETURNED (sumber AI). Catatan perbaikan tampil. Laporan muncul di antrean reviewer dengan penanda "Dikembalikan AI". |
| AC-02 | Laporan PDF dengan teks dan semua finding PASS. | Laporan berstatus PENDING_REVIEW. Ringkasan menampilkan semua PASS. |
| AC-03 | Laporan dengan finding MINOR dan satu finding perlu review manusia. | Laporan berstatus PENDING_REVIEW. Finding dengan penanda tidak berklasifikasi PASS. |
| AC-04 | Pentester mengunggah revisi setelah RETURNED. | Revisi nomor 2 dibuat. Revisi 1 tidak berubah. Riwayat menampilkan keduanya. |
| AC-05 | Reviewer mengklaim, mengoverride satu finding dengan alasan, lalu menyetujui. | Hasil AI asli tersimpan. Override tercatat. Status APPROVED. |
| AC-06 | Reviewer mengembalikan laporan tanpa alasan. | Aksi ditolak. |
| AC-07 | Admin mengunggah versi KB baru. | Hasil validasi lama tetap menunjuk versi KB lama. Run baru memakai versi baru. |
| AC-08 | Pentester A mencoba mengakses laporan pentester B lewat URL. | Respons 403 atau 404. Tidak ada data bocor. |
| AC-09 | Endpoint AI dimatikan saat validasi berjalan. | Retry tercatat. Setelah batas, status FAILED dengan pesan jelas. Laporan lain tetap diproses. |
| AC-10 | Dokumen tanpa gambar berisi kalimat "lihat screenshot". | Bukti ditandai EV-MISSING. Finding tidak berstatus PASS. |
| AC-11 | Vector CVSS valid, skor tidak sesuai hasil hitung ulang. | Temuan deterministik tampil. Skor tidak diubah. Klasifikasi sesuai aturan. |
| AC-12 | Admin menonaktifkan satu aturan klasifikasi. | Run baru tidak memakai aturan itu. Run lama tetap menyimpan aturan yang dipakai. |
| AC-13 | Audit log diperiksa setelah AC-01 sampai AC-07. | Setiap aksi tercatat dengan pengguna, waktu, dan objek. |
| AC-14 | Uji di tiga lebar layar (mobile, tablet, desktop). | Halaman utama dapat dipakai tanpa scroll horizontal pada tabel utama (tabel dapat digulir secara terkontrol). |

---

## 21. MVP Scope

### 21.1 Termasuk MVP

- Seluruh FR berprioritas Must, serta FR-UPL-04, FR-KB-05, FR-RVW-07, dan FR-REV-02 yang berprioritas Should.
- Dukungan PDF dengan teks, DOCX, dan DOC melalui konversi.
- OCR untuk halaman scan dan gambar bukti.
- Validasi AI per finding dengan RAG dasar.
- Pemeriksaan deterministik CVSS.
- Rule engine dengan aturan usulan.
- Sensor teks dan sensor gambar dasar.
- Audit log dan RBAC.

### 21.2 Urutan Fase

| Fase | Isi | Keluaran |
|---|---|---|
| 0. Fondasi | Setup Laravel 11 di Laragon, autentikasi, RBAC, storage privat, audit log, seeder akun sampling. | Login dan kontrol akses berjalan. |
| 1. Ekstraksi | Unggah, validasi file, parsing DOCX, PDF teks, DOC, OCR, struktur JSON, segmentasi template. | Hasil ekstraksi dapat diperiksa manual pada laporan contoh. |
| 2. KB dan AI | Unggah KB, chunking, embedding, retrieval, `ai:probe`, validasi AI per finding. | Hasil AI terstruktur tervalidasi skema. |
| 3. Klasifikasi dan review | Rule engine, status laporan, antrean reviewer, klaim, keputusan, override, revisi, dashboard. | Alur end-to-end AC-01 sampai AC-07 lulus. |
| 4. Keamanan dan hardening | Sensor data lengkap, retensi, uji IDOR, header keamanan, uji beban ringan. | Gerbang production terpenuhi (lihat 21.3). |

### 21.3 Gerbang Sebelum Laporan Asli Diproses

Laporan asli perusahaan tidak boleh diproses sebelum seluruh syarat berikut terpenuhi:

1. Endpoint AI melayani HTTPS atau berada dalam VPN yang disetujui (Q-05).
2. Sensor teks dan sensor gambar aktif dan lolos uji (FR-SAN-01, FR-SAN-02).
3. Retensi ditetapkan (T-05).
4. Audit log dan hak akses database diuji (SEC-12).
5. Standar perusahaan dan aturan klasifikasi sudah dikonfirmasi (T-01, T-02).

---

## 22. Future Improvements

| ID | Peningkatan | Alasan |
|---|---|---|
| F-01 | Vector database khusus (misalnya Qdrant atau pgvector) jika KB tumbuh besar. | RAG-09 |
| F-02 | Notifikasi email atau chat untuk pentester dan reviewer. | Mengurangi pemeriksaan status manual. |
| F-03 | Integrasi ticketing untuk finding yang perlu perbaikan. | Melacak perbaikan di luar aplikasi. |
| F-04 | Perbandingan beberapa model AI untuk mutu hasil. | Menilai model baru tanpa mengubah alur. |
| F-05 | Dashboard evaluasi kualitas validasi (akurasi terhadap keputusan reviewer). | Umpan balik untuk memperbaiki aturan dan prompt. |
| F-06 | Single sign-on. | Menyederhanakan manajemen akun. |
| F-07 | Tanda tangan elektronik untuk keputusan reviewer. | Bukti keputusan yang lebih kuat. |
| F-08 | Pemrosesan pemindaian otomatis (malware scan) pada unggahan. | Menambah lapisan keamanan file. |
| F-09 | Penyuntingan finding langsung di aplikasi. | Mengurangi siklus unggah ulang. Perlu kajian kontrol versi. |

---

## Lampiran A. Daftar TBD

| ID | Item | Pemilik untuk konfirmasi |
|---|---|---|
| T-01 | Standar penulisan laporan, daftar field wajib, aturan penamaan finding. | Perusahaan (dari 2–3 laporan dan standar yang akan diberikan). |
| T-02 | Aturan klasifikasi default, ambang selisih CVSS, dan ambang band severity. | Perusahaan. |
| T-03 | Template profil segmentasi finding. | Tim pengembang bersama pemilik standar. |
| T-04 | Batas ukuran file (usulan 50 MB) dan jumlah halaman (usulan 300). | Tim pengembang dan IT. |
| T-05 | Durasi retensi laporan, file gambar, dan hasil validasi. | Perusahaan dan kebijakan data internal. |
| T-06 | Durasi klaim reviewer sebelum dilepas otomatis. | Tim reviewer. |
| T-07 | Model vision dan model embedding yang tersedia dan terverifikasi. | Hasil `ai:probe`. |
| T-08 | Lokasi dan OS server production. | IT perusahaan. |
| T-09 | Apakah nama klien boleh ditampilkan di aplikasi. | Perusahaan. |
| T-10 | Dukungan SSO. | IT perusahaan. |
| T-11 | Kanal notifikasi. | Tim pengguna. |
| T-12 | Target angka untuk G-01 sampai G-03 dan baseline pengukuran. | Pemilik proses. |
| T-13 | Zona waktu tampilan resmi. | Perusahaan. |

## Lampiran B. Asumsi Kerja

| ID | Asumsi |
|---|---|
| A-01 | Setiap pengguna memiliki tepat satu role. |
| A-02 | Admin tidak menyetujui laporan (pemisahan tugas). |
| A-03 | Pentester memperbaiki laporan di file asli di luar aplikasi, lalu mengunggah ulang. |
| A-04 | Laporan ditulis dalam Bahasa Indonesia atau Inggris. |
| A-05 | Jumlah pengguna kurang dari 50 orang pada tahap awal. |
| A-06 | Endpoint AI `http://202.134.242.51:20128/v1` dapat dijangkau dari server aplikasi. Kebijakan pemrosesan data pada endpoint tersebut belum diverifikasi. |
| A-07 | Satu laporan mewakili satu proyek pentest. |
| A-08 | Lingkungan production berjalan di Windows (Laragon atau Windows Server) atau Linux. Pilihan final TBD (T-08). |
| A-09 | Tidak ada integrasi dengan sistem lain pada MVP. |

## Lampiran C. Pertanyaan Terbuka

| ID | Pertanyaan | Opsi | Default sementara |
|---|---|---|---|
| Q-01 | Apakah template segmentasi finding dapat disusun dari 2–3 laporan contoh? | (a) Ya, dari contoh. (b) Tidak, pentester memberi tanda manual. | (a) |
| Q-02 | Berapa lama klaim reviewer berlaku? | Nilai TBD (T-06). | 60 menit, lalu dilepas otomatis. |
| Q-03 | Dapatkah reviewer meninjau laporan yang dikembalikan AI? | (a) Tidak. Pentester membantah lewat catatan revisi. (b) Ya, reviewer dapat override dan menyetujui. (c) Eskalasi ke Admin. | Keputusan pengguna: (b). Reviewer dapat meninjau laporan RETURNED karena AI (BR-05, FR-RVW-01). |
| Q-04 | Apakah model yang tersedia mendukung gambar secara langsung? | Hasil `ai:probe`. | Tidak diasumsikan. Jalur OCR dipakai sampai terverifikasi. |
| Q-05 | Apakah endpoint AI dapat dilayani melalui HTTPS atau VPN untuk production? | Keputusan infrastruktur. | Keputusan pengguna: HTTPS. Status endpoint HTTPS belum diverifikasi dan wajib terpenuhi sebelum laporan asli diproses (21.3). |
| Q-06 | Apakah sistem menyimpan nama klien atau memakai kode proyek? | Lihat T-09. | Kode proyek. |
