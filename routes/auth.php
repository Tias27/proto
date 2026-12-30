<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\IpLoginController;
use App\Http\Controllers\Auth\PasswordController;
use Illuminate\Support\Facades\Route;

// FR-AUT-01: login dengan akun masing-masing. Registrasi publik dan reset mandiri tidak tersedia
// (akun dibuat Admin, reset kata sandi oleh Admin: FR-USR-01, FR-AUT-03).
Route::middleware('guest')->group(function () {
    Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
    // Masuk otomatis dari IP terdaftar (fitur demo, mati secara default; config/ip_login.php).
    Route::post('login/ip', IpLoginController::class)->middleware('throttle:10,1')->name('login.ip');
});

Route::middleware('auth')->group(function () {
    Route::put('password', [PasswordController::class, 'update'])->name('password.update');
    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
});
