<?php

namespace App\Support;

use App\Models\Tenant;

class TenantBranding
{
    public const DEFAULT_PRIMARY_COLOR = '#083D77';
    public const DEFAULT_ACCENT_COLOR = '#00DAF3';
    public const DEFAULT_FOREGROUND = '#FFFFFF';
    public const DEFAULT_SOFT_COLOR = 'rgba(8, 61, 119, 0.12)';
    public const DEFAULT_SOFT_BORDER = 'rgba(8, 61, 119, 0.22)';

    public static function normalizeHex(?string $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = strtoupper(trim($value));

        if ($value === '') {
            return null;
        }

        if (! str_starts_with($value, '#')) {
            $value = '#'.$value;
        }

        return preg_match('/^#[0-9A-F]{6}$/', $value) ? $value : null;
    }

    /**
     * Resolved branding for a workspace: the tenant's own values first, then the
     * platform (white-label) values, then the PrivacyCure defaults.
     */
    public static function payload(?Tenant $tenant): array
    {
        $platform = PlatformBranding::settings();

        $primaryColor = self::normalizeHex($tenant?->primary_color)
            ?? $platform['primary_color']
            ?? self::DEFAULT_PRIMARY_COLOR;
        $accentColor = self::normalizeHex($tenant?->accent_color)
            ?? $platform['accent_color']
            ?? self::DEFAULT_ACCENT_COLOR;
        [$r, $g, $b] = self::hexToRgb($primaryColor);
        [$ar, $ag, $ab] = self::hexToRgb($accentColor);

        $foreground = self::contrastText($primaryColor);
        $softColor = sprintf('rgba(%d, %d, %d, 0.12)', $r, $g, $b);
        $softBorder = sprintf('rgba(%d, %d, %d, 0.22)', $r, $g, $b);

        $logoUrl = self::webUrl($tenant?->logo_url ?? PlatformBranding::logoUrl());

        return [
            'tenant_id' => $tenant?->id,
            'tenant_name' => $tenant?->name,
            'app_name' => PlatformBranding::appName(),
            'organisation_name' => $tenant?->name ?? PlatformBranding::organisationName(),
            'logo_url' => $logoUrl,
            'icon_url' => self::webUrl(PlatformBranding::iconUrl()),
            'hero_image_url' => self::webUrl(PlatformBranding::heroUrl()),
            'is_white_label' => PlatformBranding::isWhiteLabel(),
            // A non-PrivacyCure logo is on show, so credit the platform underneath it.
            'show_powered_by' => filled($logoUrl),
            'primary_color' => $primaryColor,
            'accent_color' => $accentColor,
            'accent_hsl' => self::hexToHsl($accentColor),
            'accent_foreground' => self::contrastText($accentColor),
            'accent_soft_color' => sprintf('rgba(%d, %d, %d, 0.14)', $ar, $ag, $ab),
            'primary_foreground' => $foreground,
            'primary_hsl' => self::hexToHsl($primaryColor),
            'soft_color' => $softColor,
            'soft_border_color' => $softBorder,
            'sidebar_primary' => self::hexToHsl($primaryColor),
            'sidebar_primary_foreground' => $foreground,
            'sidebar_accent' => $softColor,
            'sidebar_accent_foreground' => self::hexToHsl($primaryColor),
            'sidebar_border' => $softBorder,
            'ring_color' => self::hexToHsl($primaryColor),
            'is_customized' => filled($tenant?->primary_color)
                || filled($tenant?->accent_color)
                || filled($tenant?->logo_path)
                || PlatformBranding::isCustomized(),
        ];
    }

    /**
     * Make URLs on our own host root-relative, so images still load when the app is
     * reached on another host or port than APP_URL (office servers by IP, local dev).
     * Remote URLs (e.g. S3) are left absolute. Wrap in url() where an absolute URL is
     * needed, such as in email.
     */
    public static function webUrl(?string $url): ?string
    {
        if (blank($url)) {
            return null;
        }

        $appUrl = rtrim((string) config('app.url'), '/');

        if ($appUrl !== '' && str_starts_with($url, $appUrl.'/')) {
            return substr($url, strlen($appUrl));
        }

        return $url;
    }

    /**
     * Branding for server-rendered documents (PDF exports). Logos are inlined as data
     * URIs because dompdf does not fetch remote images.
     *
     * @return array{app_name: string, primary_color: string, header_color: string, header_foreground: string, accent_color: string, logo_data_uri: ?string, show_powered_by: bool, powered_by_data_uri: ?string}
     */
    public static function forDocuments(?Tenant $tenant): array
    {
        $payload = self::payload($tenant);
        $logoPath = $tenant?->logo_path ?: PlatformBranding::settings()['logo_path'];
        $logo = self::publicImageDataUri($logoPath);
        $isDefaultPrimary = $payload['primary_color'] === self::DEFAULT_PRIMARY_COLOR;

        return [
            'app_name' => $payload['app_name'],
            'primary_color' => $payload['primary_color'],
            // Keep the original deep navy header for the stock PrivacyCure look.
            'header_color' => $isDefaultPrimary ? '#0F2E52' : $payload['primary_color'],
            'header_foreground' => $isDefaultPrimary ? '#FFFFFF' : $payload['primary_foreground'],
            'accent_color' => $payload['accent_color'],
            'logo_data_uri' => $logo,
            'show_powered_by' => $logo !== null,
            'powered_by_data_uri' => $logo !== null ? self::fileDataUri(resource_path('js/images/privacycure-mark.png')) : null,
        ];
    }

    protected static function publicImageDataUri(?string $path): ?string
    {
        if (blank($path)) {
            return null;
        }

        try {
            $disk = \Illuminate\Support\Facades\Storage::disk('public');

            if (! $disk->exists($path)) {
                return null;
            }

            $mime = $disk->mimeType($path) ?: 'image/png';

            return in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)
                ? 'data:'.$mime.';base64,'.base64_encode($disk->get($path))
                : null;
        } catch (\Throwable) {
            return null;
        }
    }

    protected static function fileDataUri(string $file): ?string
    {
        return is_file($file) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($file)) : null;
    }

    public static function contrastText(string $hex): string
    {
        [$r, $g, $b] = self::hexToRgb($hex);
        $luminance = (($r * 299) + ($g * 587) + ($b * 114)) / 1000;

        return $luminance >= 150 ? '#0F172A' : '#FFFFFF';
    }

    public static function hexToHsl(string $hex): string
    {
        [$r, $g, $b] = array_map(
            static fn (int $value) => $value / 255,
            self::hexToRgb($hex),
        );

        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $h = 0;
        $s = 0;
        $l = ($max + $min) / 2;

        if ($max !== $min) {
            $delta = $max - $min;
            $s = $l > 0.5 ? $delta / (2 - $max - $min) : $delta / ($max + $min);

            $h = match ($max) {
                $r => (($g - $b) / $delta) + ($g < $b ? 6 : 0),
                $g => (($b - $r) / $delta) + 2,
                default => (($r - $g) / $delta) + 4,
            };

            $h /= 6;
        }

        return sprintf(
            'hsl(%d %d%% %d%%)',
            (int) round($h * 360),
            (int) round($s * 100),
            (int) round($l * 100),
        );
    }

    /**
     * @return array{0:int,1:int,2:int}
     */
    public static function hexToRgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [
            hexdec(substr($hex, 0, 2)),
            hexdec(substr($hex, 2, 2)),
            hexdec(substr($hex, 4, 2)),
        ];
    }
}
