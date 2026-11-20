<?php

namespace Tests\Feature;

use App\Enums\DocumentCategory;
use App\Enums\DocumentStatus;
use App\Models\Department;
use App\Models\Document;
use App\Models\EmployeeProfile;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DocumentFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    protected function superAdmin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('super_admin');

        return $user;
    }

    protected function companyAdmin(): User
    {
        $tenant = Tenant::factory()->create(['status' => 'active']);
        $department = Department::factory()->create(['tenant_id' => $tenant->id]);

        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole('company_admin');

        EmployeeProfile::factory()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'department_id' => $department->id,
            'job_title' => 'Company Admin',
            'branch' => 'Harare',
            'phone' => '+263771000321',
        ]);

        return $user;
    }

    protected function makeStoredDocument(array $attributes = []): Document
    {
        $path = $attributes['file_path'] ?? 'documents/'.Str::uuid().'.pdf';
        Storage::disk('private')->put($path, 'document content');

        return Document::factory()->create([
            ...$attributes,
            'file_path' => $path,
        ]);
    }

    // ---------------------------------------------------------------- public

    public function test_public_documents_page_lists_only_published_documents(): void
    {
        Document::factory()->link()->create(['title' => 'Published Act', 'status' => DocumentStatus::Published]);
        Document::factory()->link()->draft()->create(['title' => 'Draft Act']);
        Document::factory()->link()->archived()->create(['title' => 'Archived Act']);

        $this->get(route('documents.public'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('documents')
                ->has('documents', 1)
                ->where('documents.0.title', 'Published Act')
                ->where('totalCount', 1));
    }

    public function test_public_documents_page_is_reachable_by_guests(): void
    {
        $this->assertGuest();

        $this->get(route('documents.public'))->assertOk();
    }

    public function test_public_documents_page_filters_by_category_and_search(): void
    {
        Document::factory()->link()->create([
            'title' => 'Data Protection Act',
            'category' => DocumentCategory::Act,
        ]);
        Document::factory()->link()->create([
            'title' => 'Registration Form DP1',
            'category' => DocumentCategory::Form,
        ]);

        $this->get(route('documents.public', ['category' => DocumentCategory::Form->value]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('documents', 1)
                ->where('documents.0.title', 'Registration Form DP1'));

        $this->get(route('documents.public', ['search' => 'Protection']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('documents', 1)
                ->where('documents.0.title', 'Data Protection Act'));
    }

    public function test_category_facets_only_include_categories_with_published_documents(): void
    {
        Document::factory()->link()->create(['category' => DocumentCategory::Act]);
        Document::factory()->link()->draft()->create(['category' => DocumentCategory::Form]);

        $this->get(route('documents.public'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('categories', 1)
                ->where('categories.0.value', DocumentCategory::Act->value)
                ->where('categories.0.count', 1));
    }

    public function test_downloading_a_hosted_document_streams_the_file_and_counts_the_download(): void
    {
        $document = $this->makeStoredDocument([
            'status' => DocumentStatus::Published,
            'original_name' => 'cdpa.pdf',
        ]);

        $this->get(route('documents.download', $document->slug))
            ->assertOk()
            ->assertDownload('cdpa.pdf');

        $this->assertSame(1, $document->fresh()->download_count);
    }

    public function test_downloading_a_link_document_redirects_to_the_external_url(): void
    {
        $document = Document::factory()->link('https://example.org/act.pdf')->create([
            'status' => DocumentStatus::Published,
        ]);

        $this->get(route('documents.download', $document->slug))
            ->assertRedirect('https://example.org/act.pdf');
    }

    public function test_unpublished_documents_cannot_be_downloaded(): void
    {
        $document = $this->makeStoredDocument(['status' => DocumentStatus::Draft]);

        $this->get(route('documents.download', $document->slug))->assertNotFound();
    }

    // ----------------------------------------------------------------- admin

    public function test_super_admin_can_view_the_document_admin_page(): void
    {
        Document::factory()->link()->create();

        $this->actingAs($this->superAdmin())
            ->get(route('documents.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('documents/index')
                ->has('documents.data', 1)
                ->where('can.create', true));
    }

    public function test_company_admin_cannot_manage_documents(): void
    {
        $this->actingAs($this->companyAdmin())
            ->get(route('documents.index'))
            ->assertForbidden();
    }

    public function test_guests_are_redirected_from_the_document_admin_page(): void
    {
        $this->get(route('documents.index'))->assertRedirect('/login');
    }

    public function test_super_admin_can_create_a_link_document(): void
    {
        $this->actingAs($this->superAdmin())
            ->post(route('documents.store'), [
                'title' => 'Cyber and Data Protection Act',
                'description' => 'The core Zimbabwe law.',
                'category' => DocumentCategory::Act->value,
                'status' => DocumentStatus::Published->value,
                'source_type' => Document::SOURCE_LINK,
                'external_url' => 'https://example.org/act.pdf',
                'publisher' => 'ICT Ministry',
                'is_featured' => true,
                'sort_order' => 1,
            ])
            ->assertRedirect();

        $document = Document::query()->firstOrFail();

        $this->assertSame('cyber-and-data-protection-act', $document->slug);
        $this->assertSame('https://example.org/act.pdf', $document->external_url);
        $this->assertTrue($document->is_featured);
        $this->assertNull($document->file_path);
    }

    public function test_super_admin_can_upload_a_document_file(): void
    {
        $this->actingAs($this->superAdmin())
            ->post(route('documents.store'), [
                'title' => 'Form DP1',
                'category' => DocumentCategory::Form->value,
                'status' => DocumentStatus::Published->value,
                'source_type' => Document::SOURCE_FILE,
                'file' => UploadedFile::fake()->create('form-dp1.pdf', 120, 'application/pdf'),
            ])
            ->assertRedirect();

        $document = Document::query()->firstOrFail();

        $this->assertSame('form-dp1.pdf', $document->original_name);
        Storage::disk('private')->assertExists($document->file_path);
    }

    public function test_a_link_document_requires_an_external_url(): void
    {
        $this->actingAs($this->superAdmin())
            ->post(route('documents.store'), [
                'title' => 'Missing link',
                'category' => DocumentCategory::Act->value,
                'status' => DocumentStatus::Draft->value,
                'source_type' => Document::SOURCE_LINK,
            ])
            ->assertSessionHasErrors('external_url');

        $this->assertSame(0, Document::query()->count());
    }

    public function test_a_file_document_requires_an_upload(): void
    {
        $this->actingAs($this->superAdmin())
            ->post(route('documents.store'), [
                'title' => 'Missing file',
                'category' => DocumentCategory::Act->value,
                'status' => DocumentStatus::Draft->value,
                'source_type' => Document::SOURCE_FILE,
            ])
            ->assertSessionHasErrors('file');

        $this->assertSame(0, Document::query()->count());
    }

    public function test_duplicate_titles_receive_unique_slugs(): void
    {
        $admin = $this->superAdmin();

        foreach (range(1, 2) as $ignored) {
            $this->actingAs($admin)->post(route('documents.store'), [
                'title' => 'Annual Report',
                'category' => DocumentCategory::Report->value,
                'status' => DocumentStatus::Published->value,
                'source_type' => Document::SOURCE_LINK,
                'external_url' => 'https://example.org/report.pdf',
            ])->assertRedirect();
        }

        $this->assertSame(
            ['annual-report', 'annual-report-2'],
            Document::query()->orderBy('id')->pluck('slug')->all(),
        );
    }

    public function test_switching_a_document_from_file_to_link_removes_the_stored_file(): void
    {
        $document = $this->makeStoredDocument(['title' => 'Guideline']);
        $path = $document->file_path;

        $this->actingAs($this->superAdmin())
            ->post(route('documents.update', $document), [
                'title' => 'Guideline',
                'category' => DocumentCategory::Guideline->value,
                'status' => DocumentStatus::Published->value,
                'source_type' => Document::SOURCE_LINK,
                'external_url' => 'https://example.org/guideline',
            ])
            ->assertRedirect();

        $document->refresh();

        $this->assertSame(Document::SOURCE_LINK, $document->source_type);
        $this->assertNull($document->file_path);
        $this->assertSame(0, $document->file_size);
        Storage::disk('private')->assertMissing($path);
    }

    public function test_updating_without_a_new_upload_keeps_the_existing_file(): void
    {
        $document = $this->makeStoredDocument(['title' => 'Guideline', 'original_name' => 'guide.pdf']);
        $path = $document->file_path;

        $this->actingAs($this->superAdmin())
            ->post(route('documents.update', $document), [
                'title' => 'Guideline v2',
                'category' => DocumentCategory::Guideline->value,
                'status' => DocumentStatus::Published->value,
                'source_type' => Document::SOURCE_FILE,
            ])
            ->assertRedirect();

        $document->refresh();

        $this->assertSame('Guideline v2', $document->title);
        $this->assertSame('guideline-v2', $document->slug);
        $this->assertSame($path, $document->file_path);
        Storage::disk('private')->assertExists($path);
    }

    public function test_replacing_the_upload_deletes_the_previous_file(): void
    {
        $document = $this->makeStoredDocument(['title' => 'Guideline']);
        $oldPath = $document->file_path;

        $this->actingAs($this->superAdmin())
            ->post(route('documents.update', $document), [
                'title' => 'Guideline',
                'category' => DocumentCategory::Guideline->value,
                'status' => DocumentStatus::Published->value,
                'source_type' => Document::SOURCE_FILE,
                'file' => UploadedFile::fake()->create('new-guide.pdf', 90, 'application/pdf'),
            ])
            ->assertRedirect();

        $document->refresh();

        $this->assertSame('new-guide.pdf', $document->original_name);
        $this->assertNotSame($oldPath, $document->file_path);
        Storage::disk('private')->assertMissing($oldPath);
        Storage::disk('private')->assertExists($document->file_path);
    }

    public function test_company_admin_cannot_create_a_document(): void
    {
        $this->actingAs($this->companyAdmin())
            ->post(route('documents.store'), [
                'title' => 'Unauthorised',
                'category' => DocumentCategory::Act->value,
                'status' => DocumentStatus::Published->value,
                'source_type' => Document::SOURCE_LINK,
                'external_url' => 'https://example.org/act.pdf',
            ])
            ->assertForbidden();

        $this->assertSame(0, Document::query()->count());
    }

    public function test_super_admin_can_delete_a_document_and_its_file(): void
    {
        $document = $this->makeStoredDocument();
        $path = $document->file_path;

        $this->actingAs($this->superAdmin())
            ->delete(route('documents.destroy', $document))
            ->assertRedirect();

        $this->assertSoftDeleted('documents', ['id' => $document->id]);
        Storage::disk('private')->assertMissing($path);
    }
}
