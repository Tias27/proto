<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Saklar tampilan ringkas/lengkap (preferensi tampilan, bukan fitur bisnis). Mode lengkap menampilkan istilah resmi,
 * semua kolom, dan rincian teknis; disimpan di sesi pengguna.
 */
class UiModeController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $request->validate(['detail' => ['required', 'boolean']]);
        $request->session()->put('ui.detail', $request->boolean('detail'));

        return back();
    }
}
