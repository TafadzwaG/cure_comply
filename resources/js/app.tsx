import '../css/app.css';
import '@fontsource-variable/rubik';
import '@fontsource-variable/roboto';

import { createInertiaApp, router } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import { route as routeFn } from 'ziggy-js';
import { Toaster } from '@/components/ui/sonner';
import { initializeTheme } from './hooks/use-appearance';
import { applyBrandingToDocument } from './lib/tenant-branding';
import type { TenantBranding } from './types';

declare global {
    const route: typeof routeFn;
}

const fallbackAppName = import.meta.env.VITE_APP_NAME || 'Privacy Cure Compliance';
// The white-label product name comes from the server's branding props.
let appName = fallbackAppName;

function syncBranding(branding?: Partial<TenantBranding> | null) {
    appName = branding?.app_name || fallbackAppName;
    applyBrandingToDocument(branding);
}

// 'success' also covers form posts that stay on the page (e.g. saving the branding itself).
router.on('navigate', (event) => syncBranding(event.detail.page.props.branding as Partial<TenantBranding> | null));
router.on('success', (event) => syncBranding(event.detail.page.props.branding as Partial<TenantBranding> | null));

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    resolve: (name) => resolvePageComponent(`./pages/${name}.tsx`, import.meta.glob('./pages/**/*.tsx')),
    setup({ el, App, props }) {
        syncBranding(props.initialPage.props.branding as Partial<TenantBranding> | null);
        const root = createRoot(el);

        root.render(
            <>
                <App {...props} />
                <Toaster richColors position="top-right" />
            </>,
        );
    },
    progress: {
        color: '#4B5563',
    },
});

// The blade template applies the theme before first paint; this re-syncs state
// and registers the system-preference listener.
initializeTheme();
