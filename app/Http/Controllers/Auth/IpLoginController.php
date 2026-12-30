<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\IpLogin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Masuk dari IP terdaftar. Dikirim lewat POST + CSRF agar tidak bisa dipicu dari situs lain. */
class IpLoginController extends Controller
{
    public function __invoke(Request $request, IpLogin $ipLogin, AuditLogger $audit): RedirectResponse
    {
        $user = $ipLogin->userFor($request->ip());
        abort_if(! $user, 403, 'IP ini tidak terdaftar untuk masuk otomatis.');

        Auth::login($user);
        // DESIGN 12.1: regenerasi ID sesi setelah login.
        $request->session()->regenerate();
        $audit->log('auth.login_ip', $user, after: ['method' => 'ip_whitelist'], actorId: $user->id);

        return redirect()->intended(route('dashboard', absolute: false));
    }
}
