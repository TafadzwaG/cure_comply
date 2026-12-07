<?php

namespace App\Http\Requests\Settings;

use App\Models\Tenant;
use App\Support\TenantBranding;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TenantBrandingUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->hasRole('company_admin');
    }

    public function rules(): array
    {
        // No SVG: an uploaded SVG served from our own origin can carry script.
        $image = ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:4096'];

        return [
            'scope' => ['nullable', Rule::in(['tenant', 'platform'])],
            'tenant_id' => ['nullable', 'integer', Rule::exists('tenants', 'id')],
            'app_name' => ['nullable', 'string', 'max:80'],
            'organisation_name' => ['nullable', 'string', 'max:120'],
            'primary_color' => ['nullable', 'string', 'max:7', 'regex:/^#?[0-9A-Fa-f]{6}$/'],
            'accent_color' => ['nullable', 'string', 'max:7', 'regex:/^#?[0-9A-Fa-f]{6}$/'],
            'logo' => $image,
            'remove_logo' => ['nullable', 'boolean'],
            'icon' => $image,
            'remove_icon' => ['nullable', 'boolean'],
            'hero' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:8192'],
            'remove_hero' => ['nullable', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'remove_logo' => $this->boolean('remove_logo'),
            'remove_icon' => $this->boolean('remove_icon'),
            'remove_hero' => $this->boolean('remove_hero'),
            'primary_color' => TenantBranding::normalizeHex($this->input('primary_color')),
            'app_name' => is_string($this->input('app_name')) ? trim($this->input('app_name')) : null,
            'organisation_name' => is_string($this->input('organisation_name')) ? trim($this->input('organisation_name')) : null,
        ]);

        // Only touch accent_color when the form sent it (the profile page's branding tab does not).
        if ($this->exists('accent_color')) {
            $this->merge(['accent_color' => TenantBranding::normalizeHex($this->input('accent_color'))]);
        }
    }

    /**
     * Only a super admin can edit the installation-wide branding.
     */
    public function isPlatformScope(): bool
    {
        return $this->user()?->isSuperAdmin() && $this->input('scope') === 'platform';
    }

    public function resolvedTenant(): ?Tenant
    {
        $user = $this->user();

        if ($user?->isSuperAdmin()) {
            $tenantId = $this->input('tenant_id')
                ?: $this->query('tenant_id')
                ?: $this->route('tenant');

            return $tenantId ? Tenant::query()->find($tenantId) : null;
        }

        return $user?->tenant ?? ($user?->tenant_id ? Tenant::query()->find($user->tenant_id) : null);
    }
}
