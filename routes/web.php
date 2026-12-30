<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\RevisionCompareController;
use App\Http\Controllers\RevisionController;
use App\Http\Controllers\RevisionFileController;
use App\Http\Controllers\RevisionImageController;
use App\Http\Controllers\UiModeController;
use Illuminate\Support\Facades\Route;

Route::pattern('report', '[0-9]+');
Route::pattern('revision', '[0-9]+');
Route::pattern('user', '[0-9]+');
Route::pattern('image', '[0-9]+');
Route::pattern('template', '[0-9]+');
Route::pattern('document', '[0-9]+');
Route::pattern('rule', '[0-9]+');

Route::redirect('/', '/dashboard');

// Halaman profil tetap dapat dibuka saat kata sandi sementara wajib diganti.
Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
});

Route::middleware(['auth', 'active', 'password.fresh'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::post('/tampilan', UiModeController::class)->name('ui.mode');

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
    Route::get('/reports/{report}/compare', RevisionCompareController::class)->name('reports.compare');
    Route::get('/reports/{report}/revisions/{revision}', [RevisionController::class, 'show'])->scopeBindings()->name('reports.revisions.show');
    Route::get('/revisions/{revision}/files/original', [RevisionFileController::class, 'original'])->name('revisions.files.original');
    Route::get('/revisions/{revision}/images/{image}/{variant}', RevisionImageController::class)
        ->whereIn('variant', ['original', 'sanitized'])->name('revisions.images.show');

    // ---- Reviewer (DESIGN 11.2, 18). 404 bila tahap reviewer dimatikan (config workflow.review_enabled).
    Route::middleware(['review.enabled', 'role:reviewer'])->prefix('review')->name('review.')->group(function () {
        Route::get('/', [ReviewController::class, 'index'])->name('index');
        Route::get('/history', [ReviewController::class, 'history'])->name('history');
    });

    // ---- Admin (DESIGN 11.2)
    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/reports', [Admin\ReportController::class, 'index'])->name('reports.index');
        Route::post('/reports/{report}/reprocess', Admin\ReprocessController::class)->name('reports.reprocess');
        Route::get('/system', [Admin\SystemController::class, 'index'])->name('system');
        Route::post('/system/tools', [Admin\SystemController::class, 'recheckTools'])->name('system.tools');
        // FR-KB-01 s.d. FR-KB-05 (DESIGN 11.2)
        Route::get('/kb', [Admin\KbController::class, 'index'])->name('kb.index');
        Route::post('/kb/documents', [Admin\KbController::class, 'store'])->middleware('throttle:uploads')->name('kb.documents.store');
        Route::get('/kb/documents/{document}', [Admin\KbController::class, 'show'])->name('kb.documents.show');
        Route::post('/kb/documents/{document}/versions', [Admin\KbController::class, 'storeVersion'])->middleware('throttle:uploads')->name('kb.versions.store');
        Route::post('/kb/documents/{document}/deactivate', [Admin\KbController::class, 'deactivate'])->name('kb.documents.deactivate');
        // FR-CLS-03
        Route::get('/rules', [Admin\RuleController::class, 'index'])->name('rules.index');
        Route::get('/rules/export', [Admin\RuleController::class, 'export'])->name('rules.export');
        Route::patch('/rules/{rule}', [Admin\RuleController::class, 'update'])->name('rules.update');
        Route::get('/templates', [Admin\TemplateController::class, 'index'])->name('templates.index');
        Route::post('/templates', [Admin\TemplateController::class, 'store'])->name('templates.store');
        Route::get('/templates/{template}', [Admin\TemplateController::class, 'show'])->name('templates.show');
        Route::get('/templates/{template}/export', [Admin\TemplateController::class, 'export'])->name('templates.export');
        Route::post('/templates/{template}/activate', [Admin\TemplateController::class, 'activate'])->name('templates.activate');
        Route::post('/templates/preview', [Admin\TemplateController::class, 'preview'])->name('templates.preview');
        // FR-ADM-02: log aktivitas, hanya baca.
        Route::get('/audit', [Admin\AuditLogController::class, 'index'])->name('audit.index');
        Route::get('/users', [Admin\UserController::class, 'index'])->name('users.index');
        Route::post('/users', [Admin\UserController::class, 'store'])->name('users.store');
        Route::patch('/users/{user}', [Admin\UserController::class, 'update'])->name('users.update');
        Route::post('/users/{user}/deactivate', [Admin\UserController::class, 'deactivate'])->name('users.deactivate');
        Route::post('/users/{user}/reset-password', [Admin\UserController::class, 'resetPassword'])->name('users.reset-password');
    });
});

require __DIR__.'/auth.php';
