<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\EmployeeProfile;
use App\Models\PotrazAssessment;
use App\Models\Tenant;
use App\Models\User;
use App\Services\CurrentTenantResolver;
use App\Services\PotrazAssessmentService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PotrazAssessmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function user(string $role = 'company_admin', ?Tenant $tenant = null): User
    {
        $tenant ??= Tenant::factory()->create(['status' => 'active', 'industry' => 'Financial services']);
        app(CurrentTenantResolver::class)->set($tenant);
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole($role);
        EmployeeProfile::factory()->create([
            'tenant_id' => $tenant->id, 'user_id' => $user->id,
            'department_id' => Department::factory()->create(['tenant_id' => $tenant->id])->id,
            'job_title' => 'Compliance officer', 'branch' => 'Harare', 'phone' => '+263771000321',
        ]);

        return $user;
    }

    /** Act as a user with their tenant resolved (the resolver is a singleton in tests). */
    private function as(User $user): static
    {
        app(CurrentTenantResolver::class)->set($user->tenant);

        return $this->actingAs($user);
    }

    private function create(User $user): PotrazAssessment
    {
        $this->as($user)->post('/potraz-assessments')->assertRedirect();

        return PotrazAssessment::query()->latest('id')->firstOrFail();
    }

    private function answers(string $answer = 'yes'): array
    {
        return collect(app(PotrazAssessmentService::class)->itemKeys())
            ->mapWithKeys(fn ($key) => [$key => ['answer' => $answer, 'remarks' => 'Sighted']])
            ->all();
    }

    private function payload(PotrazAssessment $assessment, array $overrides = []): array
    {
        return [
            'version' => $assessment->fresh()->version,
            'controller_name' => 'Example Holdings',
            'sector' => 'Financial services',
            'assessment_date' => '2026-11-20',
            'assessment_type' => 'routine',
            'method' => 'onsite',
            'assessors' => 'A. Assessor',
            'signatory_name' => 'A. Assessor',
            'signed_on' => '2026-11-20',
            'answers' => $this->answers(),
            'findings' => [],
            ...$overrides,
        ];
    }

    public function test_scoring_excludes_not_applicable_and_uses_real_maximums(): void
    {
        $service = app(PotrazAssessmentService::class);
        $answers = $this->answers('yes');
        // Data subject rights: Yes, Partial, N/A => 3 of 4 points (75%).
        $answers['rights_procedures']['answer'] = 'yes';
        $answers['rights_timelines']['answer'] = 'partial';
        $answers['rights_records']['answer'] = 'na';
        // Cross-border: all N/A => no maximum, no percentage.
        foreach (['xb_authorisation', 'xb_safeguards', 'xb_informed'] as $key) {
            $answers[$key]['answer'] = 'na';
        }
        $answers['gov_policy']['answer'] = 'no';

        $score = $service->score($answers);

        $this->assertSame(10, $score['sections']['governance']['max']);
        $this->assertSame(8, $score['sections']['governance']['scored']);
        $this->assertSame(4, $score['sections']['rights']['max']);
        $this->assertSame(3, $score['sections']['rights']['scored']);
        $this->assertSame(75.0, $score['sections']['rights']['percent']);
        $this->assertSame(0, $score['sections']['cross_border']['max']);
        $this->assertNull($score['sections']['cross_border']['percent']);
        $this->assertSame('compliant', $score['sections']['cross_border']['suggested_status']);
        $this->assertSame(8, $score['sections']['security']['max']);
        // 29 items - 4 N/A = 25 applicable => max 50; scored 50 - 2 (No) - 1 (Partial) = 47.
        $this->assertSame(50, $score['max']);
        $this->assertSame(47, $score['scored']);
        $this->assertSame(94.0, $score['percent']);
        $this->assertSame('Fully Compliant', $score['legend']);

        $this->assertSame('Substantially Compliant (Minor Improvements Needed)', $service->legendFor(70));
        $this->assertSame('Partially Compliant (Significant Improvements Needed)', $service->legendFor(69.9));
        $this->assertSame('Non-Compliant (Urgent Action Required)', $service->legendFor(49.9));
    }

    public function test_company_admin_creates_a_prefilled_assessment(): void
    {
        $user = $this->user();
        $assessment = $this->create($user);

        $this->assertSame($user->tenant->name, $assessment->controller_name);
        $this->assertSame('Financial services', $assessment->sector);
        $this->assertSame(sprintf('POTRAZ-%s-001', now()->format('Y')), $assessment->reference);
        $this->assertCount(29, $assessment->answers);
        $this->assertSame('draft', $assessment->status);

        $this->get("/potraz-assessments/{$assessment->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('potraz-assessments/show')
            ->has('sections', 8)
            ->where('abilities.update', true)
            ->has('missing.answers'));
        $this->get('/potraz-assessments')->assertOk()->assertInertia(fn (Assert $page) => $page->has('assessments.data', 1)->where('stats.draft', 1));
    }

    public function test_saving_normalises_answers_and_rejects_invalid_values(): void
    {
        $user = $this->user();
        $assessment = $this->create($user);

        $answers = [...$this->answers('partial'), 'unknown_item' => ['answer' => 'yes', 'remarks' => 'x']];
        $this->put("/potraz-assessments/{$assessment->id}", $this->payload($assessment, ['answers' => $answers]))->assertSessionHasNoErrors();
        $assessment->refresh();
        $this->assertArrayNotHasKey('unknown_item', $assessment->answers);
        $this->assertSame(50.0, $assessment->overall_score);

        $bad = $this->answers();
        $bad['gov_dpo']['answer'] = 'maybe';
        $this->put("/potraz-assessments/{$assessment->id}", $this->payload($assessment, ['answers' => $bad]))->assertSessionHasErrors('answers.gov_dpo.answer');
        $this->put("/potraz-assessments/{$assessment->id}", $this->payload($assessment, ['version' => 1]))->assertSessionHasErrors('version');
    }

    public function test_completion_requires_every_answer_and_locks_until_reopened(): void
    {
        $user = $this->user();
        $assessment = $this->create($user);

        $partial = $this->answers();
        $partial['risk_mitigated']['answer'] = null;
        $this->put("/potraz-assessments/{$assessment->id}", $this->payload($assessment, ['answers' => $partial, 'signatory_name' => null]))->assertSessionHasNoErrors();
        $this->post("/potraz-assessments/{$assessment->id}/complete", ['version' => $assessment->fresh()->version])
            ->assertSessionHasErrors(['answers', 'signatory_name']);

        $this->put("/potraz-assessments/{$assessment->id}", $this->payload($assessment))->assertSessionHasNoErrors();
        $this->post("/potraz-assessments/{$assessment->id}/complete", ['version' => $assessment->fresh()->version])->assertSessionHasNoErrors();
        $assessment->refresh();
        $this->assertSame('completed', $assessment->status);
        $this->assertSame(100.0, $assessment->overall_score);
        $this->assertSame($user->id, $assessment->completed_by);

        $this->put("/potraz-assessments/{$assessment->id}", $this->payload($assessment))->assertSessionHasErrors('status');
        $this->delete("/potraz-assessments/{$assessment->id}")->assertForbidden();

        $this->post("/potraz-assessments/{$assessment->id}/reopen", ['version' => $assessment->version])->assertSessionHasNoErrors();
        $this->assertSame('draft', $assessment->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => PotrazAssessment::class, 'entity_id' => $assessment->id, 'action' => 'potraz_assessment_completed']);
    }

    public function test_pdf_downloads_in_the_checklist_layout(): void
    {
        $user = $this->user();
        $assessment = $this->create($user);
        $this->put("/potraz-assessments/{$assessment->id}", $this->payload($assessment))->assertSessionHasNoErrors();

        $response = $this->get("/potraz-assessments/{$assessment->id}/pdf");
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertStringContainsString('POTRAZ-Assessment-example-holdings', $response->headers->get('Content-Disposition'));
    }

    public function test_tenant_isolation_and_role_access(): void
    {
        $owner = $this->user();
        $assessment = $this->create($owner);
        $foreign = $this->user();
        $employee = $this->user('employee', $owner->tenant);
        $reviewer = $this->user('reviewer', $owner->tenant);

        $this->as($foreign)->get('/potraz-assessments')->assertOk()->assertInertia(fn (Assert $page) => $page->has('assessments.data', 0));
        $this->get("/potraz-assessments/{$assessment->id}")->assertNotFound();
        $this->get("/potraz-assessments/{$assessment->id}/pdf")->assertNotFound();

        $this->as($employee)->get('/potraz-assessments')->assertForbidden();
        $this->post('/potraz-assessments')->assertForbidden();

        // The reviewer (DPO) can conduct assessments for their own organisation.
        $this->as($reviewer)->get("/potraz-assessments/{$assessment->id}")->assertOk();
        $this->as($owner)->post('/potraz-assessments', ['tenant_id' => $foreign->tenant_id])->assertSessionHasErrors('tenant_id');
    }
}
