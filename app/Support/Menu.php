<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Route;

// DESIGN 18: menu per role. Tidak ada menu yang tidak bisa dipakai role tersebut.
class Menu
{
    /** @return list<array{label: string, route: string, icon: string, active: string}> */
    public static function for(User $user): array
    {
        $items = match ($user->role) {
            Role::Pentester => [
                ['Dashboard', 'dashboard', 'home', 'dashboard'],
                ['Laporan', 'reports.index', 'document', 'reports.index|reports.show|reports.revisions.*|reports.compare|reports.findings.*'],
                ['Unggah Laporan', 'reports.create', 'upload', 'reports.create'],
            ],
            Role::Reviewer => [
                ['Dashboard', 'dashboard', 'home', 'dashboard'],
                ['Antrean Review', 'review.index', 'queue', 'review.index|review.show|reports.*'],
                ['Riwayat Review', 'review.history', 'history', 'review.history'],
            ],
            Role::Admin => [
                ['Dashboard', 'dashboard', 'home', 'dashboard'],
                ['Laporan', 'admin.reports.index', 'document', 'admin.reports.*|reports.*'],
                ['Pengguna', 'admin.users.index', 'users', 'admin.users.*'],
                ['Knowledge Base', 'admin.kb.index', 'book', 'admin.kb.*'],
                ['Aturan', 'admin.rules.index', 'adjustments', 'admin.rules.*'],
                ['Template', 'admin.templates.index', 'template', 'admin.templates.*'],
                ['Log Aktivitas', 'admin.audit.index', 'list', 'admin.audit.*'],
                ['Status Sistem', 'admin.system', 'server', 'admin.system*'],
            ],
        };
        $items[] = ['Profil', 'profile.edit', 'user', 'profile.*'];

        return array_values(array_filter(array_map(fn ($i) => [
            'label' => $i[0], 'route' => $i[1], 'icon' => $i[2], 'active' => $i[3],
        ], $items), fn ($i) => Route::has($i['route'])));
    }
}
