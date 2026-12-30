<?php

namespace Database\Seeders;

use App\Services\Validation\RuleEngine;
use Illuminate\Database\Seeder;

/**
 * Aturan klasifikasi default PRD 15.1, berlabel USULAN (BR-12) sampai standar perusahaan diberikan (T-02).
 * Aturan yang sudah ada (termasuk yang diubah Admin) tidak ditimpa.
 */
class ValidationRuleSeeder extends Seeder
{
    public function run(RuleEngine $rules): void
    {
        $created = $rules->seedDefaults();
        $this->command?->info("Aturan validasi baru: {$created}.");
    }
}
