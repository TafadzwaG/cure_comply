<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            SuperAdminSeeder::class,
            FrameworkLibrarySeeder::class,
            PrivacyCureAssessmentFrameworkSeeder::class,
            TrainingLibrarySeeder::class,
            DocumentLibrarySeeder::class,
            DemoDataSeeder::class,
        ]);
    }
}
