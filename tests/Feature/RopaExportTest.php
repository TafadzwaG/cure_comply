<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\EmployeeProfile;
use App\Models\ProcessingActivity;
use App\Models\Tenant;
use App\Models\User;
use App\Services\CurrentTenantResolver;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RopaExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_company_admin_downloads_the_register_directly_as_xlsx(): void
    {
        $tenant = Tenant::factory()->create(['status' => 'active']);
        app(CurrentTenantResolver::class)->set($tenant);
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole('company_admin');
        EmployeeProfile::factory()->create([
            'tenant_id' => $tenant->id, 'user_id' => $user->id,
            'department_id' => Department::factory()->create(['tenant_id' => $tenant->id])->id,
        ]);
        ProcessingActivity::create(['tenant_id' => $tenant->id, 'reference' => 'PA-1', 'name' => 'Payroll', 'status' => 'draft']);

        $response = $this->actingAs($user)->get('/processing-activities?export=xlsx');

        $response->assertOk();
        $this->assertStringContainsString('spreadsheetml', $response->headers->get('content-type'));
    }
}
