<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\DataBreach;
use App\Models\DataSubjectRequest;
use App\Models\Department;
use App\Models\Dpia;
use App\Models\EmployeeProfile;
use App\Models\ExportRequest;
use App\Models\ProcessingActivity;
use App\Models\Tenant;
use App\Models\User;
use App\Services\CurrentTenantResolver;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PrivacyRegistersTest extends TestCase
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
            'job_title' => 'Data protection officer', 'branch' => 'Harare', 'phone' => '+263771000999',
        ]);

        return $user;
    }

    /** Act as a user with their tenant resolved (the resolver is a singleton in tests). */
    private function as(User $user): static
    {
        app(CurrentTenantResolver::class)->set($user->tenant);

        return $this->actingAs($user);
    }

    private function logBreach(User $user, array $overrides = []): DataBreach
    {
        $this->as($user)->post('/breaches', [
            'title' => 'Payroll file emailed to the wrong client',
            'discovered_at' => now()->subHours(2)->toIso8601String(),
            ...$overrides,
        ])->assertSessionHasNoErrors()->assertRedirect();

        return DataBreach::query()->latest('id')->firstOrFail();
    }

    /* ---------------- Breach register ---------------- */

    public function test_logging_a_breach_sets_reference_owner_and_notification_deadline(): void
    {
        $admin = $this->user();
        $breach = $this->logBreach($admin);

        $this->assertSame(sprintf('BR-%s-001', now()->format('Y')), $breach->reference);
        $this->assertSame($admin->id, $breach->owner_id);
        $this->assertSame('open', $breach->status);
        $this->assertTrue($breach->notificationOutstanding());
        $this->assertFalse($breach->notificationOverdue());
        $this->assertTrue($breach->notificationDeadline()->equalTo($breach->discovered_at->copy()->addHours(24)));
        $this->assertDatabaseHas('register_events', ['record_type' => DataBreach::class, 'record_id' => $breach->id, 'action' => 'logged']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'breach_logged', 'entity_id' => $breach->id]);

        $this->as($admin)->get('/breaches')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('breaches/index')
            ->where('stats.open', 1)
            ->where('stats.notification_outstanding', 1)
            ->where('stats.notification_overdue', 0)
            ->where('breaches.data.0.reference', $breach->reference));
    }

    public function test_a_breach_past_the_deadline_is_flagged_overdue(): void
    {
        $admin = $this->user();
        $breach = $this->logBreach($admin, ['discovered_at' => now()->subHours(30)->toIso8601String()]);

        $this->assertTrue($breach->notificationOverdue());
        $this->as($admin)->get('/breaches?status=notification_overdue')->assertInertia(fn (Assert $page) => $page
            ->where('stats.notification_overdue', 1)
            ->has('breaches.data', 1));
    }

    public function test_deciding_not_to_notify_the_regulator_needs_a_reason(): void
    {
        $admin = $this->user();
        $breach = $this->logBreach($admin);

        $this->as($admin)->patch("/breaches/{$breach->id}", ['version' => 1, 'regulator_notification_required' => false])
            ->assertSessionHasErrors('notification_decision_reason');

        $this->patch("/breaches/{$breach->id}", [
            'version' => 1,
            'regulator_notification_required' => false,
            'notification_decision_reason' => 'Encrypted laptop, key not compromised.',
        ])->assertSessionHasNoErrors();

        $this->assertFalse($breach->fresh()->notificationOutstanding());
    }

    public function test_closing_a_breach_requires_both_notification_decisions(): void
    {
        $admin = $this->user();
        $breach = $this->logBreach($admin);

        $this->as($admin)->post("/breaches/{$breach->id}/transition", ['version' => 1, 'action' => 'close', 'notes' => 'Done'])
            ->assertSessionHasErrors(['regulator_notification_required', 'subjects_notification_required']);

        $this->patch("/breaches/{$breach->id}", [
            'version' => 1,
            'regulator_notification_required' => true,
            'regulator_notified_at' => now()->subHour()->toIso8601String(),
            'regulator_reference' => 'POTRAZ/DPA/2026/17',
            'subjects_notification_required' => false,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('register_events', ['record_id' => $breach->id, 'action' => 'regulator_notified']);

        $this->post("/breaches/{$breach->id}/transition", ['version' => 2, 'action' => 'close', 'notes' => 'Client deleted the email; staff retrained.'])
            ->assertSessionHasNoErrors();

        $breach->refresh();
        $this->assertSame('closed', $breach->status);
        $this->assertNotNull($breach->closed_at);
        $this->assertNotNull($breach->contained_at);

        // Closed breaches are read-only until reopened.
        $this->patch("/breaches/{$breach->id}", ['version' => 3, 'title' => 'Changed'])->assertSessionHasErrors('status');
    }

    public function test_stale_versions_are_rejected(): void
    {
        $admin = $this->user();
        $breach = $this->logBreach($admin);

        $this->as($admin)->patch("/breaches/{$breach->id}", ['version' => 1, 'risk_level' => 'high'])->assertSessionHasNoErrors();
        $this->patch("/breaches/{$breach->id}", ['version' => 1, 'risk_level' => 'low'])->assertSessionHasErrors('version');
        $this->assertSame('high', $breach->fresh()->risk_level);
    }

    public function test_registers_are_isolated_by_organisation_and_role(): void
    {
        $admin = $this->user();
        $breach = $this->logBreach($admin);
        $otherAdmin = $this->user();
        $employee = $this->user('employee', $admin->tenant);

        $this->as($otherAdmin)->get("/breaches/{$breach->id}")->assertNotFound();
        $this->as($otherAdmin)->get('/breaches')->assertInertia(fn (Assert $page) => $page->where('stats.total', 0));

        $this->as($employee)->get('/breaches')->assertForbidden();
        $this->as($employee)->get('/subject-requests')->assertForbidden();
        $this->as($employee)->get('/processing-activities')->assertForbidden();

        // Reviewers (DPOs) can work the registers too.
        $reviewer = $this->user('reviewer', $admin->tenant);
        $this->as($reviewer)->get("/breaches/{$breach->id}")->assertOk();
    }

    public function test_attachments_are_stored_privately_and_downloadable(): void
    {
        $admin = $this->user();
        $breach = $this->logBreach($admin);

        $this->as($admin)->post("/breaches/{$breach->id}/attachments", [
            'version' => 1,
            'file' => UploadedFile::fake()->create('incident-log.pdf', 120, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $attachment = $breach->attachments()->firstOrFail();
        Storage::disk('private')->assertExists($attachment->path);
        $this->get("/breaches/{$breach->id}/attachments/{$attachment->id}")->assertOk();

        $otherAdmin = $this->user();
        $this->as($otherAdmin)->get("/breaches/{$breach->id}/attachments/{$attachment->id}")->assertNotFound();
    }

    /* ---------------- Data subject requests ---------------- */

    public function test_subject_request_due_date_and_identity_check_before_completion(): void
    {
        $admin = $this->user();
        $this->as($admin)->post('/subject-requests', [
            'requester_name' => 'Tendai Moyo',
            'requester_email' => 'tendai@example.com',
            'request_type' => 'access',
            'channel' => 'email',
            'received_at' => now()->subDays(3)->toDateString(),
        ])->assertSessionHasNoErrors();
        $dsr = DataSubjectRequest::query()->firstOrFail();

        $this->assertSame(sprintf('DSR-%s-001', now()->format('Y')), $dsr->reference);
        $this->assertSame(now()->subDays(3)->addDays(30)->toDateString(), $dsr->due_at->toDateString());

        $this->post("/subject-requests/{$dsr->id}/transition", ['version' => 1, 'action' => 'complete', 'notes' => 'Sent a copy'])
            ->assertSessionHasErrors('identity_method');

        $this->post("/subject-requests/{$dsr->id}/transition", ['version' => 1, 'action' => 'verify_identity', 'identity_method' => 'National ID checked in person'])
            ->assertSessionHasNoErrors();
        $this->assertSame('in_progress', $dsr->fresh()->status);

        $this->post("/subject-requests/{$dsr->id}/transition", ['version' => 2, 'action' => 'complete', 'notes' => 'Sent a copy of HR file by email.'])
            ->assertSessionHasNoErrors();
        $dsr->refresh();
        $this->assertSame('completed', $dsr->status);
        $this->assertNotNull($dsr->responded_at);
        $this->assertSame('Sent a copy of HR file by email.', $dsr->outcome);
    }

    public function test_changing_a_subject_request_due_date_needs_a_reason(): void
    {
        $admin = $this->user();
        $this->as($admin)->post('/subject-requests', [
            'requester_name' => 'Rudo Chikore', 'request_type' => 'deletion', 'received_at' => now()->toDateString(),
        ])->assertSessionHasNoErrors();
        $dsr = DataSubjectRequest::query()->firstOrFail();
        $later = $dsr->due_at->copy()->addDays(14)->toDateString();

        $this->patch("/subject-requests/{$dsr->id}", ['version' => 1, 'due_at' => $later])->assertSessionHasErrors('due_change_reason');
        $this->patch("/subject-requests/{$dsr->id}", ['version' => 1, 'due_at' => $later, 'due_change_reason' => 'Extension agreed with the requester.'])
            ->assertSessionHasNoErrors();

        $this->assertSame($later, $dsr->fresh()->due_at->toDateString());
        $this->assertDatabaseHas('register_events', ['record_id' => $dsr->id, 'action' => 'due_date_changed']);
    }

    /* ---------------- Processing register ---------------- */

    public function test_activity_needs_required_details_before_it_goes_on_the_register(): void
    {
        $admin = $this->user();
        $this->as($admin)->post('/processing-activities', ['name' => 'Payroll processing'])->assertSessionHasNoErrors();
        $activity = ProcessingActivity::query()->firstOrFail();
        $this->assertSame('draft', $activity->status);

        $this->post("/processing-activities/{$activity->id}/transition", ['version' => 1, 'action' => 'activate'])
            ->assertSessionHasErrors(['purpose', 'lawful_bases', 'subject_categories', 'data_categories', 'retention_period']);

        $this->patch("/processing-activities/{$activity->id}", [
            'version' => 1,
            'purpose' => 'Paying staff and meeting tax obligations.',
            'lawful_bases' => ['legal_obligation', 'contract'],
            'subject_categories' => ['Employees'],
            'data_categories' => ['Identity details', 'Financial details', ''],
            'special_categories' => [],
            'retention_period' => '7 years after employment ends',
            'cross_border_transfer' => true,
        ])->assertSessionHasNoErrors();

        $activity->refresh();
        $this->assertSame(['Identity details', 'Financial details'], $activity->data_categories);
        $this->assertNull($activity->special_categories);

        $this->post("/processing-activities/{$activity->id}/transition", ['version' => 2, 'action' => 'activate'])
            ->assertSessionHasErrors('transfer_countries');

        $this->patch("/processing-activities/{$activity->id}", ['version' => 2, 'transfer_countries' => 'South Africa'])->assertSessionHasNoErrors();
        $this->post("/processing-activities/{$activity->id}/transition", ['version' => 3, 'action' => 'activate'])->assertSessionHasNoErrors();

        $activity->refresh();
        $this->assertSame('active', $activity->status);
        $this->assertSame(now()->addMonths(12)->toDateString(), $activity->next_review_at->toDateString());

        $this->get('/processing-activities?flag=cross_border')->assertInertia(fn (Assert $page) => $page
            ->where('stats.active', 1)
            ->where('stats.cross_border', 1)
            ->has('activities.data', 1));
    }

    public function test_activity_cannot_link_another_organisations_dpia_or_department(): void
    {
        $admin = $this->user();
        $this->as($admin)->post('/processing-activities', ['name' => 'CCTV'])->assertSessionHasNoErrors();
        $activity = ProcessingActivity::query()->firstOrFail();

        $other = Tenant::factory()->create(['status' => 'active']);
        $foreignDpia = Dpia::withoutGlobalScopes()->create([
            'tenant_id' => $other->id, 'reference' => 'DPIA-2026-001', 'title' => 'Other', 'status' => 'draft',
            'template_version' => '1', 'data' => [],
        ]);
        $foreignDepartment = Department::factory()->create(['tenant_id' => $other->id]);

        $this->as($admin)->patch("/processing-activities/{$activity->id}", ['version' => 1, 'dpia_id' => $foreignDpia->id, 'department_id' => $foreignDepartment->id])
            ->assertSessionHasErrors(['dpia_id', 'department_id']);
    }

    /* ---------------- Reminders and exports ---------------- */

    public function test_deadline_reminders_notify_owners_once_per_interval(): void
    {
        Notification::fake();
        $admin = $this->user();
        $breach = $this->logBreach($admin, ['discovered_at' => now()->subHours(20)->toIso8601String()]);

        $this->as($admin)->post('/subject-requests', [
            'requester_name' => 'Farai Ncube', 'request_type' => 'access', 'received_at' => now()->subDays(27)->toDateString(),
        ])->assertSessionHasNoErrors();

        $this->post('/processing-activities', ['name' => 'Recruitment'])->assertSessionHasNoErrors();
        ProcessingActivity::query()->firstOrFail()->forceFill(['status' => 'active', 'next_review_at' => now()->subDay()->toDateString()])->save();

        // An already-notified breach and a completed request get no reminders.
        $notified = $this->logBreach($admin, ['title' => 'Already handled']);
        $notified->forceFill(['regulator_notified_at' => now()])->save();

        $this->artisan('privacy:send-deadline-reminders')->assertSuccessful();

        $this->assertSame(1, AppNotification::withoutGlobalScopes()->where('user_id', $admin->id)->where('type', 'breach_notification_due')->count());
        $this->assertSame(1, AppNotification::withoutGlobalScopes()->where('user_id', $admin->id)->where('type', 'subject_request_due')->count());
        $this->assertSame(1, AppNotification::withoutGlobalScopes()->where('user_id', $admin->id)->where('type', 'processing_review_due')->count());
        $this->assertNotNull($breach->fresh()->last_reminded_at);

        // Running again straight away does not repeat them.
        $this->artisan('privacy:send-deadline-reminders')->assertSuccessful();
        $this->assertSame(3, AppNotification::withoutGlobalScopes()->where('user_id', $admin->id)->count());
    }

    public function test_reminders_go_to_company_admins_when_nobody_owns_the_record(): void
    {
        Notification::fake();
        $admin = $this->user();
        $secondAdmin = $this->user('company_admin', $admin->tenant);
        $breach = $this->logBreach($admin);
        $breach->forceFill(['owner_id' => null])->save();

        $this->artisan('privacy:send-deadline-reminders')->assertSuccessful();

        foreach ([$admin, $secondAdmin] as $recipient) {
            $this->assertSame(1, AppNotification::withoutGlobalScopes()->where('user_id', $recipient->id)->where('type', 'breach_notification_due')->count());
        }
    }

    public function test_register_exports_are_queued(): void
    {
        Queue::fake();
        $admin = $this->user();
        $this->logBreach($admin);

        $this->as($admin)->get('/breaches?export=xlsx')->assertRedirect();
        $this->get('/subject-requests?export=xlsx')->assertRedirect();
        // The processing register downloads directly rather than being queued.
        $this->get('/processing-activities?export=xlsx')->assertOk()->assertDownload();

        $this->assertEqualsCanonicalizing(
            ['breaches.index', 'subject-requests.index'],
            ExportRequest::query()->pluck('source')->all(),
        );
    }
}
