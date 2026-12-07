import type { TenantBranding } from '@/types';

export const DEFAULT_APP_NAME = 'PrivacyCure Compliance';

const DEFAULT_BRANDING: TenantBranding = {
    tenant_id: null,
    tenant_name: null,
    app_name: DEFAULT_APP_NAME,
    organisation_name: null,
    logo_url: null,
    icon_url: null,
    hero_image_url: null,
    is_white_label: false,
    show_powered_by: false,
    primary_color: '#083D77',
    primary_foreground: '#FFFFFF',
    primary_hsl: 'hsl(209 88% 25%)',
    accent_color: '#00DAF3',
    accent_hsl: 'hsl(186 100% 48%)',
    accent_foreground: '#0F172A',
    accent_soft_color: 'rgba(0, 218, 243, 0.14)',
    soft_color: 'rgba(8, 61, 119, 0.12)',
    soft_border_color: 'rgba(8, 61, 119, 0.22)',
    sidebar_primary: 'hsl(209 88% 25%)',
    sidebar_primary_foreground: '#FFFFFF',
    sidebar_accent: 'rgba(8, 61, 119, 0.12)',
    sidebar_accent_foreground: 'hsl(209 88% 25%)',
    sidebar_border: 'rgba(8, 61, 119, 0.22)',
    ring_color: 'hsl(209 88% 25%)',
    is_customized: false,
};

export function resolveBranding(branding?: Partial<TenantBranding> | null): TenantBranding {
    const resolved = { ...DEFAULT_BRANDING };

    // Skip nulls so a partial payload never blanks out a default color.
    Object.entries(branding ?? {}).forEach(([key, value]) => {
        if (value !== null && value !== undefined) {
            (resolved as Record<string, unknown>)[key] = value;
        }
    });

    return resolved;
}

/**
 * CSS custom properties for the brand. Applied to <html> so every page (shell, auth
 * screens, dialogs portalled to <body>) picks them up.
 */
export function brandingCssVars(branding?: Partial<TenantBranding> | null): Record<string, string> {
    const resolved = resolveBranding(branding);

    return {
        '--brand': resolved.primary_color,
        '--brand-foreground': resolved.primary_foreground,
        '--brand-soft': resolved.soft_color,
        '--brand-soft-border': resolved.soft_border_color,
        '--brand-accent': resolved.accent_color,
        '--brand-accent-foreground': resolved.accent_foreground,
        '--brand-accent-soft': resolved.accent_soft_color,
        '--primary': resolved.primary_hsl,
        '--primary-foreground': resolved.primary_foreground,
        '--ring': resolved.ring_color,
        '--chart-1': resolved.primary_hsl,
        '--chart-2': resolved.accent_hsl,
        '--sidebar-primary': resolved.sidebar_primary,
        '--sidebar-primary-foreground': resolved.sidebar_primary_foreground,
        '--sidebar-accent': resolved.sidebar_accent,
        '--sidebar-accent-foreground': resolved.sidebar_accent_foreground,
        '--sidebar-border': resolved.sidebar_border,
        '--sidebar-ring': resolved.ring_color,
    };
}

export function brandingStyleVars(branding?: Partial<TenantBranding> | null): React.CSSProperties {
    return brandingCssVars(branding) as React.CSSProperties;
}

let lastAppliedKey = '';

/** Push the brand variables, favicon and theme color onto the live document. */
export function applyBrandingToDocument(branding?: Partial<TenantBranding> | null): void {
    if (typeof document === 'undefined') {
        return;
    }

    const resolved = resolveBranding(branding);
    const key = JSON.stringify([resolved.primary_color, resolved.accent_color, resolved.icon_url, resolved.app_name]);

    if (key === lastAppliedKey) {
        return;
    }

    lastAppliedKey = key;
    const root = document.documentElement;

    Object.entries(brandingCssVars(resolved)).forEach(([name, value]) => root.style.setProperty(name, value));

    document.querySelector('meta[name="theme-color"]')?.setAttribute('content', resolved.primary_color);

    if (resolved.icon_url) {
        document.querySelectorAll<HTMLLinkElement>('link[rel="icon"], link[rel="apple-touch-icon"]').forEach((link) => {
            link.href = resolved.icon_url as string;
            link.removeAttribute('sizes');
            link.removeAttribute('type');
        });
    }
}
