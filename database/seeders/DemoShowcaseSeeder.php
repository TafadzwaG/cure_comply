<?php

namespace Database\Seeders;

use App\Enums\UserStatus;
use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\ComplianceFramework;
use App\Models\ComplianceQuestion;
use App\Models\ComplianceResponse;
use App\Models\ComplianceSectionScore;
use App\Models\ComplianceSubmission;
use App\Models\ComplianceSubmissionAssignment;
use App\Models\Course;
use App\Models\CourseAssignment;
use App\Models\DataBreach;
use App\Models\DataSubjectRequest;
use App\Models\Department;
use App\Models\Dp1Application;
use App\Models\EmployeeProfile;
use App\Models\EvidenceFile;
use App\Models\EvidenceFileVersion;
use App\Models\EvidenceReview;
use App\Models\Invitation;
use App\Models\LessonProgress;
use App\Models\LibraryFile;
use App\Models\LibraryFileVersion;
use App\Models\PolicyAssignment;
use App\Models\PotrazAssessment;
use App\Models\ProcessingActivity;
use App\Models\PublicTrainingAcknowledgement;
use App\Models\Tenant;
use App\Models\Test;
use App\Models\TestAnswer;
use App\Models\TestAssignment;
use App\Models\TestAttempt;
use App\Models\User;
use App\Services\ComplianceScoringService;
use App\Services\Dp1FormService;
use App\Services\PotrazAssessmentService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Fills every module of every active workspace with realistic, sugar-estate themed sample
 * data for client demos: people and departments, training (assignments in every state,
 * lesson progress, tests, attempts, certificates), compliance submissions with evidence,
 * reviews and scores, policies with acknowledgements, the file library, DPIAs, the
 * breach, subject request and processing registers, POTRAZ assessments, DP1 applications,
 * invitations, notifications and the audit trail.
 *
 *   php artisan db:seed --class=DemoShowcaseSeeder --force
 *
 * Safe to run again: each record is skipped when it already exists. New accounts get a
 * random password nobody knows and an email on the reserved .test domain, so they can
 * only be reached by impersonation and never receive mail. Nothing here sends email.
 * Uses no factories, because production installs without dev dependencies (Faker).
 */
class DemoShowcaseSeeder extends Seeder
{
    /** [first, last, job title, department, branch, employment type, risk level, role] */
    protected const PEOPLE = [
        ['Grace', 'Mhlanga', 'Data Protection Officer', 'Legal & Compliance', 'Head Office', 'full_time', 'low', 'company_admin'],
        ['Simbarashe', 'Chari', 'Compliance Officer', 'Legal & Compliance', 'Head Office', 'full_time', 'low', 'reviewer'],
        ['Kudakwashe', 'Banda', 'Procurement Officer', 'Procurement', 'Head Office', 'full_time', 'medium', 'employee'],
        ['Chiedza', 'Makoni', 'Occupational Health Nurse', 'Health & Safety', 'Estate Clinic', 'full_time', 'high', 'employee'],
        ['Takudzwa', 'Nyathi', 'Security Supervisor', 'Security', 'Sugar Mill', 'full_time', 'medium', 'employee'],
        ['Precious', 'Shumba', 'Outgrower Liaison Officer', 'Outgrower Services', 'Field Section 2', 'contract', 'medium', 'employee'],
    ];

    protected Tenant $tenant;

    protected User $admin;

    protected ?User $reviewer = null;

    /** @var Collection<int, User> everyone in the workspace except the admin */
    protected Collection $learners;

    /** @var array<string, string> rendered PDF bytes by cache key */
    protected array $pdfCache = [];

    public function run(): void
    {
        $this->call(DocumentLibrarySeeder::class);
        $this->call(SampleEmployeeSeeder::class);

        $dpias = new SampleDpiaSeeder;
        $dpias->bothScenarios = true;
        $this->container->instance(SampleDpiaSeeder::class, $dpias);
        $this->call(SampleDpiaSeeder::class);

        foreach (Tenant::query()->where('status', 'active')->orderBy('id')->get() as $tenant) {
            $this->command?->info("== {$tenant->name}");
            $this->tenant = $tenant;

            DB::transaction(function () {
                $this->people();
                $this->training();
                $this->compliance();
                $this->policiesAndFiles();
                $this->breaches();
                $this->subjectRequests();
                $this->processingActivities();
                $this->potrazAssessments();
                $this->dp1Applications();
                $this->invitations();
            });
        }
    }

    /* ================================================================ People */

    protected function people(): void
    {
        $domain = Str::slug(Str::before($this->tenant->name, '(')).'.test';
        $prefix = Str::upper(Str::substr(Str::slug($this->tenant->name, ''), 0, 3));
        $added = 0;

        foreach (self::PEOPLE as $index => [$first, $last, $title, $departmentName, $branch, $employment, $risk, $role]) {
            $email = Str::lower("{$first}.{$last}@{$domain}");

            if (User::query()->where('email', $email)->exists()) {
                continue;
            }

            $department = $this->department($departmentName);
            $joined = now()->subMonths(14 + $index * 7)->startOfMonth();

            $user = User::query()->create([
                'tenant_id' => $this->tenant->id,
                'name' => "{$first} {$last}",
                'email' => $email,
                'password' => Hash::make(Str::random(48)),
                'status' => UserStatus::Active,
                'last_password_changed_at' => now()->subDays(20 + $index * 9),
            ]);
            $user->forceFill(['email_verified_at' => $joined, 'created_at' => $joined])->save();
            $user->assignRole($role);

            EmployeeProfile::query()->create([
                'tenant_id' => $this->tenant->id,
                'user_id' => $user->id,
                'department_id' => $department->id,
                'job_title' => $title,
                'employment_type' => $employment,
                'start_date' => $joined,
                'risk_level' => $risk,
                'branch' => $branch,
                'employee_number' => sprintf('%s-%04d', $prefix, 1006 + $index),
                'phone' => sprintf('+263 77 %03d %04d', 300 + $this->tenant->id * 10 + $index, 4100 + $index * 211),
                'status' => UserStatus::Active,
            ]);

            $added++;
        }

        $users = User::query()->where('tenant_id', $this->tenant->id)->where('status', UserStatus::Active)->with('roles')->orderBy('id')->get();
        $this->admin = $users->first(fn (User $u) => $u->hasRole('company_admin')) ?? $users->first();
        $this->reviewer = $users->first(fn (User $u) => $u->hasRole('reviewer'));
        $this->learners = $users->reject(fn (User $u) => $u->is($this->admin))->values();

        // Managers make the org chart meaningful: everyone reports to the DPO, who has none.
        EmployeeProfile::query()->where('tenant_id', $this->tenant->id)->whereNull('manager_id')
            ->where('user_id', '!=', $this->admin->id)->update(['manager_id' => $this->admin->id]);

        $this->line("People: {$added} added, {$users->count()} active.");
    }

    protected function department(string $name): Department
    {
        $descriptions = [
            'Legal & Compliance' => 'Data protection, regulatory compliance and company secretarial.',
            'Procurement' => 'Supplier onboarding, contracts and purchasing.',
            'Health & Safety' => 'Occupational health, the estate clinics and safety on site.',
            'Security' => 'Physical security, access control and CCTV at the mill and estates.',
            'Outgrower Services' => 'Support, contracts and payments for independent cane growers.',
        ];

        return Department::query()->firstOrCreate(
            ['tenant_id' => $this->tenant->id, 'name' => $name],
            ['status' => 'active', 'description' => $descriptions[$name] ?? null],
        );
    }

    /* ============================================================== Training */

