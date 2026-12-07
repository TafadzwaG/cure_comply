@php
    $branding = $page['props']['branding'] ?? \App\Support\TenantBranding::payload(current_tenant());
    $brandIcon = $branding['icon_url'] ?? null;
    $brandVars = collect([
        '--brand' => $branding['primary_color'] ?? null,
        '--brand-foreground' => $branding['primary_foreground'] ?? null,
        '--brand-soft' => $branding['soft_color'] ?? null,
        '--brand-soft-border' => $branding['soft_border_color'] ?? null,
        '--brand-accent' => $branding['accent_color'] ?? null,
        '--brand-accent-foreground' => $branding['accent_foreground'] ?? null,
        '--brand-accent-soft' => $branding['accent_soft_color'] ?? null,
        '--primary' => $branding['primary_hsl'] ?? null,
        '--primary-foreground' => $branding['primary_foreground'] ?? null,
        '--ring' => $branding['ring_color'] ?? null,
    ])->filter()->map(fn ($value, $name) => $name.': '.$value)->implode('; ');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" style="{{ $brandVars }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title inertia>{{ $branding['app_name'] ?? config('app.name', 'Laravel') }}</title>

        {{-- Apply the saved theme before first paint so there is no light/dark flash. --}}
        <script>
            (function () {
                try {
                    const appearance = localStorage.getItem('appearance') || 'system';
                    const isDark = appearance === 'dark'
                        || (appearance === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);

                    document.documentElement.classList.toggle('dark', isDark);
                } catch (e) {}
            })();
        </script>

        @if ($brandIcon)
            <link rel="icon" href="{{ $brandIcon }}">
            <link rel="apple-touch-icon" href="{{ $brandIcon }}">
        @else
            <link rel="icon" href="/favicon.ico" sizes="any">
            <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
            <link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
            <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
        @endif
        <link rel="manifest" href="/site.webmanifest">
        <meta name="theme-color" content="{{ $branding['primary_color'] ?? '#0e2a5e' }}">

        @routes
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
