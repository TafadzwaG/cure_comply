<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>DP1 Application {{ $application->id }}</title>
    <style>
        @page { margin: 40px 42px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; line-height: 1.5; color: #17212c; }
        h1 { font-size: 16px; margin: 0 0 8px; } h2 { font-size: 13px; padding: 8px; background: #edf1f5; margin: 22px 0 12px; }
        h3 { font-size: 11px; margin: 14px 0 6px; } p { margin: 0 0 8px; overflow-wrap: anywhere; }
        .label { font-weight: bold; margin-bottom: 2px; } .answer { white-space: pre-wrap; margin-bottom: 10px; }
        .muted { color: #536171; } .section { page-break-before: always; } .signature { margin: 22px 0; }
        h2, h3, .label { page-break-after: avoid; } .office { page-break-before: always; }
    </style>
</head>
<body>
<h1>DATA PROTECTION AUTHORITY OF ZIMBABWE</h1>
<p><strong>APPLICATION / RENEWAL FORM (FIRST SCHEDULE) DP1</strong><br>REGISTRATION &amp; LICENCING AS A DATA CONTROLLER</p>
<p>{{ $application->application_type === 'renewal' ? 'Renewal' : 'New application' }} · Application {{ $application->id }} · Revision {{ $application->content_revision }}</p>
@unless(in_array($application->status, ['ready', 'submitted']))<p><strong>DRAFT FOR REVIEW — NOT SIGNED</strong></p>@endunless
<p class="muted">Before completing this application, consult the registration guide available from POTRAZ. This export records the applicant’s answers; it is not a licence or a regulatory approval.</p>
@foreach($sections as $index => $section)
    <div class="{{ in_array($index, [1, 2, 5], true) ? 'section' : '' }}">
        <h2>SECTION {{ $index + 1 }} — {{ strtoupper($section['title']) }}</h2>
        @if(in_array($index, [4, 5]))<p class="muted">{{ $section['description'] }}</p>@endif
        @foreach($section['fields'] as $field)
            @if($forms->visible($field, $data) && $field['key'] !== 'declaration_confirmed')
                <p class="label">{{ $field['label'] }}</p>
                <p class="answer">{{ is_bool($data[$field['key']] ?? null) ? ($data[$field['key']] ? 'Yes' : 'No') : (($data[$field['key']] ?? '') ?: '—') }}</p>
            @endif
        @endforeach
        @if(isset($section['repeat']) && $forms->visible($section['repeat'], $data))
            @forelse(($data[$section['repeat']['key']] ?? []) as $row)
                <h3>{{ $section['repeat']['label'] }} {{ $loop->iteration }}</h3>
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
    <h2>FOR OFFICE USE ONLY</h2>
    <p class="signature">Fee Class / Tier: __________________ Total Fee: ______________ Receipt No: ______________</p>
    <p class="signature">Licence / Registration Number: _____________________________________________________</p>
    <p class="signature">Recommending Officer: __________________________ Date: _____________________________</p>
    <p class="signature">Reviewing Officer: ______________________________ Date: _____________________________</p>
    <p class="signature">Approving Officer: ______________________________ Date: _____________________________</p>
    <p class="signature">Comments: _____________________________________________________________________</p>
</div>
</body>
</html>