    protected function training(): void
    {
        $courses = Course::query()
            ->where('status', 'published')
            ->whereHas('modules.lessons')
            ->whereHas('tests', fn ($q) => $q->where('status', 'published'))
            ->with(['modules' => fn ($q) => $q->orderBy('sort_order'), 'modules.lessons' => fn ($q) => $q->orderBy('sort_order'),
                'tests' => fn ($q) => $q->where('status', 'published')->orderBy('id'), 'tests.questions' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order'), 'tests.questions.options'])
            ->orderBy('id')
            ->take(6)
            ->get()
            ->values();

        if ($courses->isEmpty()) {
            $this->line('Training: no published courses with lessons and a test, skipped.');

            return;
        }

        $patterns = [
            ['completed', 'completed', 'in_progress', 'assigned'],
            ['completed', 'in_progress', 'overdue', 'assigned'],
            ['completed', 'completed', 'completed', 'in_progress'],
            ['in_progress', 'assigned', 'overdue', 'completed'],
            ['completed', 'overdue', 'assigned', 'completed'],
        ];
        $added = 0;
        $attempts = 0;

        foreach ($this->learners as $i => $learner) {
            foreach ($patterns[$i % count($patterns)] as $k => $status) {
                $course = $courses[($i + $k) % $courses->count()];

                if (CourseAssignment::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)
                    ->where('assigned_to_user_id', $learner->id)->where('course_id', $course->id)->exists()) {
                    continue;
                }

                $attempts += $this->courseAssignment($learner, $course, $status, $i, $k);
                $added++;
            }
        }

        // People who did the public (no-login) version of the first course.
        $public = 0;
        if (! PublicTrainingAcknowledgement::query()->where('tenant_id', $this->tenant->id)->exists()) {
            foreach (['Ruvimbo Chirwa', 'Tafara Mupfumi', 'Itai Gwatidzo', 'Nokuthula Dlamini', 'Brian Mapfumo', 'Loveness Hove'] as $n => $name) {
                $at = now()->subDays(3 + $n * 4)->setTime(9 + $n, 15);
                PublicTrainingAcknowledgement::query()->create([
                    'course_id' => $courses[0]->id, 'tenant_id' => $this->tenant->id, 'full_name' => $name,
                    'acknowledged_at' => $at, 'ip_address' => '41.174.'.(20 + $n).'.'.(100 + $n * 7), 'user_agent' => 'Mozilla/5.0 (Linux; Android 13)',
                    'created_at' => $at, 'updated_at' => $at,
                ]);
                $public++;
            }
        }

        $this->line("Training: {$added} course assignments, {$attempts} test attempts, {$public} public acknowledgements.");
    }

    /** @return int test attempts created */
    protected function courseAssignment(User $learner, Course $course, string $status, int $i, int $k): int
    {
        $lessons = $course->modules->flatMap->lessons->values();
        [$assignedAt, $due] = match ($status) {
            'completed' => [now()->subDays(95 - $k * 15 - $i)->setTime(8, 30), now()->subDays(65 - $k * 15 - $i)],
            'in_progress' => [now()->subDays(18 + $i)->setTime(8, 30), now()->addDays(9 + $k)],
            'assigned' => [now()->subDays(2 + $k)->setTime(10, 0), now()->addDays(21 + $i)],
            default => [now()->subDays(48 + $i)->setTime(8, 30), now()->subDays(4 + $i)], // overdue
        };

        $done = match ($status) {
            'completed' => $lessons->count(),
            'in_progress' => max(1, intdiv($lessons->count(), 2)),
            'overdue' => $i % 2 === 0 ? 1 : 0,
            default => 0,
        };

        $assignment = CourseAssignment::query()->create([
            'tenant_id' => $this->tenant->id,
            'course_id' => $course->id,
            'assigned_to_user_id' => $learner->id,
            'assigned_by' => $this->admin->id,
            'due_date' => $due->toDateString(),
            'status' => $status,
            'last_lesson_id' => $done > 0 ? $lessons[$done - 1]->id : null,
            'assigned_at' => $assignedAt,
            'created_at' => $assignedAt,
            'updated_at' => $assignedAt,
        ]);

        $finishedAt = $assignedAt->copy();
        foreach ($lessons->take($done) as $n => $lesson) {
            $finishedAt = $assignedAt->copy()->addDays(1 + $n * 2)->setTime(10 + $n % 6, 20);
            LessonProgress::query()->firstOrCreate(
                ['tenant_id' => $this->tenant->id, 'lesson_id' => $lesson->id, 'user_id' => $learner->id],
                ['completed_at' => $finishedAt, 'status' => 'completed', 'created_at' => $finishedAt, 'updated_at' => $finishedAt],
            );
        }
        if ($done > 0) {
            $assignment->forceFill(['updated_at' => $finishedAt])->saveQuietly();
        }

        $this->audit('assignment_created', $assignment, $assignedAt, $this->admin, ['course' => $course->title, 'assigned_to' => $learner->name]);
        $this->notify($learner, 'assignment_created', 'New training assigned', "You have been assigned \"{$course->title}\". Due {$due->toFormattedDateString()}.",
            "/assignments/{$assignment->id}", $assignedAt, $status !== 'assigned');

        $test = $course->tests->first();
        if (! $test || ! in_array($status, ['completed', 'in_progress'], true) || $test->questions->isEmpty()) {
            return 0;
        }

        $testAssignedAt = $status === 'completed' ? $finishedAt->copy()->addHour() : $assignedAt->copy();
        $testAssignment = TestAssignment::query()->create([
            'tenant_id' => $this->tenant->id, 'test_id' => $test->id, 'assigned_to_user_id' => $learner->id, 'assigned_by' => $this->admin->id,
            'assigned_at' => $testAssignedAt, 'due_date' => $testAssignedAt->copy()->addDays(14)->toDateString(),
            'status' => $status === 'completed' ? 'completed' : 'assigned',
            'created_at' => $testAssignedAt, 'updated_at' => $testAssignedAt,
        ]);
        $this->audit('test_assignment_created', $testAssignment, $testAssignedAt, $this->admin, ['test' => $test->title, 'assigned_to' => $learner->name]);

        if ($status !== 'completed') {
            $this->notify($learner, 'test_assignment_created', 'New test assigned', "Complete \"{$test->title}\" once you finish the course.", "/tests/{$test->id}?tab=overview", $testAssignedAt, false);

            return 0;
        }

        // Every fourth learner fails first time and passes on the retake.
        $outcomes = ($i + $k) % 4 === 1 ? [false, true] : [true];
        foreach ($outcomes as $n => $pass) {
            $this->testAttempt($test, $learner, $n + 1, $pass, $testAssignedAt->copy()->addDays(1 + $n * 3)->setTime(14, 5 + $n * 10));
        }

        return count($outcomes);
    }

    protected function testAttempt(Test $test, User $learner, int $number, bool $pass, CarbonInterface $startedAt): void
    {
        $questions = $test->questions;
        $correctTarget = $pass ? $questions->count() : max(0, intdiv($questions->count(), 2));
        $submittedAt = $startedAt->copy()->addMinutes(6 + $questions->count() * 2);

        $attempt = TestAttempt::query()->create([
            'tenant_id' => $this->tenant->id, 'test_id' => $test->id, 'user_id' => $learner->id, 'attempt_number' => $number,
            'started_at' => $startedAt, 'submitted_at' => $submittedAt, 'time_spent_seconds' => $submittedAt->diffInSeconds($startedAt),
            'result_status' => 'pending_review', 'created_at' => $startedAt, 'updated_at' => $submittedAt,
        ]);

        $score = 0;
        $available = 0;
        foreach ($questions as $q => $question) {
            $correct = $question->options->firstWhere('is_correct', true);
            $wrong = $question->options->firstWhere('is_correct', false);
            $option = $q < $correctTarget ? $correct : ($wrong ?? $correct);
            $isCorrect = (bool) $option?->is_correct;
            $marks = $isCorrect ? (float) $question->marks : 0;
            $available += (float) $question->marks;
            $score += $marks;

            TestAnswer::query()->create([
                'test_attempt_id' => $attempt->id, 'question_id' => $question->id, 'selected_option_id' => $option?->id,
                'answer_text' => $option ? null : 'Report it to the line manager and the Data Protection Officer straight away.',
                'is_correct' => $isCorrect, 'marks_awarded' => $marks, 'created_at' => $submittedAt, 'updated_at' => $submittedAt,
            ]);
        }

        $percentage = $available > 0 ? round($score / $available * 100, 2) : 0;
        $attempt->forceFill([
            'score' => $score, 'percentage' => $percentage,
            'result_status' => $percentage >= $test->pass_mark ? 'passed' : 'failed',
        ])->saveQuietly();

        $this->audit('test_attempt_submitted', $attempt, $submittedAt, $learner, ['test' => $test->title, 'percentage' => $percentage]);
    }

    /* ============================================================ Compliance */

    protected function compliance(): void
    {
        $frameworks = ComplianceFramework::query()
            ->where('status', 'published')
            ->whereHas('sections.questions', fn ($q) => $q->where('is_active', true))
            ->get()
            ->sortBy(fn ($f) => [array_search($f->name, ['Privacy Cure Data Protection Assessment', 'Data Protection Readiness', 'Cyber Hygiene Baseline'], true) === false ? 9 : array_search($f->name, ['Privacy Cure Data Protection Assessment', 'Data Protection Readiness', 'Cyber Hygiene Baseline'], true), $f->id])
            ->values();

        if ($frameworks->isEmpty()) {
            $this->line('Compliance: no published framework with questions, skipped.');

            return;
        }

        $main = $frameworks[0];
        $second = $frameworks[1] ?? $main;
        $third = $frameworks[2] ?? $second;

        // [framework, days ago, status, maturity, share answered]: a baseline that improves each quarter,
        // one waiting for review and one still being filled in.
        $plan = [
            [$main, 300, 'scored', 0.4, 1.0],
            [$main, 200, 'scored', 0.7, 1.0],
            [$main, 110, 'scored', 0.95, 1.0],
            [$second, 8, 'in_review', 0.7, 1.0],
            [$third, 1, 'draft', 0.55, 0.5],
        ];

        $added = 0;
        foreach ($plan as $n => [$framework, $daysAgo, $status, $maturity, $share]) {
            $date = now()->subDays($daysAgo);
            $period = $date->year.'-Q'.$date->quarter;
            $title = "{$framework->name} - {$period}";

            if (ComplianceSubmission::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('title', $title)->exists()) {
                continue;
            }

            $this->submission($framework, $title, $period, $status, $maturity, $share, $date, $n);
            $added++;
        }

        $this->line("Compliance: {$added} submissions.");
    }

    protected function submission(ComplianceFramework $framework, string $title, string $period, string $status, float $maturity, float $share, Carbon $date, int $n): void
    {
        $owner = $this->admin;
        $contributors = $this->learners->reject(fn (User $u) => $u->hasRole('reviewer'))->values();
        $created = $date->copy()->subDays(12)->setTime(9, 0);
        $submitted = $status === 'draft' ? null : $date->copy()->setTime(16, 30);

        $submission = ComplianceSubmission::query()->create([
            'tenant_id' => $this->tenant->id, 'compliance_framework_id' => $framework->id, 'title' => $title,
            'reporting_period' => $period, 'status' => $status === 'scored' ? 'submitted' : $status,
            'submitted_by' => $submitted ? $owner->id : null, 'submitted_at' => $submitted,
            'created_at' => $created, 'updated_at' => $submitted ?? now(),
        ]);
        $this->audit('submission_created', $submission, $created, $owner, ['title' => $title]);

        // Two contributors per submission, rotating through the workforce.
        foreach ($contributors->isEmpty() ? [] : [$contributors[$n % $contributors->count()], $contributors[($n + 3) % $contributors->count()]] as $assignee) {
            if (ComplianceSubmissionAssignment::query()->where('compliance_submission_id', $submission->id)->where('assigned_to_user_id', $assignee->id)->exists()) {
                continue;
            }
            ComplianceSubmissionAssignment::query()->create([
                'tenant_id' => $this->tenant->id, 'compliance_submission_id' => $submission->id, 'assigned_to_user_id' => $assignee->id,
                'assigned_by' => $owner->id, 'assigned_at' => $created, 'created_at' => $created, 'updated_at' => $created,
            ]);
            $this->notify($assignee, 'submission_assigned', 'Assessment assigned to you', "Help complete \"{$title}\".", "/submissions/{$submission->id}", $created, $status !== 'draft');
        }

        $questions = ComplianceQuestion::query()
            ->where('is_active', true)
            ->whereHas('section', fn ($q) => $q->where('compliance_framework_id', $framework->id))
            ->join('compliance_sections', 'compliance_sections.id', '=', 'compliance_questions.compliance_section_id')
            ->orderBy('compliance_sections.sort_order')->orderBy('compliance_questions.sort_order')
            ->get(['compliance_questions.*']);

        $answerCount = (int) ceil($questions->count() * $share);
        foreach ($questions->take($answerCount)->values() as $q => $question) {
            $roll = $this->roll("{$this->tenant->id}|{$title}|{$question->id}");
            $answeredBy = $contributors->isEmpty() ? $owner : $contributors[($q + $n) % $contributors->count()];
            $answeredAt = $created->copy()->addDays(1 + $q % 10)->setTime(9 + $q % 8, 10);
            [$value, $text] = $this->answer($question, $roll, $maturity, $answeredAt);

            $response = ComplianceResponse::query()->create([
                'tenant_id' => $this->tenant->id, 'compliance_submission_id' => $submission->id, 'compliance_question_id' => $question->id,
                'answer_value' => $value, 'answer_text' => $text,
                'comment_text' => $value === 'no' ? 'Gap noted. Action logged with the owner and due next quarter.' : ($value === 'partial' ? 'In place at head office; roll-out to the estates is under way.' : null),
                'status' => $value === 'no' ? 'flagged' : 'completed', 'answered_by' => $answeredBy->id, 'answered_at' => $answeredAt,
                'created_at' => $answeredAt, 'updated_at' => $answeredAt,
            ]);

            if ($question->requires_evidence && in_array($value, ['yes', 'partial'], true) && $status !== 'draft') {
                $this->evidence($submission, $response, $question, $answeredBy, $answeredAt, $status, $roll);
            }
        }

        if ($status === 'scored') {
            $scoredAt = $submitted->copy()->addDays(9)->setTime(11, 0);
            $score = app(ComplianceScoringService::class)->scoreSubmission($submission->fresh(), $this->reviewer?->id ?? $this->admin->id);
            $score->forceFill(['calculated_at' => $scoredAt, 'created_at' => $scoredAt, 'updated_at' => $scoredAt])->saveQuietly();
            ComplianceSectionScore::query()->where('compliance_submission_id', $submission->id)->update(['calculated_at' => $scoredAt, 'created_at' => $scoredAt, 'updated_at' => $scoredAt]);
            $submission->forceFill(['status' => 'scored', 'updated_at' => $scoredAt])->saveQuietly();
            $rating = $score->rating instanceof \BackedEnum ? $score->rating->value : (string) $score->rating;
            $this->audit('submission_scored', $submission, $scoredAt, $this->reviewer ?? $this->admin, ['overall_score' => $score->overall_score, 'rating' => $rating]);
            $this->notify($this->admin, 'evidence_reviewed', 'Assessment scored', "\"{$title}\" was scored {$score->overall_score}% ({$rating}).", "/submissions/{$submission->id}", $scoredAt, true);
        }

        if ($submitted) {
            $this->audit('submission_submitted', $submission, $submitted, $owner, ['status' => 'submitted']);
            if ($this->reviewer) {
                $this->notify($this->reviewer, 'submission_submitted', 'Submission ready for review', "\"{$title}\" was submitted for review.", "/submissions/{$submission->id}", $submitted, $status === 'scored');
            }
        }
    }

    /** @return array{0: ?string, 1: ?string} answer_value, answer_text */
    protected function answer(ComplianceQuestion $question, float $roll, float $maturity, CarbonInterface $at): array
    {
        $type = $question->answer_type instanceof \BackedEnum ? $question->answer_type->value : (string) $question->answer_type;

        return match ($type) {
            'yes_no_partial' => [$roll < $maturity ? 'yes' : ($roll < $maturity + 0.25 ? 'partial' : 'no'), null],
            'score' => [(string) max(5, min(100, (int) round($maturity * 100 + ($roll - 0.5) * 30))), null],
            'date' => [$at->copy()->subDays(20 + (int) ($roll * 150))->toDateString(), null],
            default => [null, $this->narrative($roll)],
        };
    }

    protected function narrative(float $roll): string
    {
        $pool = [
            'A Privacy Steering Committee chaired by the Finance Director meets every quarter. The DPO reports open actions, breaches and subject requests, and minutes are kept by the Company Secretary.',
            'Each department head owns the records in their area. The DPO maintains the register and checks retention and disposal dates twice a year with Records Management.',
            'Incidents are logged with the IT service desk and escalated to the DPO within two hours. The DPO decides on notification to POTRAZ within the 24-hour window and keeps the breach register up to date.',
            'Paper records are shredded on site by a contracted shredding service that issues destruction certificates. Electronic records are deleted by IT on a signed request from the record owner.',
            'Data maps cover payroll, HR, the estate clinics, outgrower payments and CCTV. Procurement and the mill maintenance system are being mapped this quarter.',
        ];

        return $pool[(int) floor($roll * count($pool)) % count($pool)];
    }

    protected function evidence(ComplianceSubmission $submission, ComplianceResponse $response, ComplianceQuestion $question, User $uploader, CarbonInterface $at, string $status, float $roll): void
    {
        $label = Str::limit(Str::headline($question->code ?: 'Evidence'), 40, '');
        $name = Str::slug(($question->code ?: 'evidence').' '.Str::words($question->question_text, 5, '')).'.pdf';
        $path = 'evidence/'.$this->tenant->id.'/'.$submission->id.'/'.Str::uuid().'_'.$name;
        $bytes = $this->pdf("Evidence: {$label}", [
            'Question' => [$question->question_text],
            'Evidence summary' => [
                'This record supports the answer given in the compliance assessment.',
                'It shows the approved document, the owner, the date it took effect and the last review.',
            ],
            'Sign-off' => ['Approved by the Data Protection Officer.'],
        ]);
        Storage::disk('private')->put($path, $bytes);

        // Scored submissions were reviewed: most evidence approved, the odd item rejected.
        $review = $status === 'scored' ? ($roll > 0.92 ? 'rejected' : 'approved') : 'pending';
        $file = EvidenceFile::query()->create([
            'tenant_id' => $this->tenant->id, 'compliance_submission_id' => $submission->id, 'compliance_response_id' => $response->id,
            'file_name' => basename($path), 'original_name' => $name, 'file_path' => $path, 'mime_type' => 'application/pdf',
            'file_size' => strlen($bytes), 'uploaded_by' => $uploader->id, 'uploaded_at' => $at, 'review_status' => $review,
            'current_version' => 1, 'created_at' => $at, 'updated_at' => $at,
        ]);

        $comment = match ($review) {
            'approved' => 'Signed and current. Accepted.',
            'rejected' => 'This is a draft without a sign-off date. Upload the approved version.',
            default => null,
        };

        EvidenceFileVersion::query()->create([
            'evidence_file_id' => $file->id, 'version_number' => 1, 'file_name' => $file->file_name, 'original_name' => $name,
            'file_path' => $path, 'mime_type' => 'application/pdf', 'file_size' => strlen($bytes), 'uploaded_by' => $uploader->id,
            'uploaded_at' => $at, 'review_status' => $review, 'review_comment' => $comment, 'created_at' => $at, 'updated_at' => $at,
        ]);
        $this->audit('evidence_uploaded', $file, $at, $uploader, ['original_name' => $name]);

        if ($review !== 'pending') {
            $reviewedAt = $submission->submitted_at->copy()->addDays(3 + (int) ($roll * 5))->setTime(10, 30);
            EvidenceReview::query()->create([
                'evidence_file_id' => $file->id, 'reviewer_id' => $this->reviewer?->id ?? $this->admin->id, 'review_status' => $review,
                'review_comment' => $comment, 'reviewed_at' => $reviewedAt, 'created_at' => $reviewedAt, 'updated_at' => $reviewedAt,
            ]);
            $this->audit('evidence_reviewed', $file, $reviewedAt, $this->reviewer ?? $this->admin, ['review_status' => $review]);
        }
    }

    /* ===================================================== Policies & files */

    protected function policiesAndFiles(): void
    {
        $org = $this->orgName();
        $policies = [
            ['Data Protection Policy', 'How '.$org.' collects, uses, shares, protects and disposes of personal data under the Cyber and Data Protection Act [Chapter 12:07].', 'published', 2, [
                'Purpose' => ['This policy sets the rules every employee, contractor and outgrower representative follows when handling personal data.'],
                'Principles' => ['Collect only what is needed for a stated purpose.', 'Keep data accurate and no longer than the retention schedule allows.', 'Share data only with approved recipients under a written agreement.', 'Protect data with access control, encryption and clean-desk practice.'],
                'Responsibilities' => ['The Data Protection Officer oversees compliance and reports to the Board quarterly.', 'Heads of department own the personal data in their area.', 'Every employee reports suspected breaches to the DPO immediately.'],
            ]],
            ['Information Security Policy', 'Controls that protect '.$org.' systems and information, from passwords and access rights to backups and incident response.', 'published', 1, [
                'Access control' => ['Access is granted on least privilege and reviewed every six months.', 'Shared accounts are not allowed on business systems.'],
                'Passwords and MFA' => ['Use passphrases of at least 12 characters.', 'Multi-factor sign-in is required for email and remote access.'],
                'Incidents' => ['Report lost devices, phishing and suspected malware to the IT service desk at once.'],
            ]],
            ['Acceptable Use of IT Resources Policy', 'What staff may and may not do with company laptops, phones, email and internet access.', 'published', 1, [
                'Use of equipment' => ['Company devices are for business use; limited personal use is allowed if it does not affect work or security.', 'Do not install unapproved software.'],
                'Email and internet' => ['Do not forward company data to personal email accounts.', 'Treat unexpected attachments and links as suspicious.'],
            ]],
            ['Records Retention and Disposal Policy', 'How long each type of record is kept at '.$org.' and how it is destroyed safely at the end of that period.', 'published', 1, [
                'Retention' => ['Payroll and tax records: 6 years.', 'Clinic and occupational health records: 10 years after employment ends.', 'CCTV footage: 30 days unless needed for an investigation.'],
                'Disposal' => ['Paper records are shredded by the approved contractor, which issues a certificate.', 'Electronic records are deleted by IT on the owner\'s signed request.'],
            ]],
            ['CCTV and Workplace Monitoring Policy', 'Rules for CCTV at the mill, estates and offices, and for monitoring vehicles and company systems.', 'draft', 0, [
                'Scope' => ['Covers CCTV cameras, vehicle trackers and monitoring of company email and systems.'],
                'Notice' => ['Signs are displayed at every camera location. Footage is viewed only by Security and the DPO.'],
            ]],
        ];

        $statuses = ['acknowledged', 'acknowledged', 'viewed', 'pending', 'overdue', 'acknowledged', 'acknowledged', 'pending', 'viewed', 'acknowledged', 'overdue'];
        $added = 0;

        foreach ($policies as $p => [$title, $description, $state, $versions, $sections]) {
            if (LibraryFile::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('title', $title)->exists()) {
                continue;
            }

            $uploadedAt = now()->subDays(220 - $p * 25)->setTime(9, 0);
            $file = $this->libraryFile($title, $description, LibraryFile::CATEGORY_POLICY, $sections, $uploadedAt, true, $state);
            $added++;

            if ($state !== 'published') {
                continue;
            }

            $version = null;
            for ($v = 1; $v <= $versions; $v++) {
                $publishedAt = $v === $versions ? now()->subDays(45 - $p * 3)->setTime(11, 0) : $uploadedAt->copy()->addDays(2);
                $version = LibraryFileVersion::query()->create([
                    'library_file_id' => $file->id, 'version_number' => $v, 'title' => $title, 'description' => $description,
                    'category' => LibraryFile::CATEGORY_POLICY, 'original_name' => $file->original_name, 'file_path' => $file->file_path,
                    'mime_type' => 'application/pdf', 'file_size' => $file->file_size, 'published_at' => $publishedAt, 'published_by' => $this->admin->id,
                ]);
                $this->audit($v === 1 ? 'policy_published' : 'policy_republished', $file, $publishedAt, $this->admin, ['version_number' => $v]);
            }
            $file->forceFill(['current_policy_version_number' => $versions, 'current_policy_version_id' => $version->id])->saveQuietly();

            foreach ($this->learners as $i => $learner) {
                $this->policyAssignment($file, $version, $learner, $statuses[($i + $p) % count($statuses)], $i);
            }
        }

        $documents = [
            ['Breach Notification Form Template', 'Template for notifying POTRAZ of a personal data breach within 24 hours.', LibraryFile::CATEGORY_TEMPLATE, [
                'Section A: Organisation' => ['Name, licence number and DPO contact details.'],
                'Section B: The breach' => ['When and how it was discovered, data and people affected, likely consequences.'],
                'Section C: Response' => ['Containment taken, people notified, and measures to prevent a repeat.'],
            ]],
            ['Subject Access Request Response Letter', 'Standard reply to a data subject who has asked for a copy of their personal data.', LibraryFile::CATEGORY_TEMPLATE, [
                'Letter' => ['Dear [name], we received your request on [date]. Enclosed is a copy of the personal data we hold about you, the purposes we use it for, who we share it with and how long we keep it.'],
            ]],
            ['Employee Privacy Notice', 'Tells employees what personal data '.$org.' holds about them, why, and their rights.', LibraryFile::CATEGORY_REFERENCE, [
                'What we collect' => ['Identity and contact details, payroll and banking details, attendance records, occupational health records.'],
                'Your rights' => ['Access, correction, objection and complaint to the Data Protection Authority.'],
            ]],
            ['CDPA Quick Reference Guide', 'A two-page summary of the Cyber and Data Protection Act duties for managers.', LibraryFile::CATEGORY_GUIDE, [
                'Key duties' => ['Have a lawful basis for every processing activity.', 'Appoint a DPO and hold a POTRAZ licence.', 'Notify breaches within 24 hours.', 'Answer subject requests within 30 days.'],
            ]],
            ['Data Processing Agreement Template', 'Contract clauses for suppliers that process personal data on behalf of '.$org.'.', LibraryFile::CATEGORY_TEMPLATE, [
                'Clauses' => ['Process only on documented instructions.', 'Keep data confidential and secure.', 'Notify the controller of breaches within 24 hours.', 'Return or delete data at the end of the contract.'],
            ]],
        ];

        foreach ($documents as $d => [$title, $description, $category, $sections]) {
            if (LibraryFile::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('title', $title)->exists()) {
                continue;
            }
            $this->libraryFile($title, $description, $category, $sections, now()->subDays(120 - $d * 17)->setTime(14, 0), false, null);
            $added++;
        }

        $this->line("Policies and files: {$added} added.");
    }

    /** @param  array<string, array<int, string>>  $sections */
    protected function libraryFile(string $title, string $description, string $category, array $sections, CarbonInterface $at, bool $isPolicy, ?string $state): LibraryFile
    {
        $name = Str::slug($title).'.pdf';
        $path = "library-files/tenant/{$this->tenant->id}/".Str::uuid().'_'.$name;
        $bytes = $this->pdf($title, ['Summary' => [$description]] + $sections);
        Storage::disk('private')->put($path, $bytes);

        $file = LibraryFile::query()->create([
            'tenant_id' => $this->tenant->id, 'title' => $title, 'description' => $description, 'category' => $category,
            'original_name' => $name, 'file_path' => $path, 'mime_type' => 'application/pdf', 'file_size' => strlen($bytes),
            'uploaded_by' => $this->admin->id, 'is_policy' => $isPolicy, 'policy_state' => $state ?? 'draft',
            'current_policy_version_number' => null, 'created_at' => $at, 'updated_at' => $at,
        ]);
        $this->audit('library_file_uploaded', $file, $at, $this->admin, ['title' => $title]);

        return $file;
    }

    protected function policyAssignment(LibraryFile $file, LibraryFileVersion $version, User $learner, string $status, int $i): void
    {
        $assigned = $version->published_at->copy()->addHours(2);
        $due = $status === 'overdue' ? now()->subDays(6 + $i) : $assigned->copy()->addDays(30);
        if ($status === 'pending' && $due->isPast()) {
            $due = now()->addDays(7 + $i);
        }
        $viewed = in_array($status, ['viewed', 'acknowledged', 'overdue'], true) && ($status !== 'overdue' || $i % 2 === 0)
            ? $assigned->copy()->addDays(1 + $i % 5)->setTime(8 + $i % 9, 40) : null;
        $acknowledged = $status === 'acknowledged' ? $viewed?->copy()->addMinutes(12 + $i) : null;

        $assignment = PolicyAssignment::query()->firstOrCreate(
            ['library_file_version_id' => $version->id, 'assigned_to_user_id' => $learner->id],
            [
                'tenant_id' => $this->tenant->id, 'library_file_id' => $file->id, 'assigned_by' => $this->admin->id,
                'source_type' => 'user', 'due_date' => $due->toDateString(), 'status' => $status,
                'first_viewed_at' => $viewed, 'last_viewed_at' => $viewed ? ($acknowledged ?? $viewed) : null,
                'acknowledged_at' => $acknowledged, 'view_count' => $viewed ? 1 + $i % 3 : 0,
                'last_reminded_at' => $status === 'overdue' ? now()->subDays(2) : null,
                'created_at' => $assigned, 'updated_at' => $acknowledged ?? $viewed ?? $assigned,
            ],
        );

        if ($assignment->wasRecentlyCreated) {
            $this->audit('policy_assigned', $assignment, $assigned, $this->admin, ['policy' => $file->title, 'assigned_to' => $learner->name]);
            $this->notify($learner, 'policy_assigned', 'New policy acknowledgment', "You have been assigned {$file->title} for acknowledgment.",
                "/policy-assignments/{$assignment->id}/open", $assigned, $viewed !== null);
            if ($acknowledged) {
                $this->audit('policy_acknowledged', $assignment, $acknowledged, $learner, ['policy' => $file->title]);
            }
        }
    }

    /* ======================================================= Privacy registers */

    protected function breaches(): void
    {
        if (DataBreach::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->exists()) {
            $this->line('Breaches: already has records, skipped.');

            return;
        }

        $org = $this->orgName();
        $rows = [
            [
                'title' => 'Outgrower payment schedule emailed to the wrong cane grower', 'discovered' => now()->subHours(19), 'status' => 'open', 'cause' => 'misdirected',
                'types' => ['confidentiality'], 'data' => ['Identity details', 'Financial details', 'National ID or passport'], 'special' => false, 'affected' => 214, 'risk' => 'high',
                'description' => 'The fortnightly outgrower payment schedule, with bank account numbers and ID numbers, was sent to a grower with a similar name instead of the Outgrower Services mailbox.',
                'containment' => 'The grower confirmed by phone that they deleted the email. Written confirmation requested. Payment schedules now go through the secure portal only.',
                'owner' => true, 'extra' => [],
                'events' => [[now()->subHours(19), 'logged', null], [now()->subHours(17), 'updated', 'Grower called and asked to delete the email.']],
            ],
            [
                'title' => 'Ransomware on the mill maintenance workstation', 'discovered' => now()->subHours(30), 'status' => 'open', 'cause' => 'cyber_attack',
                'types' => ['confidentiality', 'availability'], 'data' => ['Identity details', 'Contact details', 'Employment details'], 'special' => false, 'affected' => 640, 'risk' => 'high',
                'description' => 'A maintenance planning workstation at the mill was encrypted overnight. It held shift rosters and contact lists for mill and workshop staff.',
                'containment' => 'Workstation isolated and reimaged. Restoring rosters from the backup. The IT provider is checking whether data was copied out first.',
                'owner' => false, 'extra' => ['regulator_notification_required' => true],
                'events' => [[now()->subHours(30), 'logged', null], [now()->subHours(28), 'updated', 'Workstation isolated from the network.']],
            ],
            [
                'title' => 'Field supervisor laptop stolen from a vehicle in Chiredzi', 'discovered' => now()->subDays(6), 'status' => 'contained', 'cause' => 'lost_device',
                'types' => ['confidentiality'], 'data' => ['Identity details', 'Employment details', 'Contact details'], 'special' => false, 'affected' => 85, 'risk' => 'medium',
                'description' => 'A field supervisor\'s laptop was taken from a parked vehicle. It held a spreadsheet of seasonal cutters\' names, ID numbers and phone numbers.',
                'containment' => 'Police report filed. Remote wipe issued and confirmed. The laptop had full-disk encryption.',
                'owner' => true,
                'extra' => ['regulator_notification_required' => true, 'regulator_notified_at' => now()->subDays(5)->setTime(9, 30), 'regulator_reference' => 'POTRAZ/DP/'.now()->year.'/0'.(410 + $this->tenant->id),
                    'subjects_notification_required' => true, 'subjects_notified_at' => now()->subDays(4)->setTime(15, 0), 'contained_at' => now()->subDays(5)->setTime(8, 0)],
                'events' => [[now()->subDays(6), 'logged', null], [now()->subDays(5)->setTime(8, 0), 'contain', 'Remote wipe confirmed.'], [now()->subDays(5)->setTime(9, 30), 'notify_regulator', 'Notified within 24 hours.'], [now()->subDays(4)->setTime(15, 0), 'notify_subjects', 'Affected cutters told by their section supervisors and by SMS.']],
            ],
            [
                'title' => 'Clinic visit register left in an open staff canteen', 'discovered' => now()->subDays(33), 'status' => 'closed', 'cause' => 'unauthorised_access',
                'types' => ['confidentiality'], 'data' => ['Identity details'], 'special' => true, 'affected' => 26, 'risk' => 'low',
                'description' => 'A page of the estate clinic visit register was found in the staff canteen. It showed names and reasons for visits on one morning.',
                'containment' => 'Page recovered within the hour. Clinic staff reminded that registers stay in the locked records room.',
                'owner' => true,
                'extra' => ['regulator_notification_required' => false, 'notification_decision_reason' => 'Recovered quickly, seen by very few people, low risk of harm.',
                    'subjects_notification_required' => false, 'contained_at' => now()->subDays(33)->setTime(11, 0), 'closed_at' => now()->subDays(30)->setTime(15, 0),
                    'closure_notes' => 'Registers are now kept electronically. Clinic induction updated with the clean-desk rule.'],
                'events' => [[now()->subDays(33), 'logged', null], [now()->subDays(33)->setTime(11, 0), 'contain', null], [now()->subDays(30)->setTime(15, 0), 'close', 'Registers moved to the clinic system.']],
            ],
            [
                'title' => 'Payroll vendor misconfigured a report shared with another client', 'discovered' => now()->subDays(58), 'status' => 'closed', 'cause' => 'vendor',
                'types' => ['confidentiality'], 'data' => ['Identity details', 'Financial details'], 'special' => false, 'affected' => 12, 'risk' => 'medium',
                'description' => 'The payroll bureau sent another client a report that included twelve '.$org.' salary records.',
                'containment' => 'The vendor recalled the report and confirmed deletion in writing. Their access rules were corrected.',
                'owner' => true,
                'extra' => ['regulator_notification_required' => true, 'regulator_notified_at' => now()->subDays(57)->setTime(16, 0), 'regulator_reference' => 'POTRAZ/DP/'.now()->year.'/0'.(300 + $this->tenant->id),
                    'subjects_notification_required' => true, 'subjects_notified_at' => now()->subDays(56), 'contained_at' => now()->subDays(57), 'closed_at' => now()->subDays(40),
                    'closure_notes' => 'Vendor audited. Data processing agreement updated with a 12-hour breach notice clause.'],
                'events' => [[now()->subDays(58), 'logged', null], [now()->subDays(57), 'contain', null], [now()->subDays(57)->setTime(16, 0), 'notify_regulator', null], [now()->subDays(40), 'close', 'Vendor audit complete.']],
            ],
        ];

        foreach ($rows as $row) {
            $breach = DataBreach::query()->create([
                'tenant_id' => $this->tenant->id, 'created_by' => $this->admin->id, 'owner_id' => $row['owner'] ? $this->admin->id : null,
                'reference' => $this->reference(DataBreach::class, 'BR'), 'title' => $row['title'], 'status' => $row['status'],
                'discovered_at' => $row['discovered'], 'occurred_at' => $row['discovered']->copy()->subHours(3),
                'description' => $row['description'], 'cause' => $row['cause'], 'breach_types' => $row['types'],
                'data_categories' => $row['data'], 'special_categories' => $row['special'], 'individuals_affected' => $row['affected'],
                'risk_level' => $row['risk'], 'containment_actions' => $row['containment'],
                'created_at' => $row['discovered'], 'updated_at' => $row['discovered'], ...$row['extra'],
            ]);
            $this->events($breach, $row['events']);
            $this->audit('breach_logged', $breach, $row['discovered'], $this->admin, ['title' => $row['title']]);
        }

        $this->notify($this->admin, 'breach_logged', 'Breach notification deadline', 'Notify POTRAZ about the mill ransomware incident: the 24-hour window has passed.', '/breaches', now()->subHours(6), false);
        $this->line('Breaches: '.count($rows).' added.');
    }

    protected function subjectRequests(): void
    {
        if (DataSubjectRequest::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->exists()) {
            $this->line('Subject requests: already has records, skipped.');

            return;
        }

        $days = (int) config('privacy_registers.subject_requests.response_days', 30);
        $rows = [
            ['name' => 'Moses Chikomo', 'email' => 'moses.chikomo@example.co.zw', 'phone' => '+263 77 412 8830', 'type' => 'access', 'channel' => 'email', 'received' => now()->subDays(2), 'status' => 'received', 'owner' => true,
                'details' => 'Former cane cutter asking for a copy of his employment and payroll records from the last three seasons.'],
            ['name' => 'Sekai Murwira', 'email' => 'sekai.murwira@example.co.zw', 'phone' => null, 'type' => 'correction', 'channel' => 'in_person', 'received' => now()->subDays($days - 6), 'status' => 'in_progress', 'owner' => true,
                'verified' => 'National ID checked at the estate HR office', 'details' => 'Her surname changed after marriage and her pension and medical aid records still show the old name.'],
            ['name' => 'Joseph Mazarura', 'email' => 'joseph.mazarura@example.com', 'phone' => '+263 71 990 2204', 'type' => 'deletion', 'channel' => 'website', 'received' => now()->subDays($days + 9), 'status' => 'in_progress', 'owner' => false,
                'verified' => 'Matched to the email address on the outgrower account', 'details' => 'A former outgrower wants his contact details removed from the outgrower mailing list and SMS broadcast group.'],
            ['name' => 'Ropafadzo Zvobgo (parent of Tinashe Zvobgo)', 'email' => 'r.zvobgo@example.co.zw', 'phone' => '+263 78 220 1145', 'type' => 'access', 'channel' => 'letter', 'received' => now()->subDays(9), 'status' => 'in_progress', 'owner' => true, 'behalf' => true,
                'verified' => 'Parent\'s ID and the child\'s birth certificate checked', 'details' => 'Requested her son\'s records from the estate clinic, including vaccination history.'],
            ['name' => 'Patrick Moyo', 'email' => 'patrick.moyo@example.co.zw', 'phone' => null, 'type' => 'access', 'channel' => 'email', 'received' => now()->subDays(26), 'status' => 'completed', 'owner' => true,
                'verified' => 'National ID checked in person', 'responded' => now()->subDays(12),
                'outcome' => 'Sent a copy of his HR file and attendance records by encrypted email, with an explanation of who the data is shared with and how long it is kept.',
                'details' => 'Wanted to see the disciplinary and attendance records on his HR file.'],
            ['name' => 'Gift Marange', 'email' => 'gift.marange@example.com', 'phone' => null, 'type' => 'deletion', 'channel' => 'email', 'received' => now()->subDays(38), 'status' => 'refused', 'owner' => true,
                'verified' => 'Matched to the email address on the payroll record', 'responded' => now()->subDays(24),
                'refusal' => 'Payroll and tax records must be kept for 6 years under the Income Tax Act. He was told which records are kept and why, and that he can complain to the Data Protection Authority.',
                'details' => 'Asked for all his records to be deleted after resigning.'],
            ['name' => 'Netsai Chuma', 'email' => null, 'phone' => '+263 77 301 5567', 'type' => 'objection', 'channel' => 'phone', 'received' => now()->subDays(15), 'status' => 'withdrawn', 'owner' => false,
                'details' => 'Objected to photos from the community sports day appearing on the company Facebook page, then withdrew after the photo was taken down.'],
        ];

        foreach ($rows as $row) {
            $received = $row['received']->copy()->startOfDay();
            $verified = isset($row['verified']);
            $dsr = DataSubjectRequest::query()->create([
                'tenant_id' => $this->tenant->id, 'created_by' => $this->admin->id, 'owner_id' => $row['owner'] ? $this->admin->id : null,
                'reference' => $this->reference(DataSubjectRequest::class, 'DSR'), 'status' => $row['status'], 'request_type' => $row['type'],
                'channel' => $row['channel'], 'requester_name' => $row['name'], 'requester_email' => $row['email'], 'requester_phone' => $row['phone'],
                'on_behalf_of_someone' => $row['behalf'] ?? false, 'details' => $row['details'], 'received_at' => $received->toDateString(),
                'due_at' => $received->copy()->addDays($days)->toDateString(),
                'identity_verified_at' => $verified ? $received->copy()->addDay()->setTime(10, 0) : null, 'identity_method' => $row['verified'] ?? null,
                'outcome' => $row['outcome'] ?? null, 'refusal_reason' => $row['refusal'] ?? null, 'responded_at' => $row['responded'] ?? null,
                'created_at' => $received->copy()->setTime(9, 0), 'updated_at' => $received->copy()->setTime(9, 0),
            ]);

            $events = [[$received->copy()->setTime(9, 0), 'logged', 'Response due '.$dsr->due_at->toFormattedDateString()]];
            if ($verified) {
                $events[] = [$received->copy()->addDay()->setTime(10, 0), 'verify_identity', $row['verified']];
            }
            $events[] = match ($row['status']) {
                'completed' => [$row['responded'], 'complete', $row['outcome']],
                'refused' => [$row['responded'], 'refuse', $row['refusal']],
                'withdrawn' => [$received->copy()->addDays(3)->setTime(14, 0), 'withdraw', 'Requester phoned to say the issue was resolved.'],
                default => null,
            };
            $this->events($dsr, array_filter($events));
            $this->audit('subject_request_logged', $dsr, $received->copy()->setTime(9, 0), $this->admin, ['type' => $row['type']]);
        }

        $this->line('Subject requests: '.count($rows).' added.');
    }

    protected function processingActivities(): void
    {
        if (ProcessingActivity::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->count() >= 3) {
            $this->line('Processing activities: already has several records, skipped.');

            return;
        }

        $review = (int) config('privacy_registers.processing.review_months', 12);
        $rows = [
            ['Payroll and benefits', 'Finance', 'active', now()->subMonths(2), 'Paying salaries and wages, deducting tax, pension and medical aid, and issuing payslips.', ['contract', 'legal_obligation'], ['Employees'],
                ['Identity details', 'Contact details', 'National ID or passport', 'Financial details', 'Employment details'], [], 'Payroll system, bank upload portal.', 'ZIMRA, NSSA, the pension fund and medical aid societies, the bank.', 'Payroll bureau (data processing agreement signed).', '6 years after the tax year', 'Deleted by the payroll bureau; paper payslips shredded.', 'Role-based access, MFA, encrypted backups.', null],
            ['Biometric time and attendance', 'Human Resources', 'active', now()->subMonths(4), 'Recording clock-in and clock-out for estate and mill workers to pay overtime accurately.', ['contract', 'explicit_consent'], ['Employees'],
                ['Identity details', 'Employment details'], ['Biometric'], 'Biometric terminals and the vendor cloud portal.', 'HR and payroll.', 'Time and attendance vendor (agreement in place).', 'Templates deleted 30 days after exit; attendance kept 6 years', 'Vendor deletes templates on the exit checklist.', 'Hashed templates, AES-256 at rest, PIN fallback.', ['countries' => 'South Africa', 'safeguards' => 'Standard contractual clauses in the vendor agreement.']],
            ['Estate clinic patient records', 'Health & Safety', 'active', now()->subMonths(6), 'Treating employees and their families at the estate clinics and keeping fitness-for-work records.', ['health_care'], ['Employees', 'Children', 'Patients'],
                ['Identity details', 'Contact details'], ['Health'], 'Clinic records system, locked paper files.', 'Treating clinicians; referral hospitals with consent.', 'Clinic system vendor.', '10 years after the last visit', 'Paper shredded on site; electronic records anonymised.', 'Clinic staff only, monthly access-log review.', null],
            ['Outgrower contracts and payments', 'Outgrower Services', 'active', now()->subMonths($review + 1), 'Managing cane supply contracts and paying independent growers.', ['contract'], ['Suppliers'],
                ['Identity details', 'Contact details', 'National ID or passport', 'Financial details', 'Location data'], [], 'Outgrower management system, SMS broadcast service.', 'Bank, grower associations.', 'SMS gateway provider.', '7 years after the contract ends', 'Annual purge of expired contracts.', 'Restricted shared drive, portal for payment schedules.', null],
            ['CCTV at the mill and estates', 'Security', 'active', now()->subMonths(3), 'Protecting people, cane and equipment, and investigating incidents.', ['legitimate_interests'], ['Employees', 'Members of the public', 'Suppliers'],
                ['Images or CCTV', 'Location data'], [], 'CCTV recorders at the mill gate, workshops and stores.', 'Security team; police when investigating a crime.', 'None', '30 days unless needed for an investigation', 'Footage overwritten automatically.', 'Recorders in locked rooms, viewing log kept.', null],
            ['Staff recruitment', 'Human Resources', 'active', now()->subMonths(7), 'Receiving and assessing job applications, including for the cutting season.', ['legitimate_interests'], ['Job applicants'],
                ['Identity details', 'Contact details', 'Employment details'], [], 'HR mailbox and a shared folder per vacancy.', 'Hiring managers.', 'None', '6 months after the vacancy closes', 'HR deletes folders quarterly.', 'Restricted folders.', null],
            ['Community sports day photos', 'Legal & Compliance', 'draft', null, 'Publishing photos of community events on the company website and social media.', ['consent'], ['Members of the public', 'Children'],
                ['Images or CCTV'], [], 'To be confirmed with Communications.', null, null, null, null, null, null],
            ['Paper personnel files (legacy)', 'Human Resources', 'retired', null, 'Paper HR files used before the HR system.', ['contract'], ['Employees'],
                ['Identity details', 'Employment details'], [], 'Filing cabinets at head office.', 'None', 'None', 'Until digitised', 'Shredded after digitising.', 'Locked cabinets.', null],
        ];

        foreach ($rows as [$name, $dept, $status, $reviewed, $purpose, $bases, $subjects, $data, $special, $systems, $recipients, $processors, $retention, $disposal, $security, $transfer]) {
            $active = $status === 'active';
            $createdAt = ($reviewed ?? now()->subDays(4))->copy()->subMonth();
            $activity = ProcessingActivity::query()->create([
                'tenant_id' => $this->tenant->id, 'created_by' => $this->admin->id, 'owner_id' => $this->admin->id,
                'department_id' => $this->department($dept)->id, 'reference' => $this->reference(ProcessingActivity::class, 'PA'),
                'name' => $name, 'status' => $status, 'purpose' => $purpose, 'lawful_bases' => $bases, 'subject_categories' => $subjects,
                'data_categories' => $data, 'special_categories' => $special ?: null, 'systems' => $systems, 'recipients' => $recipients,
                'processors' => $processors, 'cross_border_transfer' => (bool) $transfer, 'transfer_countries' => $transfer['countries'] ?? null,
                'transfer_safeguards' => $transfer['safeguards'] ?? null, 'retention_period' => $retention, 'disposal_method' => $disposal,
                'security_measures' => $security, 'last_reviewed_at' => $active ? $reviewed->toDateString() : null,
                'next_review_at' => $active ? $reviewed->copy()->addMonths($review)->toDateString() : null,
                'created_at' => $createdAt, 'updated_at' => $reviewed ?? now()->subDays(4),
            ]);

            $events = [[$createdAt, 'created', null]];
            if ($active) {
                $events[] = [$createdAt->copy()->addDay(), 'activate', null];
            } elseif ($status === 'retired') {
                $events[] = [now()->subMonths(2), 'retire', 'Digitised and verified; the paper files were shredded.'];
            }
            $this->events($activity, $events);
        }

        $this->line('Processing activities: '.count($rows).' added.');
    }

    /* ============================================ POTRAZ assessments & DP1 */

    protected function potrazAssessments(): void
    {
        if (PotrazAssessment::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->exists()) {
            $this->line('POTRAZ assessments: already has records, skipped.');

            return;
        }

        $service = app(PotrazAssessmentService::class);
        $remarks = ['yes' => 'Documented and evidenced.', 'partial' => 'In place at head office; estates still to follow.', 'no' => 'Not yet in place. Action raised.', 'na' => 'Not applicable to our operations.'];

        foreach ([[75, 'completed', 0.75, 'routine', 'onsite', 1.0], [6, 'draft', 0.85, 'voluntary', 'virtual', 0.6]] as $n => [$daysAgo, $status, $maturity, $type, $method, $share]) {
            $date = now()->subDays($daysAgo);
            $answers = $service->emptyAnswers();
            $keys = array_keys($answers);
            foreach (array_slice($keys, 0, (int) ceil(count($keys) * $share)) as $key) {
                $roll = $this->roll("{$this->tenant->id}|potraz|{$n}|{$key}");
                $answer = $roll > 0.97 ? 'na' : ($roll < $maturity ? 'yes' : ($roll < $maturity + 0.15 ? 'partial' : 'no'));
                $answers[$key] = ['answer' => $answer, 'remarks' => $remarks[$answer]];
            }
            $score = $service->score($answers);
            $completed = $status === 'completed';

            $assessment = PotrazAssessment::query()->create([
                'tenant_id' => $this->tenant->id, 'created_by' => $this->admin->id,
                'reference' => sprintf('POTRAZ-%s-%03d', $date->format('Y'), $n + 1), 'controller_name' => $this->tenant->name,
                'sector' => $this->tenant->industry ?: 'Agriculture and sugar production', 'assessment_date' => $date->toDateString(),
                'assessment_type' => $type, 'method' => $method, 'assessors' => $this->admin->name.', '.($this->reviewer?->name ?? 'External assessor'),
                'template_version' => config('potraz_assessment.template_version'), 'answers' => $answers,
                'findings' => $service->emptyFindings(), 'signatory_name' => $completed ? $this->admin->name : null,
                'signed_on' => $completed ? $date->copy()->addDays(2)->toDateString() : null, 'status' => $status,
                'overall_score' => $score['percent'], 'completed_by' => $completed ? $this->admin->id : null,
                'completed_at' => $completed ? $date->copy()->addDays(2)->setTime(15, 0) : null,
                'created_at' => $date->copy()->setTime(9, 0), 'updated_at' => $completed ? $date->copy()->addDays(2)->setTime(15, 0) : now()->subDay(),
            ]);
            $this->audit('potraz_assessment_'.($completed ? 'completed' : 'saved'), $assessment, $assessment->updated_at, $this->admin, ['status' => $status, 'overall_score' => $score['percent']]);
        }

        $this->line('POTRAZ assessments: 2 added.');
    }

    protected function dp1Applications(): void
    {
        if (Dp1Application::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->exists()) {
            $this->line('DP1 applications: already has records, skipped.');

            return;
        }

        $forms = app(Dp1FormService::class);
        $domain = Str::slug(Str::before($this->tenant->name, '('));
        $full = $forms->normalize([
            'entity_name' => $this->tenant->name, 'registration_number' => $this->tenant->registration_number ?: sprintf('%d/19%02d', 400 + $this->tenant->id * 37, 30 + $this->tenant->id * 7),
            'license_number' => '', 'tier' => 'Tier 3', 'entity_type' => 'Private', 'sector' => $this->tenant->industry ?: 'Agriculture and sugar production',
            'address' => $this->orgName()." Head Office\nPrivate Bag 7001\nChiredzi, Zimbabwe", 'phone' => $this->tenant->contact_phone ?: '+263 231 2 6000',
            'email' => $this->tenant->contact_email ?: "privacy@{$domain}.test", 'website' => "https://www.{$domain}.test",
            'dpo_name' => $this->admin->name, 'dpo_phone' => '+263 77 300 4100', 'dpo_email' => $this->admin->email, 'outside_zimbabwe' => 'No',
            'processing' => [
                ['subjects' => 'Employees, seasonal workers', 'data' => 'Identity, contact, payroll, attendance and occupational health records', 'purpose' => 'Employment, payroll and health and safety', 'recipients' => 'ZIMRA, NSSA, pension fund, medical aid', 'grounds' => ['Contractual necessity', 'Legal obligation']],
                ['subjects' => 'Outgrowers', 'data' => 'Identity, contact, bank details, field locations', 'purpose' => 'Cane supply contracts and payments', 'recipients' => 'Bank, grower associations', 'grounds' => ['Consent of data subject']],
                ['subjects' => 'Visitors', 'data' => 'CCTV images, gate register entries', 'purpose' => 'Site security', 'recipients' => 'Police when investigating a crime', 'grounds' => ['Legitimate interest']],
            ],
            'sensitive_applicable' => 'Yes',
            'sensitive' => [
                ['category' => 'Medical records', 'purpose' => 'Estate clinic care and fitness-for-work assessments', 'grounds' => ['Preventive or occupational medicine, public health']],
                ['category' => 'Genetic or biometric information', 'purpose' => 'Biometric time and attendance', 'grounds' => ['Consent of data subject']],
            ],
            'processors_applicable' => 'Yes',
            'processors' => [['name' => 'Payroll bureau', 'contract' => 'Yes'], ['name' => 'Time and attendance vendor', 'contract' => 'Yes'], ['name' => 'SMS gateway provider', 'contract' => 'No']],
            'transfers_applicable' => 'Yes', 'countries' => [['name' => 'South Africa']],
            'overseas_storage' => 'Yes',
            'safeguards' => [
                ['risk' => 'Unauthorised access to payroll data', 'measure' => 'Role-based access, MFA and quarterly access reviews'],
                ['risk' => 'Loss of laptops in the field', 'measure' => 'Full-disk encryption and remote wipe'],
                ['risk' => 'Biometric data exposure at the vendor', 'measure' => 'Hashed templates, encryption and a signed data processing agreement'],
            ],
            'incorporation_applicable' => 'Yes', 'signatory_name' => $this->admin->name, 'declaration_confirmed' => true,
        ]);

        $draft = $full;
        $draft['safeguards'] = array_slice($full['safeguards'], 0, 1);
        $draft['declaration_confirmed'] = false;
        $draft['signatory_name'] = '';

        $submittedOn = now()->subDays(48);
        foreach ([
            ['new', 'submitted', $full, $submittedOn->copy()->subDays(10)],
            ['renewal', 'draft', $draft, now()->subDays(5)],
        ] as [$type, $status, $data, $createdAt]) {
            $application = Dp1Application::query()->create([
                'tenant_id' => $this->tenant->id, 'created_by' => $this->admin->id, 'application_type' => $type, 'status' => $status,
                'template_version' => config('dp1.template_version'), 'data' => $data, 'version' => $status === 'submitted' ? 4 : 1,
                'content_revision' => $status === 'submitted' ? 2 : 1,
                'reviewed_by' => $status === 'submitted' ? ($this->reviewer?->id ?? $this->admin->id) : null,
                'reviewed_at' => $status === 'submitted' ? $submittedOn->copy()->subDays(3) : null,
                'submitted_at' => $status === 'submitted' ? $submittedOn->toDateString() : null,
                'submission_channel' => $status === 'submitted' ? 'POTRAZ email' : null,
                'submission_reference' => $status === 'submitted' ? 'DP1/'.$submittedOn->year.'/'.(1200 + $this->tenant->id * 13) : null,
                'created_at' => $createdAt, 'updated_at' => $status === 'submitted' ? $submittedOn : $createdAt,
            ]);

            $timeline = [['created', null, $createdAt]];
            foreach ($status === 'submitted' ? ['incorporation' => 'Certificate of Incorporation', 'signed' => 'Signed DP1 Application Form'] : ['incorporation' => 'Certificate of Incorporation'] as $kind => $docTitle) {
                $path = "dp1/{$this->tenant->id}/{$application->id}/".Str::uuid().'.pdf';
                $bytes = $this->pdf($docTitle, $kind === 'signed'
                    ? ['Applicant' => [$this->tenant->name], 'Declaration' => ['I confirm that the information in this application is true and complete.'], 'Signed' => [$this->admin->name.', Data Protection Officer']]
                    : ['Company' => [$this->tenant->name], 'Registration number' => [(string) $data['registration_number']], 'Note' => ['Copy certified by the Company Secretary.']]);
                Storage::disk('private')->put($path, $bytes);
                $application->attachments()->create([
                    'uploaded_by' => $this->admin->id, 'kind' => $kind, 'original_name' => Str::slug($docTitle).'.pdf', 'path' => $path,
                    'mime_type' => 'application/pdf', 'size' => strlen($bytes), 'content_revision' => $application->content_revision,
                    'created_at' => $createdAt->copy()->addDay(), 'updated_at' => $createdAt->copy()->addDay(),
                ]);
            }
            if ($status === 'submitted') {
                $timeline[] = ['send_review', 'Ready for review.', $submittedOn->copy()->subDays(5)];
                $timeline[] = ['approve', 'Checked against the DP1 form. Ready to submit.', $submittedOn->copy()->subDays(3)];
                $timeline[] = ['submit', 'Emailed to POTRAZ with the signed form and certificate of incorporation.', $submittedOn];
            }
            foreach ($timeline as [$action, $notes, $at]) {
                $event = $application->events()->make(['user_id' => $action === 'approve' ? ($this->reviewer?->id ?? $this->admin->id) : $this->admin->id, 'action' => $action, 'notes' => $notes]);
                $event->created_at = $event->updated_at = $at;
                $event->save();
                $this->audit('dp1_'.$action, $application, $at, $this->admin, ['status' => $status]);
            }
        }

        $this->line('DP1 applications: 2 added.');
    }

    /* ============================================================ Invitations */

    protected function invitations(): void
    {
        $domain = Str::slug(Str::before($this->tenant->name, '(')).'.test';
        $rows = [
            ['Tsitsi Mabhena', 'Finance', 'employee', now()->subDays(2), null],
            ['Ngonidzashe Mlambo', 'Mill Operations', 'employee', now()->subDays(4), null],
            ['Rumbidzai Chinembiri', 'Legal & Compliance', 'reviewer', now()->subDays(1), null],
            ['Admire Kanengoni', 'Security', 'employee', now()->subDays(12), null], // expired
        ];
        $added = 0;

        foreach ($rows as [$name, $dept, $role, $sentAt, $acceptedAt]) {
            $email = Str::lower(str_replace(' ', '.', $name))."@{$domain}";
            if (Invitation::query()->where('email', $email)->exists()) {
                continue;
            }
            Invitation::query()->create([
                'tenant_id' => $this->tenant->id, 'department_id' => $this->department($dept)->id, 'invited_by' => $this->admin->id,
                'email' => $email, 'name' => $name, 'role' => $role, 'token' => (string) Str::uuid(),
                'expires_at' => $sentAt->copy()->addDays(7), 'accepted_at' => $acceptedAt, 'created_at' => $sentAt, 'updated_at' => $sentAt,
            ]);
            $added++;
        }

        $this->line("Invitations: {$added} added.");
    }

    /* ================================================================ Helpers */

    protected function orgName(): string
    {
        return trim(Str::before($this->tenant->name, '('));
    }

    /** Deterministic 0..1 value, so reruns and both workspaces look varied but stable. */
    protected function roll(string $key): float
    {
        return (crc32($key) % 10000) / 10000;
    }

    protected function reference(string $model, string $prefix): string
    {
        $count = $model::query()->withoutGlobalScope('tenant')->withTrashed()->where('tenant_id', $this->tenant->id)->count();

        return sprintf('%s-%s-%03d', $prefix, now()->format('Y'), $count + 1);
    }

    /** @param  array<int, array{0: CarbonInterface, 1: string, 2: ?string}>  $events */
    protected function events(Model $record, array $events): void
    {
        foreach ($events as [$at, $action, $notes]) {
            $record->events()->create(['user_id' => $this->admin->id, 'action' => $action, 'notes' => $notes, 'created_at' => $at, 'updated_at' => $at]);
        }
    }

    protected function audit(string $action, Model $model, CarbonInterface $at, ?User $user, array $values = []): void
    {
        AuditLog::query()->create([
            'tenant_id' => $this->tenant->id, 'user_id' => $user?->id, 'action' => $action,
            'entity_type' => $model::class, 'entity_id' => $model->getKey(), 'old_values' => null,
            'new_values' => $values ?: null, 'ip_address' => '196.27.'.($this->tenant->id + 100).'.'.(($user?->id ?? 1) % 250),
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36',
            'created_at' => $at,
        ]);
    }

    protected function notify(User $user, string $type, string $title, string $message, ?string $url, CarbonInterface $at, bool $read): void
    {
        AppNotification::query()->create([
            'tenant_id' => $user->tenant_id, 'user_id' => $user->id, 'type' => $type, 'title' => $title, 'message' => $message,
            'action_url' => $url, 'meta' => null, 'is_read' => $read, 'read_at' => $read ? $at->copy()->addHours(3) : null,
            'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    /**
     * A simple, branded-looking PDF so files open and preview properly in the demo.
     *
     * @param  array<string, array<int, string>>  $sections
     */
    protected function pdf(string $title, array $sections): string
    {
        $key = md5($this->tenant->id.$title.serialize($sections));
        if (isset($this->pdfCache[$key])) {
            return $this->pdfCache[$key];
        }

        $color = $this->tenant->primary_color ?: '#0f766e';
        $e = fn (string $text) => e($text);
        $body = '';
        foreach ($sections as $heading => $paragraphs) {
            $body .= '<h2>'.$e($heading).'</h2>';
            $body .= count($paragraphs) > 1
                ? '<ul>'.implode('', array_map(fn ($p) => '<li>'.$e($p).'</li>', $paragraphs)).'</ul>'
                : '<p>'.$e($paragraphs[0] ?? '').'</p>';
        }

        $html = '<html><head><meta charset="utf-8"><style>'
            .'body{font-family:Helvetica,Arial,sans-serif;font-size:11px;color:#1f2937;margin:28px}'
            .".band{border-top:6px solid {$color};padding-top:14px;margin-bottom:18px}"
            .'.org{font-size:10px;letter-spacing:2px;text-transform:uppercase;color:#6b7280}'
            ."h1{font-size:20px;margin:6px 0 2px;color:{$color}}"
            .'h2{font-size:13px;margin:16px 0 6px;border-bottom:1px solid #e5e7eb;padding-bottom:3px}'
            .'li{margin-bottom:4px}.meta{color:#6b7280;font-size:10px}.foot{margin-top:28px;font-size:9px;color:#9ca3af}'
            .'</style></head><body>'
            .'<div class="band"><div class="org">'.$e($this->orgName()).'</div><h1>'.$e($title).'</h1>'
            .'<div class="meta">Document owner: '.$e($this->admin->name).' - Classification: Internal</div></div>'
            .$body
            .'<div class="foot">Sample document generated for demonstration purposes.</div></body></html>';

        $this->pdfCache[$key] = Pdf::loadHTML($html)->setPaper('a4')->output();
        gc_collect_cycles();

        return $this->pdfCache[$key];
    }

    protected function line(string $message): void
    {
        $this->command?->line('  '.$message);
    }
}
