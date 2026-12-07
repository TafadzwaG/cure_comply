<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\TenantBrandingUpdateRequest;
use App\Models\Tenant;
use App\Services\AuditLogService;
use App\Support\PlatformBranding;
use App\Support\TenantBranding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class TenantBrandingController extends Controller
{
    public function __construct(
        protected AuditLogService $auditLogService,
    ) {
    }

    public function edit(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user, 403);

        $tenant = $this->resolveTenant($request);

        if ($tenant) {
            $this->authorize('updateBranding', $tenant);
        } elseif (! $user->isSuperAdmin()) {
            abort(403);
        }

        $platform = PlatformBranding::settings();

        return Inertia::render('settings/branding', [
            'selectedTenant' => $tenant,
            'tenantOptions' => $user->isSuperAdmin()
                ? Tenant::query()->orderBy('name')->get(['id', 'name', 'status'])
                : [],
            // What a workspace falls back to when it sets nothing of its own.
            'defaults' => TenantBranding::payload(null),
            'platform' => $user->isSuperAdmin()
                ? [
                    'app_name' => $platform['app_name'],
                    'organisation_name' => $platform['organisation_name'],
                    'primary_color' => $platform['primary_color'],
                    'accent_color' => $platform['accent_color'],
                    'logo_url' => TenantBranding::webUrl(PlatformBranding::logoUrl()),
                    'icon_url' => TenantBranding::webUrl(PlatformBranding::iconUrl()),
                    'hero_url' => TenantBranding::webUrl(PlatformBranding::heroUrl()),
                ]
                : null,
            'factoryDefaults' => [
                'app_name' => PlatformBranding::DEFAULT_APP_NAME,
                'primary_color' => TenantBranding::DEFAULT_PRIMARY_COLOR,
                'accent_color' => TenantBranding::DEFAULT_ACCENT_COLOR,
            ],
        ]);
    }

    public function update(TenantBrandingUpdateRequest $request): RedirectResponse
    {
        if ($request->isPlatformScope()) {
            return $this->updatePlatform($request);
        }

        $tenant = $request->resolvedTenant() ?? $this->resolveTenant($request);

        abort_unless($tenant, 403, 'A tenant context is required to update branding.');
        $this->authorize('updateBranding', $tenant);

        $oldValues = $tenant->toArray();
        $validated = $request->validated();

        $updates = [
            'primary_color' => $validated['primary_color'] ?? null,
        ];

        // Older clients do not send an accent color; leave it untouched then.
        if ($request->has('accent_color')) {
            $updates['accent_color'] = $validated['accent_color'] ?? null;
        }

        $updates['logo_path'] = $this->replaceFile(
            $tenant->logo_path,
            $request->file('logo'),
            (bool) ($validated['remove_logo'] ?? false),
        );

        $tenant->update($updates);
        $this->auditLogService->logModelUpdated('tenant_branding_updated', $tenant->fresh(), $oldValues);

        return back()->with('success', 'Workspace branding updated.');
    }

    protected function updatePlatform(TenantBrandingUpdateRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $current = PlatformBranding::settings();

        PlatformBranding::save([
            'app_name' => filled($validated['app_name'] ?? null) ? $validated['app_name'] : null,
            'organisation_name' => filled($validated['organisation_name'] ?? null) ? $validated['organisation_name'] : null,
            'primary_color' => $validated['primary_color'] ?? null,
            'accent_color' => $validated['accent_color'] ?? null,
            'logo_path' => $this->replaceFile(
                $current['logo_path'],
                $request->file('logo'),
                (bool) ($validated['remove_logo'] ?? false),
            ),
            'icon_path' => $this->replaceFile(
                $current['icon_path'],
                $request->file('icon'),
                (bool) ($validated['remove_icon'] ?? false),
            ),
            'hero_path' => $this->replaceFile(
                $current['hero_path'],
                $request->file('hero'),
                (bool) ($validated['remove_hero'] ?? false),
            ),
        ]);

        $this->auditLogService->log(
            'platform_branding_updated',
            PlatformBranding::class,
            null,
            $current,
            PlatformBranding::settings(),
        );

        return back()->with('success', 'Platform branding updated.');
    }

    /**
     * Store a new upload (deleting the old file), delete on request, or keep the current path.
     */
    protected function replaceFile(?string $currentPath, ?UploadedFile $upload, bool $remove): ?string
    {
        if ($upload) {
            if ($currentPath) {
                Storage::disk('public')->delete($currentPath);
            }

            return $upload->store('tenant-branding', 'public');
        }

        if ($remove && $currentPath) {
            Storage::disk('public')->delete($currentPath);

            return null;
        }

        return $currentPath;
    }

    protected function resolveTenant(Request $request): ?Tenant
    {
        $user = $request->user();

        if (! $user) {
            return null;
        }

        if ($user->isSuperAdmin()) {
            $tenantId = $request->query('tenant_id');

            return $tenantId ? Tenant::query()->find($tenantId) : null;
        }

        return $user->tenant;
    }
}
