<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Dp1Application;
use App\Models\EmployeeProfile;
use App\Models\Tenant;
use App\Models\User;
use App\Services\CurrentTenantResolver;
use App\Services\Dp1ExportService;
use App\Services\Dp1FormService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use ZipArchive;

class Dp1ApplicationTest extends TestCase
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

    private function application(User $user, string $status = 'draft'): Dp1Application
    {
        return Dp1Application::create([
            'tenant_id' => $user->tenant_id, 'created_by' => $user->id, 'application_type' => 'new',
            'template_version' => config('dp1.template_version'), 'status' => $status,
            'data' => app(Dp1FormService::class)->defaults($user->tenant),
        ])->refresh();
    }

    private function completeData(): array
    {
        return app(Dp1FormService::class)->normalize([
            'entity_name' => 'Example & Sons <Private>', 'registration_number' => 'REG-123', 'tier' => 'Tier 2', 'entity_type' => 'Private',
            'sector' => 'Consulting', 'address' => '123 Example Road, Harare', 'phone' => '+263771000321', 'email' => 'office@example.com',
            'dpo_name' => 'Example DPO', 'dpo_phone' => '+263771000322', 'dpo_email' => 'dpo@example.com', 'outside_zimbabwe' => 'No',
            'processing' => [['subjects' => 'Employees', 'data' => 'Names and payroll details', 'purpose' => 'Payroll administration', 'recipients' => 'Payroll processor', 'grounds' => ['Contractual necessity', 'Legal obligation']]],
            'sensitive_applicable' => 'Yes', 'sensitive' => [['category' => 'Health status', 'purpose' => 'Employee health administration', 'grounds' => ['Consent of data subject']]],
            'processors_applicable' => 'Yes', 'processors' => [['name' => 'Example Processor', 'contract' => 'No']],
            'transfers_applicable' => 'Yes', 'countries' => [['name' => 'South Africa']],
            'overseas_storage' => 'No', 'safeguards' => [['risk' => 'Unauthorized access', 'measure' => 'MFA and quarterly access reviews']],
            'incorporation_applicable' => 'No', 'incorporation_reason' => 'Unincorporated applicant', 'signatory_name' => 'Example Signatory', 'declaration_confirmed' => true,
        ]);
    }

    public function test_company_admin_can_create_prefilled_draft_and_resume_it(): void
    {
        $user = $this->user();
        $this->actingAs($user)->post('/dp1', ['application_type' => 'new'])->assertRedirect();
        $a = Dp1Application::firstOrFail();
        $this->assertSame($user->tenant_id, $a->tenant_id);
        $this->assertSame($user->tenant->name, $a->data['entity_name']);
        $this->get('/dp1/'.$a->id)->assertOk()->assertInertia(fn (Assert $page) => $page->component('dp1/show')->has('sections', 7)->where('canManage', true));
        $this->patch('/dp1/'.$a->id, ['version' => 1, 'data' => ['entity_name' => 'Changed name']])->assertSessionHasNoErrors();
        $this->assertSame('Changed name', $a->fresh()->data['entity_name']);
        $this->assertSame(2, $a->fresh()->version);
        $this->get('/dp1')->assertOk()->assertInertia(fn (Assert $page) => $page->component('dp1/index')->has('applications.data', 1));
    }

    public function test_incomplete_review_is_blocked_and_stale_saves_do_not_overwrite(): void
    {
        $user = $this->user();
        $a = $this->application($user);
        $this->actingAs($user)->post('/dp1/'.$a->id.'/transition', ['action' => 'send_review', 'version' => 1])->assertSessionHasErrors(['data.dpo_name', 'data.processing']);
        $this->assertSame('draft', $a->fresh()->status);
        $this->patch('/dp1/'.$a->id, ['version' => 1, 'data' => ['entity_name' => 'First update']])->assertSessionHasNoErrors();
        $this->patch('/dp1/'.$a->id, ['version' => 1, 'data' => ['entity_name' => 'Stale update']])->assertSessionHasErrors('version');
        $this->assertSame('First update', $a->fresh()->data['entity_name']);
    }

    public function test_conditional_validation_and_server_side_answer_whitelist(): void
    {
        $user = $this->user();
        $a = $this->application($user);
        $data = $this->completeData();
        $data['sensitive_applicable'] = 'No';
        $data['unknown'] = 'must not persist';
        $this->actingAs($user)->patch('/dp1/'.$a->id, ['version' => 1, 'data' => $data, 'status' => 'submitted', 'tenant_id' => 999])->assertSessionHasNoErrors();
        $this->assertSame([], $a->fresh()->data['sensitive']);
        $this->assertArrayNotHasKey('unknown', $a->fresh()->data);
        $this->assertSame('draft', $a->fresh()->status);
        $this->assertSame($user->tenant_id, $a->fresh()->tenant_id);
        $data['outside_zimbabwe'] = 'Yes';
        $a->update(['data' => app(Dp1FormService::class)->normalize($data), 'application_type' => 'renewal']);
        $this->post('/dp1/'.$a->id.'/transition', ['version' => 2, 'action' => 'send_review'])->assertSessionHasErrors(['data.representative_name', 'data.license_number']);
    }

    public function test_tenant_isolation_on_every_record_endpoint_and_employee_denial(): void
    {
        $owner = $this->user();
        $a = $this->application($owner);
        $foreign = $this->user();
        $this->actingAs($foreign)->get('/dp1')->assertInertia(fn (Assert $page) => $page->has('applications.data', 0));
        foreach (['get' => ['', '/export/pdf?version=1', '/export/docx?version=1', '/attachments/1'], 'patch' => [''], 'post' => ['/transition', '/attachments']] as $method => $suffixes) {
            foreach ($suffixes as $suffix) {
                $this->{$method}('/dp1/'.$a->id.$suffix, [])->assertNotFound();
            }
        }
        $employee = $this->user('employee', $owner->tenant);
        $this->actingAs($employee)->get('/dp1')->assertForbidden();
        $this->get('/dp1/'.$a->id)->assertForbidden();
        $this->post('/dp1', ['application_type' => 'new'])->assertForbidden();
        $this->actingAs($owner)->post('/dp1', ['application_type' => 'new', 'tenant_id' => $foreign->tenant_id])->assertSessionHasErrors('tenant_id');
    }

    public function test_complete_review_signed_upload_and_external_submission_flow(): void
    {
        $owner = $this->user();
        $reviewer = $this->user('reviewer', $owner->tenant);
        $a = $this->application($owner);
        $this->actingAs($owner)->patch('/dp1/'.$a->id, ['version' => 1, 'data' => $this->completeData()])->assertSessionHasNoErrors();
        $this->post('/dp1/'.$a->id.'/transition', ['version' => 2, 'action' => 'send_review'])->assertSessionHasNoErrors();
        $this->assertSame('awaiting_review', $a->fresh()->status);
        $this->patch('/dp1/'.$a->id, ['version' => 3, 'data' => $this->completeData()])->assertSessionHasErrors('status');
        $this->actingAs($reviewer)->get('/dp1?status=awaiting_review')->assertInertia(fn (Assert $page) => $page->has('applications.data', 1));
        $this->patch('/dp1/'.$a->id, ['version' => 3, 'data' => $this->completeData()])->assertForbidden();
        $this->post('/dp1/'.$a->id.'/transition', ['version' => 3, 'action' => 'approve', 'notes' => 'Reviewed the answers'])->assertSessionHasNoErrors();
        $this->assertSame('ready', $a->fresh()->status);
        $this->assertNotNull($a->events()->where('action', 'approve')->first()->snapshot);
        $submission = ['action' => 'record_submission', 'version' => 4, 'submitted_at' => now()->toDateString(), 'submission_channel' => 'In person', 'submission_reference' => 'RECEIPT-123'];
        $this->actingAs($owner)->post('/dp1/'.$a->id.'/transition', $submission)->assertSessionHasErrors('signed_file');
        $this->post('/dp1/'.$a->id.'/attachments', ['version' => 4, 'kind' => 'signed', 'file' => UploadedFile::fake()->image('signed.png')])->assertSessionHasNoErrors();
        $file = $a->attachments()->firstOrFail();
        Storage::disk('private')->assertExists($file->path);
        $this->get('/dp1/'.$a->id.'/attachments/'.$file->id)->assertOk()->assertDownload('signed.png');
        $submission['version'] = 5;
        $this->post('/dp1/'.$a->id.'/transition', $submission)->assertSessionHasNoErrors();
        $this->assertSame('submitted', $a->fresh()->status);
        $this->assertSame('RECEIPT-123', $a->fresh()->submission_reference);
        $this->post('/dp1/'.$a->id.'/transition', ['version' => 6, 'action' => 'reopen', 'notes' => 'Cannot change submitted record'])->assertSessionHasErrors('status');
        $this->assertTrue(AuditLog::where('tenant_id', $owner->tenant_id)->where('action', 'dp1_record_submission')->exists());
    }

    public function test_reopening_invalidates_the_old_signed_copy_and_return_requires_reason(): void
    {
        $user = $this->user();
        $a = $this->application($user, 'ready');
        $a->update(['data' => $this->completeData()]);
        $this->actingAs($user)->post('/dp1/'.$a->id.'/attachments', ['version' => 1, 'kind' => 'signed', 'file' => UploadedFile::fake()->image('signed.png')])->assertSessionHasNoErrors();
        $this->post('/dp1/'.$a->id.'/transition', ['version' => 2, 'action' => 'reopen', 'notes' => 'Change required'])->assertSessionHasNoErrors();
        $this->assertSame(2, $a->fresh()->content_revision);
        $this->post('/dp1/'.$a->id.'/transition', ['version' => 3, 'action' => 'send_review'])->assertSessionHasNoErrors();
        $this->post('/dp1/'.$a->id.'/transition', ['version' => 4, 'action' => 'return'])->assertSessionHasErrors('notes');
        $this->post('/dp1/'.$a->id.'/transition', ['version' => 4, 'action' => 'approve'])->assertSessionHasNoErrors();
        $this->post('/dp1/'.$a->id.'/transition', ['version' => 5, 'action' => 'record_submission', 'submitted_at' => now()->toDateString(), 'submission_channel' => 'Email', 'submission_reference' => 'Mail reference'])->assertSessionHasErrors('signed_file');
    }

    public function test_certificate_required_when_applicable_and_upload_restrictions(): void
    {
        $user = $this->user();
        $a = $this->application($user);
        $data = $this->completeData();
        $data['incorporation_applicable'] = 'Yes';
        $a->update(['data' => $data]);
        $this->actingAs($user)->post('/dp1/'.$a->id.'/transition', ['version' => 1, 'action' => 'send_review'])->assertSessionHasErrors('incorporation_file');
        $this->post('/dp1/'.$a->id.'/attachments', ['version' => 1, 'kind' => 'signed', 'file' => UploadedFile::fake()->image('signed.png')])->assertSessionHasErrors('status');
        $this->post('/dp1/'.$a->id.'/attachments', ['version' => 1, 'kind' => 'incorporation', 'file' => UploadedFile::fake()->create('script.html', 1, 'text/html')])->assertSessionHasErrors('file');
        $this->post('/dp1/'.$a->id.'/attachments', ['version' => 1, 'kind' => 'incorporation', 'file' => UploadedFile::fake()->image('certificate.png')])->assertSessionHasNoErrors();
        $this->post('/dp1/'.$a->id.'/transition', ['version' => 2, 'action' => 'send_review'])->assertSessionHasNoErrors();
        $this->assertSame('awaiting_review', $a->fresh()->status);
    }

    public function test_exports_include_answers_repeating_rows_and_blank_office_fields(): void
    {
        $user = $this->user();
        $a = $this->application($user);
        $data = $this->completeData();
        $data['processing'][] = [...$data['processing'][0], 'subjects' => 'Customers'];
        $data['safeguards'][] = ['risk' => 'Loss of data', 'measure' => 'Daily backups and restore tests'];
        $a->update(['data' => $data]);
        $this->actingAs($user)->get('/dp1/'.$a->id.'/export/pdf?version=1')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $response = $this->get('/dp1/'.$a->id.'/export/docx?version=1')->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'dp1-test');
        try {
            file_put_contents($path, $response->getContent());
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path));
            $xml = $zip->getFromName('word/document.xml');
            $zip->close();
            $doc = new \DOMDocument;
            $this->assertTrue($doc->loadXML($xml));
            foreach (['Example & Sons <Private>', 'Customers', 'Example Processor', 'South Africa', 'Health status', 'Daily backups and restore tests', 'Example Signatory', 'DRAFT FOR REVIEW', 'FOR OFFICE USE ONLY'] as $text) {
                $this->assertStringContainsString($text, $doc->textContent);
            }
            $this->assertStringContainsString('[X] Private', $doc->textContent);
            $this->assertStringNotContainsString('Reviewed the answers', $doc->textContent);
            if (getenv('DP1_QA_DIR')) {
                file_put_contents(getenv('DP1_QA_DIR').'/dp1-sample.docx', $response->getContent());
                file_put_contents(getenv('DP1_QA_DIR').'/dp1-sample.pdf', app(Dp1ExportService::class)->export($a, 'pdf'));
            }
        } finally {
            unlink($path);
        }
    }
}
