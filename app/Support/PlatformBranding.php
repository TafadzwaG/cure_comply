<?php

namespace App\Support;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Installation-wide (white-label) branding, stored in system_settings.
 *
 * It is the default for every workspace and for the signed-out pages. A tenant's own
 * logo and colors, when set, win inside that tenant's workspace.
 */
class PlatformBranding
{
    public const SETTING_KEY = 'platform_branding';

    public const DEFAULT_APP_NAME = 'PrivacyCure Compliance';

    /** @var array<string, mixed>|null */
    protected static ?array $cache = null;

    /**
     * @return array{app_name: ?string, organisation_name: ?string, logo_path: ?string, icon_path: ?string, hero_path: ?string, primary_color: ?string, accent_color: ?string, contacts: list<array{name: string, address: ?string, email: ?string, phone: ?string}>}
     */
    public static function settings(): array
    {
        if (static::$cache !== null) {
            return static::$cache;
        }

        $stored = [];

        try {
            $value = SystemSetting::query()->where('key', self::SETTING_KEY)->value('value');
            $stored = is_array($value) ? $value : [];
        } catch (Throwable) {
            // No database yet (fresh install, artisan before migrate): use the defaults.
            $stored = [];
        }

        return static::$cache = [
            'app_name' => filled($stored['app_name'] ?? null) ? (string) $stored['app_name'] : null,
            'organisation_name' => filled($stored['organisation_name'] ?? null) ? (string) $stored['organisation_name'] : null,
            'logo_path' => filled($stored['logo_path'] ?? null) ? (string) $stored['logo_path'] : null,
            'icon_path' => filled($stored['icon_path'] ?? null) ? (string) $stored['icon_path'] : null,
            'hero_path' => filled($stored['hero_path'] ?? null) ? (string) $stored['hero_path'] : null,
            'primary_color' => TenantBranding::normalizeHex($stored['primary_color'] ?? null),
            'accent_color' => TenantBranding::normalizeHex($stored['accent_color'] ?? null),
            'contacts' => static::normalizeContacts($stored['contacts'] ?? []),
        ];
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public static function save(array $values): void
    {
        $merged = array_merge(static::settings(), $values);

        SystemSetting::query()->updateOrCreate(
            ['key' => self::SETTING_KEY],
            ['value' => $merged],
        );

        static::flush();
    }

    /**
     * Client contact points (estates, offices) shown in the landing page footer.
     *
     * @return list<array{name: string, address: ?string, email: ?string, phone: ?string}>
     */
    public static function contacts(): array
    {
        return static::settings()['contacts'];
    }

    /**
     * @return list<array{name: string, address: ?string, email: ?string, phone: ?string}>
     */
    protected static function normalizeContacts(mixed $contacts): array
    {
        if (! is_array($contacts)) {
            return [];
        }

        return collect($contacts)
            ->filter(fn ($contact) => is_array($contact) && filled($contact['name'] ?? null))
            ->map(fn (array $contact) => [
                'name' => (string) $contact['name'],
                'address' => filled($contact['address'] ?? null) ? (string) $contact['address'] : null,
                'email' => filled($contact['email'] ?? null) ? (string) $contact['email'] : null,
                'phone' => filled($contact['phone'] ?? null) ? (string) $contact['phone'] : null,
            ])
            ->values()
            ->all();
    }

    public static function flush(): void
    {
        static::$cache = null;
    }

    public static function appName(): string
    {
        return static::settings()['app_name'] ?? self::DEFAULT_APP_NAME;
    }

    public static function logoUrl(): ?string
    {
        return static::url(static::settings()['logo_path']);
    }

    public static function iconUrl(): ?string
    {
        return static::url(static::settings()['icon_path']);
    }

    public static function heroUrl(): ?string
    {
        return static::url(static::settings()['hero_path']);
    }

    public static function organisationName(): ?string
    {
        return static::settings()['organisation_name'];
    }

    /**
     * A white-label installation (one with its own logo) gets its own landing page
     * instead of the PrivacyCure marketing site.
     */
    public static function isWhiteLabel(): bool
    {
        return filled(static::settings()['logo_path']);
    }

    public static function isCustomized(): bool
    {
        return collect(static::settings())->except('contacts')->filter()->isNotEmpty();
    }

    protected static function url(?string $path): ?string
    {
        return $path ? Storage::disk('public')->url($path) : null;
    }
}
