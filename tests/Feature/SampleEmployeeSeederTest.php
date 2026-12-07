<?php

namespace Tests\Feature;

use App\Models\EmployeeProfile;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SampleEmployeeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SampleEmployeeSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_five_complete_employees_per_active_workspace_once(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $triangle = Tenant::factory()->create(['status' => 'active', 'name' => 'Triangle Limited (Zimbabwe)']);
        $hippo = Tenant::factory()->create(['status' => 'active', 'name' => 'Hippo Valley Estates Limited (Zimbabwe)']);
        Tenant::factory()->create(['status' => 'suspended']);

        $this->seed(SampleEmployeeSeeder::class);
        $this->seed(SampleEmployeeSeeder::class);

        foreach ([$triangle, $hippo] as $tenant) {
            $users = User::query()->where('tenant_id', $tenant->id)->with('employeeProfile')->get();

            $this->assertCount(5, $users);
            foreach ($users as $user) {
                $this->assertTrue($user->hasRole('employee'));
                $this->assertFalse($user->requiresProfileCompletion(), "{$user->email} would be sent to complete their profile.");
                $this->assertStringEndsWith('.test', $user->email);
                $this->assertSame($tenant->id, $user->employeeProfile->department->tenant_id);
            }
        }

        $this->assertSame('tendai.moyo@triangle-limited.test', User::query()->where('tenant_id', $triangle->id)->orderBy('id')->value('email'));
        $this->assertSame(10, EmployeeProfile::query()->count());
    }

    public function test_super_admin_can_impersonate_a_seeded_employee(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        Tenant::factory()->create(['status' => 'active', 'name' => 'Triangle Limited (Zimbabwe)']);
        $this->seed(SampleEmployeeSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $employee = User::query()->where('email', 'tendai.moyo@triangle-limited.test')->firstOrFail();

        $this->actingAs($admin)->post(route('impersonation.start', $employee))->assertRedirect(route('dashboard'));
    }
}
