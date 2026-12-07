<?php

namespace Tests\Feature;

use App\Models\Dpia;
use App\Models\Tenant;
use App\Models\User;
use App\Services\DpiaFormService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SampleDpiaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SampleDpiaSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_one_complete_sample_dpia_per_active_workspace_once(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $triangle = Tenant::factory()->create(['status' => 'active', 'name' => 'Triangle Limited']);
        $hippo = Tenant::factory()->create(['status' => 'active', 'name' => 'Hippo Valley Estates']);
        Tenant::factory()->create(['status' => 'suspended']);
        $admin = User::factory()->forTenant($triangle)->create();
        $admin->assignRole('company_admin');

        $this->seed(SampleDpiaSeeder::class);
        $this->seed(SampleDpiaSeeder::class);

        $dpias = Dpia::withoutGlobalScopes()->with('risks')->orderBy('tenant_id')->get();
        $this->assertCount(2, $dpias);

        [$first, $second] = $dpias;
        $this->assertSame([$triangle->id, $hippo->id], [$first->tenant_id, $second->tenant_id]);
        $this->assertSame('approved', $first->status);
        $this->assertSame($admin->id, $first->owner_id);
        $this->assertSame('in_review', $second->status);
        $this->assertNotSame($first->title, $second->title);

        foreach ($dpias as $dpia) {
            $this->assertSame([], app(DpiaFormService::class)->missing($dpia), 'Sample DPIA has unanswered required questions.');
            $this->assertCount(3, $dpia->risks);
            $this->assertSame('high', $dpia->inherent_risk_level->value);
            $this->assertSame('medium', $dpia->residual_risk_level->value);
            $this->assertStringStartsWith('DPIA-', $dpia->reference);
        }
    }
}
