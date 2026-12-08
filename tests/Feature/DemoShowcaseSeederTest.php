<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\ComplianceSubmission;
use App\Models\CourseAssignment;
use App\Models\DataBreach;
use App\Models\DataSubjectRequest;
use App\Models\Dp1Application;
use App\Models\Dpia;
use App\Models\EvidenceFile;
use App\Models\Invitation;
use App\Models\LibraryFile;
use App\Models\PolicyAssignment;
use App\Models\PotrazAssessment;
use App\Models\ProcessingActivity;
use App\Models\Tenant;
use App\Models\TestAttempt;
use App\Models\User;
use App\Services\CurrentTenantResolver;
use App\Services\Dp1FormService;
use Database\Seeders\DemoShowcaseSeeder;
use Database\Seeders\FrameworkLibrarySeeder;
use Database\Seeders\PrivacyCureAssessmentFrameworkSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\TrainingLibrarySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DemoShowcaseSeederTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        Mail::fake();

        $this->seed([RolesAndPermissionsSeeder::class, FrameworkLibrarySeeder::class, PrivacyCureAssessmentFrameworkSeeder::class, TrainingLibrarySeeder::class]);
        $this->tenant = Tenant::factory()->create(['status' => 'active', 'name' => 'Triangle Limited (Zimbabwe)']);
        Tenant::factory()->create(['status' => 'suspended', 'name' => 'Dormant Co']);

        $this->seed(DemoShowcaseSeeder::class);
    }

    public function test_it_fills_every_module_for_active_workspaces_only_and_once(): void
    {
        $counts = fn () => collect([
            CourseAssignment::class, TestAttempt::class, ComplianceSubmission::class, EvidenceFile::class, LibraryFile::class, PolicyAssignment::class,
            Dpia::class, DataBreach::class, DataSubjectRequest::class, ProcessingActivity::class, PotrazAssessment::class, Dp1Application::class,
            Invitation::class, AppNotification::class,
        ])->mapWithKeys(fn ($model) => [class_basename($model) => $model::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->count()]);

        $first = $counts();
        foreach ($first as $module => $count) {
            $this->assertGreaterThan(0, $count, "{$module} was not seeded.");
        }

        $this->assertSame(['assigned', 'completed', 'in_progress', 'overdue'], CourseAssignment::query()->where('tenant_id', $this->tenant->id)->distinct()->orderBy('status')->pluck('status')->map(fn ($s) => $s->value)->all());
        $this->assertSame(['draft', 'in_review', 'scored'], ComplianceSubmission::query()->where('tenant_id', $this->tenant->id)->distinct()->orderBy('status')->pluck('status')->map(fn ($s) => $s->value)->all());
        $this->assertSame(['acknowledged', 'overdue', 'pending', 'viewed'], PolicyAssignment::query()->where('tenant_id', $this->tenant->id)->distinct()->orderBy('status')->pluck('status')->map(fn ($s) => $s->value)->all());

        // Seeded files exist, and the submitted DP1 would pass the app's own completeness check.
        foreach (LibraryFile::query()->where('tenant_id', $this->tenant->id)->get() as $file) {
            Storage::disk('private')->assertExists($file->file_path);
        }
        Storage::disk('private')->assertExists(EvidenceFile::query()->where('tenant_id', $this->tenant->id)->value('file_path'));
        $this->assertSame([], app(Dp1FormService::class)->missing(Dp1Application::query()->where('tenant_id', $this->tenant->id)->where('status', 'submitted')->firstOrFail()));

        // Nothing for the suspended workspace, no mail, and a second run adds nothing.
        $this->assertSame(0, CourseAssignment::query()->where('tenant_id', '!=', $this->tenant->id)->count());
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
        $this->seed(DemoShowcaseSeeder::class);
        $this->assertEquals($first, $counts());
    }

    public function test_seeded_pages_open_for_the_admin_and_a_learner(): void
    {
        app(CurrentTenantResolver::class)->set($this->tenant);
        $admin = User::query()->where('email', 'grace.mhlanga@triangle-limited.test')->firstOrFail();
        $learner = User::query()->where('email', 'tendai.moyo@triangle-limited.test')->firstOrFail();
        $scored = ComplianceSubmission::query()->where('tenant_id', $this->tenant->id)->where('status', 'scored')->firstOrFail();
        $completed = CourseAssignment::query()->where('assigned_to_user_id', $learner->id)->where('status', 'completed')->firstOrFail();

        $adminPages = [
            '/dashboard', '/assignments', '/courses', '/tests', '/submissions', "/submissions/{$scored->id}", '/evidence', '/policies', '/files',
            '/dpias', '/breaches', '/subject-requests', '/processing-activities', '/potraz-assessments',
            '/potraz-assessments/'.PotrazAssessment::query()->where('tenant_id', $this->tenant->id)->value('id'),
            '/dp1', '/dp1/'.Dp1Application::query()->where('tenant_id', $this->tenant->id)->value('id'),
            '/employees', '/departments', '/invitations', '/reports', '/notifications',
        ];
        foreach ($adminPages as $page) {
            $this->actingAs($admin)->get($page)->assertOk();
        }

        foreach (['/dashboard', '/assignments', "/assignments/{$completed->id}", '/certificates', "/certificates/course/{$completed->id}", '/tests', '/notifications'] as $page) {
            $this->actingAs($learner)->get($page)->assertOk();
        }
    }
}
