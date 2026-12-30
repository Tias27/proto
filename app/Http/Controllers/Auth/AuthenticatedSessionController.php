<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\Auth\IpLogin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    public function create(Request $request, IpLogin $ipLogin): View
    {
        // Setelah logout, hitung mundur masuk otomatis tidak dijalankan agar pengguna bisa berganti akun.
        return view('auth.login', [
            'ipUser' => $ipLogin->userFor($request->ip()),
            'ipCountdown' => $request->session()->get('ip_skip') ? 0 : max(0, (int) config('ip_login.countdown')),
        ]);
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        // DESIGN 12.1: regenerasi ID sesi setelah login.
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /** FR-AUT-02: logout menghapus sesi di server. */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'Anda telah keluar.')->with('ip_skip', true);
    }
}
