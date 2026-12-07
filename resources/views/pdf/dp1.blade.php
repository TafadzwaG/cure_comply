@php
    $brand = $brand ?? \App\Support\TenantBranding::forDocuments($application->tenant);
    $isFinal = in_array($application->status, ['ready', 'submitted']);
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>DP1 Application {{ $application->id }} · {{ $brand['organisation_name'] }}</title>
    <style>
        @include('pdf.partials.styles', ['baseSize' => '8.5pt'])
        p { margin: 0 0 6pt; overflow-wrap: anywhere; }
        h2.section { margin-top: 4pt; }
        h3.sub { margin-top: 10pt; }
        .label { font-size: 7pt; font-weight: bold; letter-spacing: .3pt; text-transform: uppercase; color: #64748B; margin: 0 0 1pt; page-break-after: avoid; }
        .answer { white-space: pre-wrap; margin: 0 0 8pt; padding: 0 0 5pt; border-bottom: 0.6pt solid #E2E8F0; }
        .new-page { page-break-before: always; }
        .signature { margin: 18pt 0; }
        .office { page-break-before: always; }
        .draft { margin: 8pt 0; padding: 6pt 9pt; border-left: 3pt solid {{ $brand['accent_color'] }}; background: {{ $brand['accent_soft'] }}; font-weight: bold; }
        .notice { margin: 8pt 0 0; padding: 6pt 9pt; background: {{ $brand['primary_soft'] }}; color: #475569; font-size: 8pt; }
    </style>
</head>
<body>
@include('pdf.partials.header', [
    'documentType' => 'DP1 · Data controller registration',
    'headerTitle' => ($data['entity_name'] ?? null) ?: $brand['organisation_name'],
    'headerSubtitle' => 'Application '.$application->id.' · Revision '.$application->content_revision,
])
@include('pdf.partials.footer')

<div class="title-block">
    <div class="eyebrow">Data Protection Authority of Zimbabwe</div>
    <h1 class="doc-title">Application / Renewal Form (First Schedule) DP1</h1>
    <div class="doc-subtitle">Registration &amp; licensing as a data controller · {{ $application->application_type === 'renewal' ? 'Renewal' : 'New application' }} · Application {{ $application->id }} · Revision {{ $application->content_revision }}</div>
    @unless($isFinal)<div class="draft">Draft for review — not signed</div>@endunless
    <div class="notice">Before completing this application, consult the registration guide available from POTRAZ. This export records the applicant’s answers; it is not a licence or a regulatory approval.</div>
</div>
@foreach($sections as $index => $section)
    <div class="{{ in_array($index, [1, 2, 5], true) ? 'new-page' : '' }}">
        <h2 class="section">Section {{ $index + 1 }} — {{ $section['title'] }}</h2>
        @if(in_array($index, [4, 5]))<p class="section-note">{{ $section['description'] }}</p>@endif
        @foreach($section['fields'] as $field)
            @if($forms->visible($field, $data) && $field['key'] !== 'declaration_confirmed')
                <p class="label">{{ $field['label'] }}</p>
                <p class="answer">{{ is_bool($data[$field['key']] ?? null) ? ($data[$field['key']] ? 'Yes' : 'No') : (($data[$field['key']] ?? '') ?: '—') }}</p>
            @endif
        @endforeach
        @if(isset($section['repeat']) && $forms->visible($section['repeat'], $data))
            @forelse(($data[$section['repeat']['key']] ?? []) as $row)
                <h3 class="sub">{{ $section['repeat']['label'] }} {{ $loop->iteration }}</h3>
                @foreach($section['repeat']['fields'] as $field)
                    <p class="label">{{ $field['label'] }}</p>
                    <p class="answer">{{ is_array($row[$field['key']] ?? null) ? implode('; ', $row[$field['key']]) : (($row[$field['key']] ?? '') ?: '—') }}</p>
                @endforeach
            @empty<p>No entries recorded.</p>@endforelse
        @endif
        @if($index === 6)
            <p class="label">Accompanying document checklist — Certificate of incorporation</p>
            <p>{{ ($data['incorporation_applicable'] ?? '') === 'Yes' ? ($application->attachments()->where('kind', 'incorporation')->exists() ? '[X] Attached separately' : '[ ] Not attached') : 'Not applicable / not declared' }}</p>
            <p>I certify that the above information is correct and complete and hereby apply to be registered as a Data Controller under the Cyber &amp; Data Protection Act [Chapter 12:07] of 2021 and Statutory Instrument … of 2024, Cyber and Data Protection Regulations relating to the protection of personal data and privacy.</p>
            <p class="signature">Signature: ______________________________ &nbsp; Date: ___________________</p>
            <p>Name: {{ $data['signatory_name'] ?? '' }}<br><span class="muted">Applicant / person authorised to sign on behalf of applicant</span></p>
        @endif
    </div>
@endforeach
<div class="office">
    <h2 class="section">For office use only</h2>
    <p class="signature">Fee Class / Tier: __________________ Total Fee: ______________ Receipt No: ______________</p>
    <p class="signature">Licence / Registration Number: _____________________________________________________</p>
    <p class="signature">Recommending Officer: __________________________ Date: _____________________________</p>
    <p class="signature">Reviewing Officer: ______________________________ Date: _____________________________</p>
    <p class="signature">Approving Officer: ______________________________ Date: _____________________________</p>
    <p class="signature">Comments: _____________________________________________________________________</p>
</div>
</body>
</html>
