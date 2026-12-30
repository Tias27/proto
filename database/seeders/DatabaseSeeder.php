<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            SamplingUserSeeder::class,
            TemplateProfileSeeder::class,
            KbDummySeeder::class,
            ValidationRuleSeeder::class,
        ]);
    }
}
