<?php

namespace App\Http\Middleware;

use App\Services\Workflow\ReportWorkflow;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

// FR-USR-01: akun nonaktif tidak bisa memakai sesi yang sudah ada. Role dibaca ulang dari database
// pada setiap request, sehingga perubahan role berlaku pada request berikutnya (FR-USR-02).
// Akun reviewer juga dikeluarkan bila tahap reviewer dimatikan.
class EnsureActiveUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && ! $user->is_active) {
            return $this->signOut($request, 'Sesi Anda telah berakhir. Silakan login kembali.');
        }
        // Tahap reviewer dimatikan (config workflow.review_enabled): akun reviewer tidak dapat dipakai.
        if ($user?->isReviewer() && ! ReportWorkflow::reviewEnabled()) {
            return $this->signOut($request, 'Peran reviewer tidak aktif. Aplikasi berjalan tanpa tahap review.');
        }

        return $next($request);
    }

    private function signOut(Request $request, string $message): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', $message);
    }
}
