<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// DESIGN 12.1: kata sandi sementara harus diganti saat login pertama.
class RequireFreshPassword
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->must_change_password) {
            if ($request->expectsJson()) {
                abort(403, 'Ganti kata sandi sementara terlebih dahulu.');
            }

            return redirect()->route('profile.edit')
                ->with('warning', 'Anda memakai kata sandi sementara. Ganti kata sandi terlebih dahulu untuk melanjutkan.');
        }

        return $next($request);
    }
}
