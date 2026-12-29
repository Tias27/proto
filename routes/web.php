<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\RevisionController;
use App\Http\Controllers\RevisionFileController;
use Illuminate\Support\Facades\Route;

Route::pattern('report', '[0-9]+');
Route::pattern('revision', '[0-9]+');
Route::pattern('user', '[0-9]+');

Route::redirect('/', '/dashboard');

// Halaman profil tetap dapat dibuka saat kata sandi sementara wajib diganti.
Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
});

Route::middleware(['auth', 'active', 'password.fresh'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    // ---- Pentester: daftar dan unggah (DESIGN 11.2)
    Route::middleware('role:pentester')->group(function () {
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/create', [ReportController::class, 'create'])->name('reports.create');
        Route::post('/reports', [ReportController::class, 'store'])->middleware('throttle:uploads')->name('reports.store');
        Route::get('/reports/{report}/revisions/create', [RevisionController::class, 'create'])->name('reports.revisions.create');
        Route::post('/reports/{report}/revisions', [RevisionController::class, 'store'])->middleware('throttle:uploads')->name('reports.revisions.store');
    });

    // ---- Pemilik, reviewer, admin: akses diperiksa ReportPolicy (404 untuk objek milik orang lain).
    Route::get('/reports/{report}', [ReportController::class, 'show'])->name('reports.show');
    Route::get('/reports/{report}/status.json', [ReportController::class, 'status'])->middleware('throttle:polling')->name('reports.status');
    Route::get('/reports/{report}/revisions/{revision}', [RevisionController::class, 'show'])->scopeBindings()->name('reports.revisions.show');
    Route::get('/revisions/{revision}/files/original', [RevisionFileController::class, 'original'])->name('revisions.files.original');

    // ---- Reviewer (DESIGN 11.2, 18)
    Route::middleware('role:reviewer')->prefix('review')->name('review.')->group(function () {
        Route::get('/', [ReviewController::class, 'index'])->name('index');
        Route::get('/history', [ReviewController::class, 'history'])->name('history');
    });

    // ---- Admin (DESIGN 11.2)
    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/reports', [Admin\ReportController::class, 'index'])->name('reports.index');
        Route::get('/users', [Admin\UserController::class, 'index'])->name('users.index');
        Route::post('/users', [Admin\UserController::class, 'store'])->name('users.store');
        Route::patch('/users/{user}', [Admin\UserController::class, 'update'])->name('users.update');
        Route::post('/users/{user}/deactivate', [Admin\UserController::class, 'deactivate'])->name('users.deactivate');
        Route::post('/users/{user}/reset-password', [Admin\UserController::class, 'resetPassword'])->name('users.reset-password');
    });
});

require __DIR__.'/auth.php';
