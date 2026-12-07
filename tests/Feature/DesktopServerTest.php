<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DesktopServerTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_endpoint_is_disabled_by_default(): void
    {
        config(['desktop.enabled' => false]);
        $this->getJson('/desktop/health')->assertNotFound();
    }

    public function test_health_endpoint_identifies_a_ready_server_without_exposing_configuration(): void
    {
        config(['desktop.enabled' => true]);
        $this->getJson('/desktop/health')->assertOk()->assertExactJson([
            'application' => 'cure-compliance', 'protocol' => 1, 'status' => 'ready',
        ])->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_health_endpoint_does_not_expose_database_errors(): void
    {
        config(['desktop.enabled' => true]);
        DB::shouldReceive('table')->once()->with('migrations')->andThrow(new \RuntimeException('private connection details'));
        $this->getJson('/desktop/health')->assertStatus(503)->assertExactJson([
            'application' => 'cure-compliance', 'protocol' => 1, 'status' => 'unavailable',
        ]);
    }

    public function test_health_endpoint_refuses_an_incompletely_migrated_database(): void
    {
        config(['desktop.enabled' => true]);
        DB::table('migrations')->where('migration', '2026_11_24_110000_make_processing_lawful_basis_multiple')->delete();
        $this->getJson('/desktop/health')->assertStatus(503)->assertJsonPath('status', 'unavailable');
    }

    public function test_initialization_requires_desktop_mode(): void
    {
        config(['desktop.enabled' => false]);
        $this->artisan('office:initialize')->assertFailed();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_initialization_creates_one_admin_without_demo_accounts(): void
    {
        config(['desktop.enabled' => true]);
        $this->artisan('office:initialize')
            ->expectsQuestion('Administrator name', 'Office Administrator')
            ->expectsQuestion('Administrator email', 'admin@example.test')
            ->expectsQuestion('Administrator password (at least 16 characters)', 'Local pilot password 2026!')
            ->expectsQuestion('Confirm administrator password', 'Local pilot password 2026!')
            ->assertSuccessful();
        $this->assertDatabaseCount('users', 1);
        $user = User::firstOrFail();
        $this->assertTrue($user->hasRole('super_admin'));
        $this->assertTrue(Hash::check('Local pilot password 2026!', $user->password));
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_initialization_will_not_overwrite_existing_users(): void
    {
        config(['desktop.enabled' => true]);
        $user = User::factory()->create();
        $original = $user->password;
        $this->artisan('office:initialize')->assertFailed();
        $this->assertSame($original, $user->fresh()->password);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_initialization_rejects_unconfirmed_passwords(): void
    {
        config(['desktop.enabled' => true]);
        $this->artisan('office:initialize')
            ->expectsQuestion('Administrator name', 'Office Administrator')
            ->expectsQuestion('Administrator email', 'admin@example.test')
            ->expectsQuestion('Administrator password (at least 16 characters)', 'Local pilot password 2026!')
            ->expectsQuestion('Confirm administrator password', 'different password')
            ->assertFailed();
        $this->assertDatabaseCount('users', 0);
    }
}
