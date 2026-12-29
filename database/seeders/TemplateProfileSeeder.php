<?php

namespace Database\Seeders;

use App\Models\TemplateProfile;
use App\Services\Extraction\TemplateConfig;
use Illuminate\Database\Seeder;

/**
 * Profil template awal berlabel DUMMY (FR-EXT-07, T-03). Disusun dari format finding dummy yang diberikan pengguna,
 * bukan standar perusahaan. Ganti dengan versi baru lewat menu Admin setelah laporan contoh asli tersedia (Q-01).
 */
class TemplateProfileSeeder extends Seeder
{
    public function run(): void
    {
        if (TemplateProfile::exists()) {
            return; // jangan menimpa profil yang sudah diatur Admin
        }
        TemplateProfile::create([
            'name' => 'Format Finding Dummy',
            'version' => 1,
            'config' => TemplateConfig::dummyDefault(),
            'is_active' => true,
            'is_dummy' => true,
        ]);
    }
}
