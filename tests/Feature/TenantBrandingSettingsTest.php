<?php

namespace Tests\Feature;

use App\Models\EmployeeProfile;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\TenantActivatedNotification;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TenantBrandingSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_admin_can_update_own_tenant_branding_and_replace_logo(): void
    {
        Storage::fake('public');
        $this->seed(RolesAndPermissionsSeeder::class);

        $tenant = Tenant::factory()->create(['status' => 'active']);
        $companyAdmin = User::factory()->forTenant($tenant)->create();
        $companyAdmin->assignRole('company_admin');

        EmployeeProfile::factory()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $companyAdmin->id,
            'job_title' => 'Company Administrator',
            'branch' => 'Harare',
            'phone' => '+263771000000',
        ]);

        $firstLogo = $this->fakePngUpload('tenant-logo.png');

        $this->actingAs($companyAdmin)
            ->post(route('settings.branding.update'), [
                'primary_color' => '#123456',
                'logo' => $firstLogo,
            ])
            ->assertRedirect();

        $tenant->refresh();

        $this->assertSame('#123456', $tenant->primary_color);
        $this->assertNotNull($tenant->logo_path);
        Storage::disk('public')->assertExists($tenant->logo_path);

        $oldLogoPath = $tenant->logo_path;
        $secondLogo = $this->fakePngUpload('tenant-logo-2.png');

        $this->actingAs($companyAdmin)
            ->post(route('settings.branding.update'), [
                'primary_color' => '#654321',
                'logo' => $secondLogo,
            ])
            ->assertRedirect();

        $tenant->refresh();

        $this->assertSame('#654321', $tenant->primary_color);
        $this->assertNotSame($oldLogoPath, $tenant->logo_path);
        Storage::disk('public')->assertMissing($oldLogoPath);
        Storage::disk('public')->assertExists($tenant->logo_path);
    }

    public function test_company_admin_cannot_change_another_tenants_branding(): void
    {
        Storage::fake('public');
        $this->seed(RolesAndPermissionsSeeder::class);

        $tenant = Tenant::factory()->create(['status' => 'active']);
        $otherTenant = Tenant::factory()->create(['status' => 'active', 'primary_color' => '#083D77']);

        $companyAdmin = User::factory()->forTenant($tenant)->create();
        $companyAdmin->assignRole('company_admin');

        EmployeeProfile::factory()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $companyAdmin->id,
            'job_title' => 'Company Administrator',
            'branch' => 'Harare',
            'phone' => '+263771000000',
        ]);

        $this->actingAs($companyAdmin)
            ->post(route('settings.branding.update'), [
                'tenant_id' => $otherTenant->id,
                'primary_color' => '#FF6600',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('tenants', [
            'id' => $tenant->id,
            'primary_color' => '#FF6600',
        ]);

        $this->assertDatabaseHas('tenants', [
            'id' => $otherTenant->id,
            'primary_color' => '#083D77',
        ]);
    }

    public function test_super_admin_can_open_branding_settings_for_selected_tenant(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');

        $tenant = Tenant::factory()->create([
            'name' => 'Selected Workspace',
            'status' => 'active',
            'primary_color' => '#2255AA',
        ]);

        $this->actingAs($superAdmin)
            ->get(route('settings.branding.edit', ['tenant_id' => $tenant->id]))
            ->assertOk()
            ->assertSee('Selected Workspace')
            ->assertSee('#2255AA');
    }

    public function test_super_admin_can_update_selected_tenant_branding(): void
    {
        Storage::fake('public');
        $this->seed(RolesAndPermissionsSeeder::class);

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');

        $tenant = Tenant::factory()->create([
            'status' => 'active',
            'primary_color' => '#083D77',
        ]);

        $this->actingAs($superAdmin)
            ->post(route('settings.branding.update', ['tenant_id' => $tenant->id]), [
                'tenant_id' => $tenant->id,
                'primary_color' => '#AA4400',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('tenants', [
            'id' => $tenant->id,
            'primary_color' => '#AA4400',
        ]);
    }

    public function test_tenant_lifecycle_email_uses_tenant_branding_when_present(): void
    {
        Storage::fake('public');
        $this->seed(RolesAndPermissionsSeeder::class);

        Storage::disk('public')->put('tenant-branding/logo.png', 'logo');

        $tenant = Tenant::factory()->create([
            'name' => 'Branded Tenant',
            'status' => 'active',
            'logo_path' => 'tenant-branding/logo.png',
            'primary_color' => '#3355AA',
        ]);

        $notification = new TenantActivatedNotification($tenant, '/dashboard');
        $mail = $notification->toMail(new \stdClass);
        $html = app('view')->make($mail->view, $mail->viewData)->render();

        $this->assertStringContainsString('#3355AA', $html);
        $this->assertStringContainsString(Storage::disk('public')->url('tenant-branding/logo.png'), $html);
        $this->assertStringContainsString('Branded Tenant', $html);
    }

    public function test_super_admin_can_set_platform_branding_used_as_workspace_default(): void
    {
        Storage::fake('public');
        $this->seed(RolesAndPermissionsSeeder::class);

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');

        $this->actingAs($superAdmin)
            ->post(route('settings.branding.update'), [
                'scope' => 'platform',
                'app_name' => 'Acme Privacy Hub',
                'primary_color' => '#14532D',
                'accent_color' => '#84CC16',
                'logo' => $this->fakePngUpload('acme.png'),
                'icon' => $this->fakePngUpload('acme-icon.png'),
            ])
            ->assertRedirect();

        $settings = \App\Support\PlatformBranding::settings();
        $this->assertSame('Acme Privacy Hub', $settings['app_name']);
        $this->assertSame('#14532D', $settings['primary_color']);
        Storage::disk('public')->assertExists($settings['logo_path']);
        Storage::disk('public')->assertExists($settings['icon_path']);

        // A workspace with no branding of its own inherits the platform's.
        $tenant = Tenant::factory()->create(['status' => 'active']);
        $payload = \App\Support\TenantBranding::payload($tenant);

        $this->assertSame('Acme Privacy Hub', $payload['app_name']);
        $this->assertSame('#14532D', $payload['primary_color']);
        $this->assertSame('#84CC16', $payload['accent_color']);
        $this->assertSame(Storage::disk('public')->url($settings['logo_path']), $payload['logo_url']);
        $this->assertTrue($payload['show_powered_by']);

        // ...and its own colors win where set.
        $tenant->update(['primary_color' => '#8B1E2D']);
        $this->assertSame('#8B1E2D', \App\Support\TenantBranding::payload($tenant->fresh())['primary_color']);
        $this->assertSame('#84CC16', \App\Support\TenantBranding::payload($tenant->fresh())['accent_color']);
    }

    public function test_company_admin_cannot_change_platform_branding(): void
    {
        Storage::fake('public');
        $this->seed(RolesAndPermissionsSeeder::class);

        $tenant = Tenant::factory()->create(['status' => 'active']);
        $companyAdmin = User::factory()->forTenant($tenant)->create();
        $companyAdmin->assignRole('company_admin');

        EmployeeProfile::factory()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $companyAdmin->id,
            'job_title' => 'Company Administrator',
            'branch' => 'Harare',
            'phone' => '+263771000000',
        ]);

        $this->actingAs($companyAdmin)
            ->post(route('settings.branding.update'), [
                'scope' => 'platform',
                'app_name' => 'Hijacked',
                'primary_color' => '#FF0000',
            ])
            ->assertRedirect();

        // The request is treated as an edit of the admin's own workspace instead.
        $this->assertNull(\App\Support\PlatformBranding::settings()['app_name']);
        $this->assertSame('#FF0000', $tenant->fresh()->primary_color);
    }

    public function test_default_branding_does_not_show_powered_by(): void
    {
        $payload = \App\Support\TenantBranding::payload(null);

        $this->assertNull($payload['logo_url']);
        $this->assertFalse($payload['show_powered_by']);
        $this->assertSame('PrivacyCure Compliance', $payload['app_name']);
    }

    public function test_saving_without_accent_color_keeps_the_existing_accent(): void
    {
        Storage::fake('public');
        $this->seed(RolesAndPermissionsSeeder::class);

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');
        $tenant = Tenant::factory()->create(['status' => 'active', 'accent_color' => '#F59E0B']);

        $this->actingAs($superAdmin)
            ->post(route('settings.branding.update'), [
                'tenant_id' => $tenant->id,
                'primary_color' => '#123456',
            ])
            ->assertRedirect();

        $this->assertSame('#F59E0B', $tenant->fresh()->accent_color);
    }

    public function test_home_page_switches_to_branded_landing_for_white_label_installs(): void
    {
        $this->get('/')->assertOk()->assertInertia(fn ($page) => $page->component('welcome', false));

        Storage::fake('public');
        $this->artisan('branding:preset', ['preset' => 'tongaat'])->assertSuccessful();

        $settings = \App\Support\PlatformBranding::settings();
        $this->assertSame('Tongaat Hulett', $settings['organisation_name']);
        $this->assertSame('#24337A', $settings['primary_color']);
        $this->assertSame('#EA1C2D', $settings['accent_color']);

        foreach (['logo_path', 'icon_path', 'hero_path'] as $field) {
            Storage::disk('public')->assertExists($settings[$field]);
        }

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('branded-landing', false)
                ->where('branding.organisation_name', 'Tongaat Hulett')
                ->where('branding.is_white_label', true)
                ->has('contacts', 2)
                ->where('contacts.0.name', 'Triangle Limited (Zimbabwe)')
                ->where('contacts.1.email', 'info@hippo.co.zw')
                ->where('support.email', 'dpo@privacycure.com')
                ->where('branding.hero_image_url', Storage::disk('public')->url($settings['hero_path'])));

        $this->artisan('branding:preset', ['--reset' => true])->assertSuccessful();

        $this->assertNull(\App\Support\PlatformBranding::settings()['logo_path']);
        Storage::disk('public')->assertMissing($settings['logo_path']);
        $this->get('/')->assertOk()->assertInertia(fn ($page) => $page->component('welcome', false));
    }

    public function test_branding_preset_rejects_unknown_names(): void
    {
        $this->artisan('branding:preset', ['preset' => 'nope'])->assertFailed();
    }

    public function test_web_branding_urls_are_root_relative(): void
    {
        config(['app.url' => 'http://localhost:8001']);

        $this->assertSame('/storage/tenant-branding/a.png', \App\Support\TenantBranding::webUrl('http://localhost:8001/storage/tenant-branding/a.png'));
        $this->assertSame('https://cdn.example.com/a.png', \App\Support\TenantBranding::webUrl('https://cdn.example.com/a.png'));
        $this->assertNull(\App\Support\TenantBranding::webUrl(null));
    }

    public function test_report_documents_use_the_tenant_logo_and_colors(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('tenant-branding/report-logo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='));

        $tenant = Tenant::factory()->create([
            'name' => 'Hippo Valley Estates',
            'primary_color' => '#24337A',
            'accent_color' => '#EA1C2D',
            'logo_path' => 'tenant-branding/report-logo.png',
        ]);

        $brand = \App\Support\TenantBranding::forDocuments($tenant);

        $this->assertSame('Hippo Valley Estates', $brand['organisation_name']);
        $this->assertSame('#24337A', $brand['ink']);
        $this->assertSame('#EA1C2D', $brand['accent_text']);
        $this->assertStringStartsWith('data:image/png;base64,', $brand['logo_data_uri']);
        $this->assertTrue($brand['show_powered_by']);

        $pdf = app(\App\Services\BrandedPdf::class)->render('reports.generic', [
            'title' => 'Evidence register',
            'headings' => ['Reference', 'Status'],
            'rows' => [['EV-1', 'Approved']],
        ], $tenant);

        $this->assertStringStartsWith('%PDF', $pdf);
    }

    public function test_report_documents_fall_back_to_the_privacycure_look(): void
    {
        $brand = \App\Support\TenantBranding::forDocuments(null);

        $this->assertSame('#0F2E52', $brand['ink']);
        // The stock cyan accent is darkened so small text stays legible on white.
        $this->assertNotSame(\App\Support\TenantBranding::DEFAULT_ACCENT_COLOR, $brand['accent_text']);
        $this->assertNotNull($brand['logo_data_uri']);
        $this->assertFalse($brand['show_powered_by']);
    }

    protected function fakePngUpload(string $name): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'tenant-logo-');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a9s8AAAAASUVORK5CYII=');
        file_put_contents($path, $png);

        return new UploadedFile($path, $name, 'image/png', null, true);
    }
}
