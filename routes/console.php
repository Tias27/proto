<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// FR-RET-02: penghapusan file yang melewati masa simpan, setiap hari pukul 02.00 (zona waktu aplikasi).
// Butuh scheduler berjalan: php artisan schedule:work (lokal) atau schedule:run tiap menit (lihat docs/operasional.md).
Schedule::command('retention:purge')->dailyAt('02:00')->withoutOverlapping();
