@php
    // Rendered through App\Services\BrandedPdf, which passes the workspace branding.
    $brand = $brand ?? \App\Support\TenantBranding::forDocuments(current_tenant());
    // Inline @section values arrive HTML-escaped; decode once so {{ }} below escapes them exactly once.
    $sectionText = fn (string $name, string $default = '') => trim(html_entity_decode($__env->yieldContent($name, $default), ENT_QUOTES | ENT_HTML5));
    $documentTitle = $sectionText('title', 'Report');
    $documentType = $sectionText('document_type', 'Report');
    $documentSubtitle = $sectionText('subtitle');
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $documentTitle }} · {{ $brand['organisation_name'] }}</title>
    <style>
        @include('pdf.partials.styles')
        @yield('styles')
    </style>
</head>
<body>
    @include('pdf.partials.header', [
        'documentType' => $documentType,
        'headerTitle' => $documentTitle,
        'headerSubtitle' => $brand['organisation_name'],
    ])
    @include('pdf.partials.footer')

    <div class="title-block">
        <div class="eyebrow">{{ $documentType }}</div>
        <h1 class="doc-title">{{ $documentTitle }}</h1>
        <div class="doc-subtitle">
            {{ $documentSubtitle !== '' ? $documentSubtitle.' · ' : '' }}{{ $brand['organisation_name'] }} · {{ now()->format('d F Y') }}
        </div>
    </div>

    @yield('content')
</body>
</html>
