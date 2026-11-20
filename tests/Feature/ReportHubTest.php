<?php

namespace Tests\Feature;

use App\Models\ComplianceFramework;
use App\Models\ComplianceQuestion;
use App\Models\ComplianceResponse;
use App\Models\ComplianceSection;
use App\Models\ComplianceSubmission;
use App\Models\Course;
use App\Models\CourseAssignment;
use App\Models\Department;
use App\Models\EmployeeProfile;
use App\Models\EvidenceFile;
use App\Models\ExportRequest;
use App\Models\PublicTrainingAcknowledgement;
use App\Models\Tenant;
use App\Models\Test as Assessment;
use App\Models\TestAttempt;
use App\Models\User;
use App\Services\ReportService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReportHubTest extends TestCase
{
    use RefreshDatabase;

    private const REPORTS = [
        'employeeTraining' => 'employee-training',
        'publicTrainingAcknowledgements' => 'public-training-acknowledgements',
        'testPerformance' => 'test-performance',
        'complianceSummary' => 'compliance-summary',
        'evidenceStatus' => 'evidence-status',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->withoutVite();
        Queue::fake();
    }

    public static function tenantRoles(): array
    {
        return [['company_admin'], ['employee'], ['reviewer']];
    }

    #[DataProvider('tenantRoles')]
    public function test_tenant_users_cannot_read_other_tenants_reports_or_filter_options(string $role): void
    {
        $own = $this->reportSet(Tenant::factory()->create(['status' => 'active']), 'Visible');
        $other = $this->reportSet(Tenant::factory()->create(['status' => 'active']), 'Hidden');
        $own['user']->assignRole($role);

        $this->actingAs($own['user'])->get(route('reports.index'))
            ->assertOk()
            ->assertInertia(function (Assert $page) use ($own) {
                $page->component('reports/index')
                    ->has('filterOptions.tenants', 1)
                    ->has('filterOptions.departments', 1)
                    ->has('filterOptions.employees', 1)
                    ->where('filterOptions.employees.0.value', (string) $own['user']->id)
                    ->where('reports.employeeTraining.0.employee_name', 'Visible employee')
                    ->where('reports.publicTrainingAcknowledgements.0.full_name', 'Visible public learner')
                    ->where('reports.testPerformance.0.employee', 'Visible employee')
                    ->where('reports.complianceSummary.0.submission', 'Visible submission')
                    ->where('reports.evidenceStatus.0.question', 'Visible question');

                foreach (self::REPORTS as $key => $route) {
                    $page->has('reports.'.$key, 1);
                }
            });

        $this->get(route('reports.index', ['tenant_id' => $other['tenant']->id]))
            ->assertOk()
            ->assertInertia(function (Assert $page) {
                $page->has('filterOptions.employees', 0)->has('filterOptions.departments', 0);

                foreach (self::REPORTS as $key => $route) {
                    $page->has('reports.'.$key, 0);
                }
            });

        foreach (['employee_id' => $other['user']->id, 'department_id' => $other['department']->id] as $filter => $value) {
            $this->get(route('reports.index', [$filter => $value]))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->has('reports.employeeTraining', 0)
                    ->has('reports.testPerformance', 0)
                    ->has('reports.complianceSummary', 0)
                    ->has('reports.evidenceStatus', 0)
                    ->where('reports.publicTrainingAcknowledgements.0.full_name', 'Visible public learner'));
        }
    }

    public function test_super_admin_sees_all_tenants_and_can_select_a_tenant_other_than_one(): void
    {
        $first = $this->reportSet(Tenant::factory()->create(['status' => 'active']), 'First');
        $second = $this->reportSet(Tenant::factory()->create(['status' => 'active']), 'Second');
        // Even a super admin attached to a tenant can select an unrestricted view.
        $first['user']->assignRole('super_admin');
        $this->assertGreaterThan(1, $second['tenant']->id);

        $this->actingAs($first['user'])->get(route('reports.index'))
            ->assertOk()
            ->assertInertia(function (Assert $page) {
                $page->has('filterOptions.tenants', 2)
                    ->has('filterOptions.departments', 2)
                    ->has('filterOptions.employees', 2);

                foreach (self::REPORTS as $key => $route) {
                    $page->has('reports.'.$key, 2);
                }
            });

        $this->get(route('reports.index', ['tenant_id' => $second['tenant']->id]))
            ->assertOk()
            ->assertInertia(function (Assert $page) use ($second) {
                $page->has('filterOptions.departments', 1)
                    ->has('filterOptions.employees', 1)
                    ->where('filterOptions.employees.0.value', (string) $second['user']->id)
                    ->where('reports.employeeTraining.0.employee_name', 'Second employee')
                    ->where('reports.publicTrainingAcknowledgements.0.full_name', 'Second public learner')
                    ->where('reports.testPerformance.0.employee', 'Second employee')
                    ->where('reports.complianceSummary.0.submission', 'Second submission')
                    ->where('reports.evidenceStatus.0.question', 'Second question');

                foreach (self::REPORTS as $key => $route) {
                    $page->has('reports.'.$key, 1);
                }
            });
    }

    public function test_service_fails_closed_without_an_authenticated_tenant_or_super_admin(): void
    {
        $set = $this->reportSet(Tenant::factory()->create(), 'Private');
        $service = app(ReportService::class);
        $tenantless = User::factory()->create();
        $this->attempt($set, ['tenant_id' => null, 'user_id' => $tenantless->id]);

        foreach (array_keys(self::REPORTS) as $method) {
            $this->assertSame([], $service->$method([]));
            $this->assertSame([], $service->$method(['tenant_id' => $set['tenant']->id], $tenantless));
        }

        $this->actingAs($tenantless);
        foreach (array_keys(self::REPORTS) as $method) {
            $this->assertSame([], $service->$method([]));
        }
    }

    public function test_employee_department_and_framework_filters_follow_the_report_relationships(): void
    {
        $tenant = Tenant::factory()->create(['status' => 'active']);
        $selected = $this->reportSet($tenant, 'Selected');
        $other = $this->reportSet($tenant, 'Other');
        $selected['user']->assignRole('company_admin');
        $this->actingAs($selected['user']);

        foreach (['employee_id' => $selected['user']->id, 'department_id' => $selected['department']->id, 'framework_id' => $selected['framework']->id] as $filter => $value) {
            $this->get(route('reports.index', [$filter => $value]))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->has('reports.employeeTraining', 1)
                    ->where('reports.employeeTraining.0.employee_name', 'Selected employee')
                    ->has('reports.testPerformance', 1)
                    ->where('reports.testPerformance.0.employee', 'Selected employee')
                    ->has('reports.complianceSummary', 1)
                    ->where('reports.complianceSummary.0.submission', 'Selected submission')
                    ->has('reports.evidenceStatus', 1)
                    ->where('reports.evidenceStatus.0.question', 'Selected question')
                    ->has('reports.publicTrainingAcknowledgements', $filter === 'framework_id' ? 1 : 2));
        }

        // Independent filters must intersect, even for valid IDs within one tenant.
        $this->get(route('reports.index', [
            'employee_id' => $selected['user']->id,
            'department_id' => $other['department']->id,
        ]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('reports.employeeTraining', 0)
            ->has('reports.testPerformance', 0)
            ->has('reports.complianceSummary', 0)
            ->has('reports.evidenceStatus', 0));
    }

    public function test_status_filters_apply_before_attempt_and_evidence_aggregation(): void
    {
        $set = $this->reportSet(Tenant::factory()->create(['status' => 'active']), 'Selected');
        $set['user']->assignRole('company_admin');
        $set['assignment']->update(['status' => 'completed']);
        $set['submission']->update(['status' => 'submitted']);
        $set['evidence']->update(['review_status' => 'approved']);
        $this->assignment($set, ['status' => 'assigned']);
        $this->attempt($set, ['percentage' => 99, 'result_status' => 'failed', 'submitted_at' => '2026-07-11 12:00:00']);
        $this->evidence($set, ['review_status' => 'rejected'])->reviews()->create([
            'reviewer_id' => $set['user']->id,
            'review_status' => 'rejected',
            'review_comment' => 'Excluded comment',
        ]);
        ComplianceSubmission::factory()->create(['tenant_id' => $set['tenant']->id, 'status' => 'draft']);
        $this->actingAs($set['user']);

        $this->get(route('reports.index', ['status' => 'completed']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('reports.employeeTraining', 1)
                ->where('reports.employeeTraining.0.completion_status', 'completed'));
        $this->get(route('reports.index', ['status' => 'submitted']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('reports.complianceSummary', 1)
                ->where('reports.complianceSummary.0.submission', 'Selected submission'));
        $this->get(route('reports.index', ['status' => 'passed']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('reports.testPerformance', 1)
                ->where('reports.testPerformance.0.attempts', 1)
                ->where('reports.testPerformance.0.best_score', 80)
                ->where('reports.testPerformance.0.latest_score', 80)
                ->where('reports.testPerformance.0.pass_fail', 'passed'));
        $this->get(route('reports.index', ['status' => 'approved']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('reports.evidenceStatus', 1)
                ->where('reports.evidenceStatus.0.evidence_count', 1)
                ->where('reports.evidenceStatus.0.review_status', 'approved')
                ->where('reports.evidenceStatus.0.reviewer_comments_summary', 'Selected review')
                ->has('reports.publicTrainingAcknowledgements', 1));
    }

    public function test_date_filters_are_inclusive_and_support_either_bound_on_each_reports_event_date(): void
    {
        $tenant = Tenant::factory()->create(['status' => 'active']);
        $this->reportSet($tenant, 'Before', '2026-07-09 23:59:59');
        $start = $this->reportSet($tenant, 'Start', '2026-07-10 00:00:00');
        $this->reportSet($tenant, 'End', '2026-07-10 23:59:59');
        $this->reportSet($tenant, 'After', '2026-07-11 00:00:00');
        $start['user']->assignRole('company_admin');
        $this->actingAs($start['user']);

        foreach ([
            [['date_from' => '2026-07-10'], 3],
            [['date_to' => '2026-07-10'], 3],
            [['date_from' => '2026-07-10', 'date_to' => '2026-07-10'], 2],
        ] as [$filters, $count]) {
            $this->get(route('reports.index', $filters))->assertOk()
                ->assertInertia(function (Assert $page) use ($count) {
                    foreach (self::REPORTS as $key => $route) {
                        $page->has('reports.'.$key, $count);
                    }
                });
        }
    }

    public function test_date_filters_exclude_attempts_and_files_before_computing_summaries(): void
    {
        $set = $this->reportSet(Tenant::factory()->create(['status' => 'active']), 'Selected');
        $set['user']->assignRole('company_admin');
        $this->attempt($set, ['percentage' => 99, 'submitted_at' => '2026-07-09 23:59:59']);
        $this->attempt($set, ['percentage' => 10, 'result_status' => 'failed', 'submitted_at' => '2026-07-11 00:00:00']);
        $this->attempt($set, ['percentage' => 100, 'submitted_at' => null]);
        $this->evidence($set, ['uploaded_at' => '2026-07-11 00:00:00'])->reviews()->create([
            'reviewer_id' => $set['user']->id,
            'review_comment' => 'Outside the period',
        ]);

        $this->actingAs($set['user'])->get(route('reports.index', [
            'date_from' => '2026-07-10',
            'date_to' => '2026-07-10',
        ]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('reports.testPerformance', 1)
            ->where('reports.testPerformance.0.attempts', 1)
            ->where('reports.testPerformance.0.best_score', 80)
            ->where('reports.testPerformance.0.latest_score', 80)
            ->where('reports.testPerformance.0.pass_fail', 'passed')
            ->where('reports.evidenceStatus.0.evidence_count', 1)
            ->where('reports.evidenceStatus.0.reviewer_comments_summary', 'Selected review'));
    }

    public function test_attempt_groups_use_tenant_employee_and_test_ids_instead_of_display_names(): void
    {
        $first = $this->reportSet(Tenant::factory()->create(['status' => 'active']), 'Same');
        $second = $this->reportSet(Tenant::factory()->create(['status' => 'active']), 'Same');
        $first['user']->assignRole('super_admin');
        $second['attempt']->update(['percentage' => 25]);
        $otherEmployee = User::factory()->forTenant($first['tenant'])->create(['name' => 'Same employee']);
        $this->attempt($first, ['user_id' => $otherEmployee->id, 'percentage' => 40]);
        $otherTest = Assessment::factory()->create(['title' => 'Same test']);
        $this->attempt($first, ['test_id' => $otherTest->id, 'percentage' => 60]);
        $this->attempt($first, ['percentage' => 90, 'submitted_at' => '2026-07-11 12:00:00']);

        $this->actingAs($first['user'])->get(route('reports.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('reports.testPerformance', 4)
                ->where('reports.testPerformance.0.attempts', 2)
                ->where('reports.testPerformance.0.best_score', 90)
                ->where('reports.testPerformance.0.latest_score', 90));
    }

    public static function exportUsersAndFormats(): array
    {
        return [
            ['company_admin', 'xlsx'], ['company_admin', 'pdf'],
            ['super_admin', 'xlsx'], ['super_admin', 'pdf'],
        ];
    }

    #[DataProvider('exportUsersAndFormats')]
    public function test_exports_contain_the_same_scoped_filtered_rows_as_the_preview(string $role, string $format): void
    {
        $other = $this->reportSet(Tenant::factory()->create(['status' => 'active']), 'Other');
        $selected = $this->reportSet(Tenant::factory()->create(['status' => 'active']), 'Selected');
        $this->reportSet($selected['tenant'], 'Outside period', '2026-07-11 00:00:00');
        $selected['user']->assignRole($role);
        $filters = ['tenant_id' => $selected['tenant']->id, 'date_from' => '2026-07-10', 'date_to' => '2026-07-10'];
        $this->actingAs($selected['user']);
        $preview = $this->get(route('reports.index', $filters))
            ->assertOk()->viewData('page')['props']['reports'];

        foreach (self::REPORTS as $key => $route) {
            $this->assertCount(1, $preview[$key]);
            $this->get(route('reports.'.$route, [...$filters, 'format' => $format]))->assertRedirect();
            $payload = ExportRequest::query()->latest('id')->firstOrFail()->payload;
            $row = $preview[$key][0];
            if ($key === 'complianceSummary') {
                $row['section_scores'] = '';
            }
            $this->assertEquals([array_values($row)], $payload['rows'], $route.' '.$format);

            if ($role !== 'super_admin') {
                $this->get(route('reports.'.$route, ['tenant_id' => $other['tenant']->id, 'format' => $format]))->assertRedirect();
                $this->assertSame([], ExportRequest::query()->latest('id')->firstOrFail()->payload['rows']);
            }
        }
    }

    private function reportSet(Tenant $tenant, string $label, string $date = '2026-07-10 12:00:00'): array
    {
        $department = Department::factory()->create(['tenant_id' => $tenant->id]);
        $user = User::factory()->forTenant($tenant)->create(['name' => $label.' employee']);
        EmployeeProfile::factory()->create([
            'tenant_id' => $tenant->id, 'user_id' => $user->id, 'department_id' => $department->id,
        ]);
        $framework = ComplianceFramework::factory()->create(['name' => $label.' framework']);
        $course = Course::factory()->create(['title' => $label.' course']);
        $test = Assessment::factory()->create([
            'course_id' => $course->id, 'compliance_framework_id' => $framework->id, 'title' => $label.' test',
        ]);
        $submission = ComplianceSubmission::factory()->create([
            'tenant_id' => $tenant->id, 'compliance_framework_id' => $framework->id,
            'title' => $label.' submission', 'submitted_by' => $user->id, 'created_at' => $date,
            'submitted_at' => null,
        ]);
        $section = ComplianceSection::factory()->create(['compliance_framework_id' => $framework->id]);
        $question = ComplianceQuestion::factory()->create([
            'compliance_section_id' => $section->id, 'question_text' => $label.' question',
        ]);
        $response = ComplianceResponse::query()->create([
            'tenant_id' => $tenant->id, 'compliance_submission_id' => $submission->id,
            'compliance_question_id' => $question->id,
        ]);
        $set = compact('tenant', 'department', 'user', 'framework', 'course', 'test', 'submission', 'response');
        $set['assignment'] = $this->assignment($set, ['assigned_at' => $date]);
        $set['attempt'] = $this->attempt($set, ['submitted_at' => $date]);
        $set['evidence'] = $this->evidence($set, ['uploaded_at' => $date]);
        $set['evidence']->reviews()->create([
            'reviewer_id' => $user->id, 'review_comment' => $label.' review',
        ]);
        $set['acknowledgement'] = PublicTrainingAcknowledgement::query()->create([
            'tenant_id' => $tenant->id, 'course_id' => $course->id,
            'full_name' => $label.' public learner', 'acknowledged_at' => $date,
        ]);

        return $set;
    }

    private function assignment(array $set, array $attributes = []): CourseAssignment
    {
        return CourseAssignment::query()->create([
            'tenant_id' => $set['tenant']->id, 'course_id' => $set['course']->id,
            'assigned_to_user_id' => $set['user']->id, 'status' => 'assigned',
            'assigned_at' => '2026-07-10 12:00:00', 'due_date' => '2026-08-01',
            ...$attributes,
        ]);
    }

    private function attempt(array $set, array $attributes = []): TestAttempt
    {
        return TestAttempt::query()->create([
            'tenant_id' => $set['tenant']->id, 'test_id' => $set['test']->id,
            'user_id' => $set['user']->id, 'started_at' => '2026-07-01 12:00:00',
            'submitted_at' => '2026-07-10 12:00:00', 'percentage' => 80, 'result_status' => 'passed',
            ...$attributes,
        ]);
    }

    private function evidence(array $set, array $attributes = []): EvidenceFile
    {
        return EvidenceFile::query()->create([
            'tenant_id' => $set['tenant']->id, 'compliance_submission_id' => $set['submission']->id,
            'compliance_response_id' => $set['response']->id, 'uploaded_by' => $set['user']->id,
            'file_name' => 'evidence.pdf', 'original_name' => 'evidence.pdf', 'file_path' => 'evidence/test.pdf',
            'uploaded_at' => '2026-07-10 12:00:00', 'review_status' => 'pending',
            ...$attributes,
        ]);
    }
}
