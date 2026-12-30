<?php

/*
 * Masuk otomatis dari IP terdaftar (fitur demo, di luar PRD; diminta pengguna untuk presentasi).
 * Mati secara default dan selalu mati di production. IP dibaca dari koneksi langsung (REMOTE_ADDR);
 * header X-Forwarded-For tidak dipercaya karena tidak ada trusted proxy yang dikonfigurasi.
 *
 * Format IP_LOGIN_RULES: "<IP atau CIDR>=<email>" dipisah titik koma, mis.
 *   IP_LOGIN_RULES="127.0.0.1=pentester1@proto.test;192.168.1.0/24=reviewer1@proto.test"
 */
return [
    'enabled' => (bool) env('IP_LOGIN_ENABLED', false),
    'rules' => (string) env('IP_LOGIN_RULES', ''),
    // Hitung mundur sebelum masuk otomatis di halaman login (detik). 0 = hanya tombol.
    'countdown' => (int) env('IP_LOGIN_COUNTDOWN', 3),
];
