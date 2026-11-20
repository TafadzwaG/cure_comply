<?php

namespace Tests\Feature;

use App\Enums\DpiaRiskLevel;
use App\Models\Department;
use App\Models\Dpia;
use App\Models\EmployeeProfile;
use App\Models\ExportRequest;
use App\Models\Tenant;
use App\Models\User;
use App\Services\CurrentTenantResolver;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DpiaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Storage::fake('private');
    }

    private function user(string $role = 'company_admin', ?Tenant $tenant = null): User
    {
        $tenant ??= Tenant::factory()->create(['status' => 'active']);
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

    /**
     * Act as a user with their tenant resolved. The resolver is a singleton, so in tests it would
     * otherwise keep the tenant of whichever user was created last.
     */
    private function as(User $user): static
    {
        app(CurrentTenantResolver::class)->set($user->tenant);

        return $this->actingAs($user);
    }

    private function createDpia(User $user, string $title = 'Biometric attendance system'): Dpia
    {
        $this->actingAs($user)->post('/dpias', ['title' => $title])->assertRedirect();

        return Dpia::query()->latest('id')->firstOrFail();
    }

    private function screening(string $answer = 'no', array $overrides = []): array
    {
        $answers = collect(config('dpia.screening'))->mapWithKeys(fn ($q) => [$q['key'] => $answer])->all();

        return [...$answers, ...$overrides];
    }

    /** Fill every required answer; "Yes" also reveals and fills the conditional follow-ups. */
    private function completeData(): array
    {
        $data = [];
        foreach (config('dpia.sections') as $section) {
            foreach ($section['fields'] as $field) {
                $data[$field['key']] = match ($field['type']) {
                    'select' => $field['options'][0],
                    'multiselect' => [$field['options'][0]],
                    default => 'Example answer for '.$field['key'],
                };
            }
        }

        return $data;
    }

    private function risk(array $overrides = []): array
    {
        return [
            'title' => 'Unauthorised access to biometric templates',
            'impact_on_individuals' => 'Identity theft and loss of trust',
            'likelihood' => 4,
            'severity' => 5,
            'mitigation' => 'Encryption at rest and role-based access',
            'owner' => 'IT manager',
            'residual_likelihood' => 2,
            'residual_severity' => 3,
            'status' => 'open',
            ...$overrides,
        ];
    }

    /** Create a DPIA, screen it in, complete it and add one risk. Returns it at the given version. */
    private function readyDpia(User $owner, array $risk = []): Dpia
    {
        $dpia = $this->createDpia($owner);
        $this->actingAs($owner)->post("/dpias/{$dpia->id}/screening", ['version' => 1, 'answers' => $this->screening('no', ['sensitive_data' => 'yes'])])->assertSessionHasNoErrors();
        $this->patch("/dpias/{$dpia->id}", ['version' => 2, 'data' => $this->completeData()])->assertSessionHasNoErrors();
        $this->post("/dpias/{$dpia->id}/risks", ['version' => 3, ...$this->risk($risk)])->assertSessionHasNoErrors();

        return $dpia->fresh();
    }

    public function test_risk_bands_follow_the_score_thresholds(): void
    {
        $this->assertSame(DpiaRiskLevel::Low, DpiaRiskLevel::fromScore(1));
        $this->assertSame(DpiaRiskLevel::Low, DpiaRiskLevel::fromScore(4));
        $this->assertSame(DpiaRiskLevel::Medium, DpiaRiskLevel::fromScore(5));
        $this->assertSame(DpiaRiskLevel::Medium, DpiaRiskLevel::fromScore(9));
        $this->assertSame(DpiaRiskLevel::High, DpiaRiskLevel::fromScore(10));
        $this->assertSame(DpiaRiskLevel::High, DpiaRiskLevel::fromScore(16));
        $this->assertSame(DpiaRiskLevel::Critical, DpiaRiskLevel::fromScore(20));
        $this->assertSame(DpiaRiskLevel::Critical, DpiaRiskLevel::fromScore(25));
        $this->assertSame(DpiaRiskLevel::High, DpiaRiskLevel::highest([DpiaRiskLevel::Low, null, DpiaRiskLevel::High, DpiaRiskLevel::Medium]));
        $this->assertNull(DpiaRiskLevel::highest([]));
    }

    public function test_company_admin_creates_a_dpia_with_a_tenant_reference_and_sees_it_in_the_register(): void
    {
        $user = $this->user();
        $dpia = $this->createDpia($user);

        $this->assertSame($user->tenant_id, $dpia->tenant_id);
        $this->assertSame('screening', $dpia->status);
        $this->assertSame(sprintf('DPIA-%s-001', now()->format('Y')), $dpia->reference);
        $this->assertSame($user->id, $dpia->owner_id);
        $this->assertSame(sprintf('DPIA-%s-002', now()->format('Y')), $this->createDpia($user, 'Second')->reference);

        $this->get("/dpias/{$dpia->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('dpias/show')
            ->has('sections', count(config('dpia.sections')))
            ->has('screeningQuestions', count(config('dpia.screening')))
            ->where('abilities.manage', true)
            ->where('abilities.review', false));
        $this->get('/dpias')->assertOk()->assertInertia(fn (Assert $page) => $page->component('dpias/index')->has('dpias.data', 2)->where('stats.in_progress', 2));
    }

    public function test_screening_requires_every_answer_and_a_reason_when_not_required(): void
    {
        $user = $this->user();
        $dpia = $this->createDpia($user);

        $this->post("/dpias/{$dpia->id}/screening", ['version' => 1, 'answers' => ['sensitive_data' => 'no']])->assertSessionHasErrors('answers');
        $this->post("/dpias/{$dpia->id}/screening", ['version' => 1, 'answers' => $this->screening('no')])->assertSessionHasErrors('justification');

        $this->post("/dpias/{$dpia->id}/screening", ['version' => 1, 'answers' => $this->screening('no'), 'justification' => 'Only business contact details.'])->assertSessionHasNoErrors();
        $dpia->refresh();
        $this->assertSame('not_required', $dpia->status);
        $this->assertSame('not_required', $dpia->screening_outcome);

        $this->post("/dpias/{$dpia->id}/transition", ['version' => 2, 'action' => 'reopen'])->assertSessionHasErrors('notes');
        $this->post("/dpias/{$dpia->id}/transition", ['version' => 2, 'action' => 'reopen', 'notes' => 'Scope now includes ID numbers'])->assertSessionHasNoErrors();
        $this->assertSame('screening', $dpia->fresh()->status);

        $this->post("/dpias/{$dpia->id}/screening", ['version' => 3, 'answers' => $this->screening('no', ['cross_border' => 'yes'])])->assertSessionHasNoErrors();
        $dpia->refresh();
        $this->assertSame('draft', $dpia->status);
        $this->assertSame('required', $dpia->screening_outcome);
        $this->assertSame('yes', $dpia->screening['cross_border']);
    }

    public function test_risks_drive_the_overall_inherent_and_residual_levels(): void
    {
        $user = $this->user();
        $dpia = $this->readyDpia($user);
        $this->assertSame(DpiaRiskLevel::Critical, $dpia->inherent_risk_level);
        $this->assertSame(DpiaRiskLevel::Medium, $dpia->residual_risk_level);

        // A second risk without residual ratings keeps its inherent level as residual.
        $this->post("/dpias/{$dpia->id}/risks", ['version' => $dpia->version, ...$this->risk(['likelihood' => 3, 'severity' => 4, 'residual_likelihood' => null, 'residual_severity' => null])])->assertSessionHasNoErrors();
        $dpia->refresh();
        $this->assertSame(DpiaRiskLevel::High, $dpia->residual_risk_level);

        $risk = $dpia->risks()->reorder()->latest("id")->first();
        $this->patch("/dpias/{$dpia->id}/risks/{$risk->id}", ['version' => $dpia->version, ...$this->risk(['likelihood' => 3, 'severity' => 4, 'residual_likelihood' => 1, 'residual_severity' => 2])])->assertSessionHasNoErrors();
        $this->assertSame(DpiaRiskLevel::Medium, $dpia->fresh()->residual_risk_level);

        $this->post("/dpias/{$dpia->id}/risks", ['version' => $dpia->fresh()->version, ...$this->risk(['likelihood' => 6, 'residual_likelihood' => 2, 'residual_severity' => null])])
            ->assertSessionHasErrors(['likelihood', 'residual_severity']);

        $this->delete("/dpias/{$dpia->id}/risks/{$risk->id}", ['version' => $dpia->fresh()->version])->assertSessionHasNoErrors();
        $this->assertSame(1, $dpia->risks()->count());
    }

    public function test_review_needs_complete_answers_and_a_risk_and_locks_editing(): void
    {
        $user = $this->user();
        $dpia = $this->createDpia($user);
        $this->post("/dpias/{$dpia->id}/screening", ['version' => 1, 'answers' => $this->screening('yes')])->assertSessionHasNoErrors();

        $this->post("/dpias/{$dpia->id}/transition", ['version' => 2, 'action' => 'send_review'])
            ->assertSessionHasErrors(['data.system_name', 'data.conclusion', 'risks']);

        // Conditional answers are cleared when their condition no longer applies.
        $data = [...$this->completeData(), 'shares_with_third_parties' => 'No', 'status' => 'approved'];
        $this->patch("/dpias/{$dpia->id}", ['version' => 2, 'data' => $data])->assertSessionHasNoErrors();
        $dpia->refresh();
        $this->assertSame('', $dpia->data['third_party_list']);
        $this->assertArrayNotHasKey('status', $dpia->data);
        $this->assertSame('draft', $dpia->status);

        $this->post("/dpias/{$dpia->id}/risks", ['version' => 3, ...$this->risk()])->assertSessionHasNoErrors();
        $this->post("/dpias/{$dpia->id}/transition", ['version' => 4, 'action' => 'send_review'])->assertSessionHasNoErrors();
        $this->assertSame('in_review', $dpia->fresh()->status);

        $this->patch("/dpias/{$dpia->id}", ['version' => 5, 'data' => $this->completeData()])->assertSessionHasErrors('status');
        $this->post("/dpias/{$dpia->id}/risks", ['version' => 5, ...$this->risk()])->assertSessionHasErrors('status');
    }

    public function test_reviewer_approves_and_high_residual_risk_needs_acceptance(): void
    {
        $owner = $this->user();
        $reviewer = $this->user('reviewer', $owner->tenant);
        $dpia = $this->readyDpia($owner, ['residual_likelihood' => 4, 'residual_severity' => 4]);
        $this->actingAs($owner)->post("/dpias/{$dpia->id}/transition", ['version' => $dpia->version, 'action' => 'send_review'])->assertSessionHasNoErrors();
        $dpia->refresh();

        // The company admin cannot approve their own DPIA.
        $this->post("/dpias/{$dpia->id}/transition", ['version' => $dpia->version, 'action' => 'approve'])->assertForbidden();

        $this->actingAs($reviewer)->get('/dpias?status=in_review')->assertInertia(fn (Assert $page) => $page->has('dpias.data', 1));
        $this->post("/dpias/{$dpia->id}/transition", ['version' => $dpia->version, 'action' => 'approve'])->assertSessionHasErrors('accepted_risk_justification');
        $this->post("/dpias/{$dpia->id}/transition", [
            'version' => $dpia->version, 'action' => 'approve', 'accepted_risk_justification' => 'Business critical; compensating controls in place.',
        ])->assertSessionHasNoErrors();

        $dpia->refresh();
        $this->assertSame('approved', $dpia->status);
        $this->assertTrue($dpia->regulator_consultation);
        $this->assertSame($reviewer->id, $dpia->reviewed_by);
        $this->assertSame(now()->addYear()->toDateString(), $dpia->next_review_at->toDateString());

        // Reopening starts a new revision and clears the approval.
        $this->actingAs($owner)->post("/dpias/{$dpia->id}/transition", ['version' => $dpia->version, 'action' => 'reopen', 'notes' => 'Annual review'])->assertSessionHasNoErrors();
        $dpia->refresh();
        $this->assertSame('draft', $dpia->status);
        $this->assertSame(2, $dpia->revision);
        $this->assertNull($dpia->approved_at);
        $this->assertFalse($dpia->regulator_consultation);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => Dpia::class, 'entity_id' => $dpia->id, 'action' => 'dpia_approve']);
    }

    public function test_return_requires_notes_and_reopens_editing(): void
    {
        $owner = $this->user();
        $reviewer = $this->user('reviewer', $owner->tenant);
        $dpia = $this->readyDpia($owner);
        $this->actingAs($owner)->post("/dpias/{$dpia->id}/transition", ['version' => $dpia->version, 'action' => 'send_review'])->assertSessionHasNoErrors();
        $dpia->refresh();

        $this->actingAs($reviewer)->post("/dpias/{$dpia->id}/transition", ['version' => $dpia->version, 'action' => 'return'])->assertSessionHasErrors('notes');
        $this->post("/dpias/{$dpia->id}/transition", ['version' => $dpia->version, 'action' => 'return', 'notes' => 'Describe the retention period.'])->assertSessionHasNoErrors();
        $dpia->refresh();
        $this->assertSame('returned', $dpia->status);

        // Medium residual risk approves without an acceptance note.
        $this->actingAs($owner)->post("/dpias/{$dpia->id}/transition", ['version' => $dpia->version, 'action' => 'send_review'])->assertSessionHasNoErrors();
        $this->actingAs($reviewer)->post("/dpias/{$dpia->id}/transition", ['version' => $dpia->fresh()->version, 'action' => 'approve'])->assertSessionHasNoErrors();
        $this->assertFalse($dpia->fresh()->regulator_consultation);
    }

    public function test_stale_versions_are_rejected(): void
    {
        $user = $this->user();
        $dpia = $this->readyDpia($user);
        $this->patch("/dpias/{$dpia->id}", ['version' => 1, 'title' => 'Overwritten'])->assertSessionHasErrors('version');
        $this->assertSame('Biometric attendance system', $dpia->fresh()->title);
    }

    public function test_tenant_isolation_and_role_access(): void
    {
        $owner = $this->user();
        $dpia = $this->readyDpia($owner);
        $foreign = $this->user();
        $employee = $this->user('employee', $owner->tenant);
        $foreignReviewer = $this->user('reviewer');

        $this->as($foreign)->get('/dpias')->assertOk()->assertInertia(fn (Assert $page) => $page->has('dpias.data', 0)->where('stats.total', 0));
        $this->get("/dpias/{$dpia->id}")->assertNotFound();
        $this->patch("/dpias/{$dpia->id}", ['version' => $dpia->version, 'title' => 'x'])->assertNotFound();

        $this->as($foreignReviewer)->post("/dpias/{$dpia->id}/transition", ['version' => $dpia->version, 'action' => 'approve'])->assertNotFound();

        $this->as($employee)->get('/dpias')->assertForbidden();
        $this->get("/dpias/{$dpia->id}")->assertForbidden();
        $this->post('/dpias', ['title' => 'Mine'])->assertForbidden();

        $this->as($owner)->post('/dpias', ['title' => 'Other tenant', 'tenant_id' => $foreign->tenant_id])->assertSessionHasErrors('tenant_id');
    }

    public function test_attachments_are_private_to_the_tenant(): void
    {
        $owner = $this->user();
        $dpia = $this->readyDpia($owner);
        $this->post("/dpias/{$dpia->id}/attachments", ['version' => $dpia->version, 'file' => UploadedFile::fake()->create('data-flow.pdf', 120, 'application/pdf')])->assertSessionHasNoErrors();
        $file = $dpia->attachments()->firstOrFail();
        Storage::disk('private')->assertExists($file->path);
        $this->get("/dpias/{$dpia->id}/attachments/{$file->id}")->assertOk();

        $this->post("/dpias/{$dpia->id}/attachments", ['version' => $dpia->fresh()->version, 'file' => UploadedFile::fake()->create('script.exe', 10)])->assertSessionHasErrors('file');
        $this->actingAs($this->user())->get("/dpias/{$dpia->id}/attachments/{$file->id}")->assertNotFound();
    }

    public function test_pdf_and_register_exports_are_queued_for_users_who_can_export(): void
    {
        $owner = $this->user();
        $dpia = $this->readyDpia($owner);

        $this->get("/dpias/{$dpia->id}/pdf")->assertRedirect();
        $pdf = ExportRequest::query()->where('source', 'dpias.pdf')->firstOrFail();
        $this->assertSame('completed', $pdf->status, (string) $pdf->error_message);
        Storage::disk('private')->assertExists($pdf->file_path);
        $this->assertStringStartsWith('%PDF', Storage::disk('private')->get($pdf->file_path));

        Queue::fake();
        $this->get('/dpias?export=xlsx')->assertRedirect();
        $register = ExportRequest::query()->where('source', 'dpias.index')->firstOrFail();
        $this->assertSame($dpia->reference, $register->payload['rows'][0][0]);

        $reviewer = $this->user('reviewer', $owner->tenant);
        $this->actingAs($reviewer)->get("/dpias/{$dpia->id}/pdf")->assertForbidden();
        $this->get('/dpias?export=xlsx')->assertForbidden();
    }

    public function test_only_early_stage_dpias_can_be_deleted(): void
    {
        $owner = $this->user();
        $dpia = $this->readyDpia($owner);
        $this->post("/dpias/{$dpia->id}/transition", ['version' => $dpia->version, 'action' => 'send_review'])->assertSessionHasNoErrors();
        $this->delete("/dpias/{$dpia->id}")->assertForbidden();

        $draft = $this->createDpia($owner, 'Throwaway');
        $this->delete("/dpias/{$draft->id}")->assertRedirect('/dpias');
        $this->assertSoftDeleted($draft);
    }
}
