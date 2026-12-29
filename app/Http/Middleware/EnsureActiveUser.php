<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

// FR-USR-01: akun nonaktif tidak bisa memakai sesi yang sudah ada. Role dibaca ulang dari database
// pada setiap request, sehingga perubahan role berlaku pada request berikutnya (FR-USR-02).
class EnsureActiveUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && ! $user->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('status', 'Sesi Anda telah berakhir. Silakan login kembali.');
        }

        return $next($request);
    }
}
