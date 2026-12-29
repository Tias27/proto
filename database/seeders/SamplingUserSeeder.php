<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

/**
 * FR-USR-03: akun sampling untuk lingkungan lokal (2–3 pentester).
 * Kata sandi diambil dari SEED_DEFAULT_PASSWORD di .env, tidak disimpan di repositori.
 * Di production, akun dibuat lewat menu Admin, bukan seeder.
 */
class SamplingUserSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('SamplingUserSeeder tidak boleh dijalankan di production. Buat akun lewat menu Admin.');
        }
        $password = env('SEED_DEFAULT_PASSWORD');
        if (! $password) {
            throw new RuntimeException('Isi SEED_DEFAULT_PASSWORD di .env sebelum menjalankan seeder.');
        }
        // Kata sandi sampling tetap harus memenuhi aturan kata sandi aplikasi.
        // Nilai yang memuat # wajib diberi tanda kutip di .env, karena # tanpa kutip dibaca sebagai komentar.
        $check = Validator::make(['password' => $password], ['password' => [Password::defaults()]]);
        if ($check->fails()) {
            throw new RuntimeException('SEED_DEFAULT_PASSWORD tidak memenuhi aturan kata sandi (minimal 10 karakter, huruf besar dan kecil, angka). '
                .'Jika nilainya memuat #, beri tanda kutip di .env.');
        }

        $accounts = [
            ['Admin Sistem', 'admin@proto.test', Role::Admin],
            ['Reviewer Satu', 'reviewer1@proto.test', Role::Reviewer],
            ['Reviewer Dua', 'reviewer2@proto.test', Role::Reviewer],
            ['Pentester Satu', 'pentester1@proto.test', Role::Pentester],
            ['Pentester Dua', 'pentester2@proto.test', Role::Pentester],
            ['Pentester Tiga', 'pentester3@proto.test', Role::Pentester],
        ];

        foreach ($accounts as [$name, $email, $role]) {
            User::updateOrCreate(['email' => $email], [
                'name' => $name,
                'role' => $role,
                'is_active' => true,
                'password' => $password,
                'must_change_password' => false,
            ]);
        }
    }
}
