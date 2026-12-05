<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Production data comes from your migrated ClinicConnect database, never from seeders.
     * Demo data (fictional people only) is created in local/testing environments only.
     */
    public function run(): void
    {
        $this->call(LocationSeeder::class);   // reference data: safe in every environment (idempotent)

        if (app()->environment(['local', 'testing'])) {
            $this->call(DemoDataSeeder::class);
            $this->call(ClinicalReferenceDemoSeeder::class);   // limited, illustrative interaction data (see the class docblock)
        }
    }
}
