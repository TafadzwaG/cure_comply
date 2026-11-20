/**
 * CSRF headers for raw fetch() calls (Inertia's router handles this on its own).
 *
 * Prefer the XSRF-TOKEN cookie: Laravel refreshes it on every response, so it
 * stays valid after login/session regeneration. The <meta name="csrf-token">
 * tag is only rendered on a full page load and goes stale during Inertia visits.
 */
export function csrfHeaders(): Record<string, string> {
    const cookie = document.cookie
        .split('; ')
        .find((entry) => entry.startsWith('XSRF-TOKEN='))
        ?.slice('XSRF-TOKEN='.length);

    if (cookie) {
        return { 'X-XSRF-TOKEN': decodeURIComponent(cookie) };
    }

    const meta = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content;

    return meta ? { 'X-CSRF-TOKEN': meta } : {};
}
