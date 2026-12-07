<?php

namespace Database\Seeders;

use App\Enums\UserStatus;
use App\Models\Department;
use App\Models\EmployeeProfile;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Five sample employees, with complete profiles, in each active workspace, so a super
 * admin can impersonate them for demos and testing. Accounts get a random password
 * nobody knows and emails on the reserved .test domain, so they cannot sign in or
 * receive mail. Safe to run again: existing emails are skipped.
 *
 *   php artisan db:seed --class=SampleEmployeeSeeder --force
 *
 * Uses no factories, because production installs without dev dependencies (Faker).
 */
class SampleEmployeeSeeder extends Seeder
{
    /** [first name, last name, job title, department, branch, employment type, risk level] */
    protected const PEOPLE = [
        ['Tendai', 'Moyo', 'Human Resources Officer', 'Human Resources', 'Head Office', 'full_time', 'medium'],
        ['Rudo', 'Chikwanha', 'Payroll Administrator', 'Finance', 'Head Office', 'full_time', 'high'],
        ['Farai', 'Ndlovu', 'Mill Shift Supervisor', 'Mill Operations', 'Sugar Mill', 'full_time', 'low'],
        ['Nyasha', 'Mutasa', 'Agronomist', 'Agriculture', 'Field Section 4', 'contract', 'low'],
        ['Tatenda', 'Sibanda', 'IT Support Technician', 'Information Technology', 'Head Office', 'full_time', 'medium'],
    ];

    public function run(): void
    {
        foreach (Tenant::query()->where('status', 'active')->orderBy('id')->get() as $tenant) {
            $created = DB::transaction(fn () => $this->seedTenant($tenant));
            $this->command?->info("{$tenant->name}: {$created} employee(s) added.");
        }
    }

    protected function seedTenant(Tenant $tenant): int
    {
        $domain = Str::slug(Str::before($tenant->name, '(')).'.test';
        $prefix = Str::upper(Str::substr(Str::slug($tenant->name, ''), 0, 3));
        $created = 0;

        foreach (self::PEOPLE as $index => [$first, $last, $title, $departmentName, $branch, $employment, $risk]) {
            $email = Str::lower("{$first}.{$last}@{$domain}");

            if (User::query()->where('email', $email)->exists()) {
                continue;
            }

            $department = Department::query()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'name' => $departmentName],
                ['status' => 'active'],
            );

            $user = User::query()->create([
                'tenant_id' => $tenant->id,
                'name' => "{$first} {$last}",
                'email' => $email,
                'password' => Hash::make(Str::random(48)),
                'status' => UserStatus::Active,
                'last_password_changed_at' => now(),
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();
            $user->assignRole('employee');

            EmployeeProfile::query()->create([
                'tenant_id' => $tenant->id,
                'user_id' => $user->id,
                'department_id' => $department->id,
                'job_title' => $title,
                'employment_type' => $employment,
                'start_date' => now()->subMonths(6 + $index * 9)->startOfMonth(),
                'risk_level' => $risk,
                'branch' => $branch,
                'employee_number' => sprintf('%s-%04d', $prefix, 1001 + $index),
                'phone' => sprintf('+263 77 %03d %04d', 100 + $tenant->id * 10 + $index, 2000 + $index * 137),
                'status' => UserStatus::Active,
            ]);

            $created++;
        }

        return $created;
    }
}
