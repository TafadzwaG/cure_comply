@php
    $data = $dpia->data ?? [];
    $screening = $dpia->screening ?? [];
    $label = fn ($value) => \Illuminate\Support\Str::of((string) $value)->replace('_', ' ')->title();
    $levelPill = fn ($level) => match ($level?->value ?? $level) {
        'critical', 'high' => 'bad',
        'medium' => 'warn',
        'low' => 'ok',
        default => 'muted',
    };
    $answer = function ($value) {
        if (is_array($value)) {
            return implode(', ', array_filter($value));
        }

        return filled($value) ? (string) $value : null;
    };
    $answerPill = fn ($value) => match ($value) {
        'Yes' => 'ok',
        'No' => 'bad',
        'Partial' => 'warn',
        default => 'muted',
    };
    $selectAnswerPill = fn ($field, $value) => $field['type'] === 'select' && in_array($value, ['Yes', 'No', 'Partial', 'Not applicable'], true);
    $documentTitle = $dpia->reference.' · '.$dpia->title;
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $documentTitle }}</title>
    <style>
        @page { margin: 62px 28px 34px 28px; }
        * { box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8px; line-height: 1.35; color: #0F2E52; margin: 0; }

        header {
            position: fixed; top: -48px; left: 0; right: 0; height: 36px;
            background: #0F2E52; color: #fff; padding: 7px 12px;
            border-bottom: 2px solid #00daf3;
        }
        header table { width: 100%; border-collapse: collapse; margin: 0; }
        header td { border: none; padding: 0; vertical-align: middle; color: #fff; }
        header .brand { font-size: 9px; font-weight: bold; letter-spacing: 1px; text-transform: uppercase; }
        header .tag { font-size: 6.5px; color: #b9cbe3; }
        header .doc { text-align: right; font-size: 9.5px; font-weight: bold; }
        header .doc span { display: block; font-size: 6.5px; font-weight: normal; color: #b9cbe3; }

        footer {
            position: fixed; bottom: -24px; left: 0; right: 0; height: 16px;
            font-size: 6.5px; color: #64748b; border-top: 1px solid #e2e8f0; padding-top: 4px;
        }

        h1 { font-size: 13px; margin: 0 0 2px; }
        h2 {
            font-size: 9.5px; margin: 10px 0 0; padding: 4px 6px;
            background: #0F2E52; color: #fff; text-transform: uppercase; letter-spacing: .4px;
        }
        h2 .meta { float: right; font-weight: normal; text-transform: none; letter-spacing: 0; color: #b9cbe3; }
        .muted { color: #64748b; }

        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: 3px 5px; vertical-align: top; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }

        .summary { margin: 4px 0 6px; }
        .summary td { width: 16.66%; border: 1px solid #e2e8f0; padding: 4px 6px; }
        .summary .k { font-size: 6.5px; text-transform: uppercase; letter-spacing: .4px; color: #64748b; }
        .summary .v { font-size: 9px; font-weight: bold; margin-top: 1px; }

        .grid th {
            background: #f1f5f9; font-size: 6.5px; text-transform: uppercase; letter-spacing: .4px;
            color: #475569; border-bottom: 1px solid #cbd5e1;
        }
        .grid td { border-bottom: 1px solid #e2e8f0; }
        .grid tr.alt td { background: #f8fafc; }
        .grid td.q { color: #334155; }

        .notice { margin: 6px 0; padding: 5px 7px; border-left: 3px solid #b45309; background: #fffbeb; color: #78350f; }
        .notice.info { border-left-color: #14417A; background: #eff6ff; color: #14417A; }
        .notice strong { display: block; margin-bottom: 1px; }

        .pill { display: inline-block; padding: 1px 5px; border-radius: 6px; font-size: 6.5px; font-weight: bold; text-transform: uppercase; }
        .pill.brand { background: #e0edff; color: #14417A; }
        .pill.ok { background: #d1fae5; color: #065f46; }
        .pill.warn { background: #fef3c7; color: #92400e; }
        .pill.bad { background: #fee2e2; color: #991b1b; }
        .pill.muted { background: #f1f5f9; color: #64748b; }
        .pre { white-space: pre-line; }
    </style>
</head>
<body>
    <header>
        <table>
            <tr>
                <td>
                    <div class="brand">PrivacyCure Compliance</div>
                    <div class="tag">Data Protection Impact Assessment</div>
                </td>
                <td class="doc">
                    {{ \Illuminate\Support\Str::limit($documentTitle, 90) }}
                    <span>{{ $dpia->tenant?->name ?? 'Organisation' }} · Revision {{ $dpia->revision }}</span>
                </td>
            </tr>
        </table>
    </header>

    <footer>
        Generated {{ now()->format('d M Y H:i') }} · Template {{ $dpia->template_version }} · Confidential — do not distribute without authorization.
    </footer>

    <h1>{{ $dpia->title }}</h1>
    <div class="muted">{{ $dpia->reference }} · {{ $dpia->tenant?->name }} · Owner: {{ $dpia->owner?->name ?? 'Not assigned' }}</div>

    <table class="summary">
        <tr>
            <td><div class="k">Status</div><div class="v"><span class="pill brand">{{ $label($dpia->status) }}</span></div></td>
            <td><div class="k">Screening</div><div class="v">{{ $dpia->screening_outcome ? $label($dpia->screening_outcome) : 'Not screened' }}</div></td>
            <td><div class="k">Inherent risk</div><div class="v"><span class="pill {{ $levelPill($dpia->inherent_risk_level) }}">{{ $dpia->inherent_risk_level?->label() ?? 'Not assessed' }}</span></div></td>
            <td><div class="k">Residual risk</div><div class="v"><span class="pill {{ $levelPill($dpia->residual_risk_level) }}">{{ $dpia->residual_risk_level?->label() ?? 'Not assessed' }}</span></div></td>
            <td><div class="k">Approved</div><div class="v">{{ optional($dpia->approved_at)->format('d M Y') ?? '—' }}</div></td>
            <td><div class="k">Next review</div><div class="v">{{ optional($dpia->next_review_at)->format('d M Y') ?? '—' }}</div></td>
        </tr>
    </table>

    @if($dpia->regulator_consultation)
        <div class="notice">
            <strong>High residual risk accepted — consider consulting the regulator before processing</strong>
            <span class="pre">{{ $dpia->accepted_risk_justification }}</span>
        </div>
    @endif

    <h2>Screening <span class="meta">{{ $dpia->screening_outcome === 'required' ? 'Full DPIA required' : ($dpia->screening_outcome === 'not_required' ? 'DPIA not required' : 'Not completed') }}</span></h2>
    <table class="grid">
        <thead>
            <tr>
                <th style="width:85%;">Screening question</th>
                <th style="width:15%;">Answer</th>
            </tr>
        </thead>
        <tbody>
            @foreach($screeningQuestions as $i => $question)
                @php $value = $screening[$question['key']] ?? null; @endphp
                <tr class="{{ $i % 2 ? 'alt' : '' }}">
                    <td class="q">{{ $question['label'] }}</td>
                    <td>
                        @if($value)
                            <span class="pill {{ $value === 'yes' ? 'warn' : 'muted' }}">{{ ucfirst($value) }}</span>
                        @else
                            <span class="muted">—</span>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
    @if($dpia->screening_justification)
        <div class="notice info"><strong>Screening justification</strong><span class="pre">{{ $dpia->screening_justification }}</span></div>
    @endif

    @if($dpia->status !== 'not_required')
        @foreach($sections as $sectionIndex => $section)
            @php $fields = array_values(array_filter($section['fields'], fn ($field) => $forms->visible($field, $data))); @endphp
            <h2>{{ $sectionIndex + 1 }}. {{ $section['title'] }}</h2>
            <table class="grid">
                <thead>
                    <tr>
                        <th style="width:38%;">Question</th>
                        <th style="width:62%;">Response</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($fields as $i => $field)
                        @php $value = $answer($data[$field['key']] ?? null); @endphp
                        <tr class="{{ $i % 2 ? 'alt' : '' }}">
                            <td class="q">{{ $field['label'] }}</td>
                            <td>
                                @if($value === null)
                                    <span class="muted">Not answered</span>
                                @elseif($selectAnswerPill($field, $value))
                                    <span class="pill {{ $answerPill($value) }}">{{ $value }}</span>
                                @else
                                    <span class="pre">{{ $value }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endforeach

        <h2>Risk register <span class="meta">{{ $dpia->risks->count() }} {{ \Illuminate\Support\Str::plural('risk', $dpia->risks->count()) }} · score = likelihood × severity (1–5 each)</span></h2>
        @if($dpia->risks->isEmpty())
            <p class="muted">No risks recorded.</p>
        @else
            <table class="grid">
                <thead>
                    <tr>
                        <th style="width:3%;">#</th>
                        <th style="width:15%;">Risk</th>
                        <th style="width:17%;">Impact on individuals</th>
                        <th style="width:9%;">Inherent</th>
                        <th style="width:23%;">Mitigation</th>
                        <th style="width:10%;">Owner</th>
                        <th style="width:9%;">Residual</th>
                        <th style="width:7%;">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($dpia->risks as $i => $risk)
                        <tr class="{{ $i % 2 ? 'alt' : '' }}">
                            <td class="muted">{{ $i + 1 }}</td>
                            <td><strong>{{ $risk->title }}</strong></td>
                            <td class="pre">{{ $risk->impact_on_individuals }}</td>
                            <td>
                                <span class="pill {{ $levelPill($risk->inherent_level) }}">{{ ucfirst($risk->inherent_level) }}</span>
                                <div class="muted">{{ $risk->likelihood }} × {{ $risk->severity }} = {{ $risk->inherent_score }}</div>
                            </td>
                            <td class="pre">{{ $risk->mitigation ?: '—' }}</td>
                            <td>{{ $risk->owner ?: '—' }}</td>
                            <td>
                                <span class="pill {{ $levelPill($risk->residual_level) }}">{{ ucfirst($risk->residual_level) }}</span>
                                <div class="muted">
                                    @if($risk->residual_score !== null)
                                        {{ $risk->residual_likelihood }} × {{ $risk->residual_severity }} = {{ $risk->residual_score }}
                                    @else
                                        Not re-rated
                                    @endif
                                </div>
                            </td>
                            <td>{{ $label($risk->status) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    <h2>Review and approval</h2>
    <table class="grid">
        <tbody>
            <tr><td class="q" style="width:25%;">Reviewed by</td><td>{{ $dpia->reviewer?->name ?? '—' }}</td></tr>
            <tr class="alt"><td class="q">Reviewed on</td><td>{{ optional($dpia->reviewed_at)->format('d M Y H:i') ?? '—' }}</td></tr>
            <tr><td class="q">Approved on</td><td>{{ optional($dpia->approved_at)->format('d M Y H:i') ?? '—' }}</td></tr>
            <tr class="alt"><td class="q">Next review due</td><td>{{ optional($dpia->next_review_at)->format('d M Y') ?? '—' }}</td></tr>
            <tr><td class="q">Supporting files</td><td>{{ $dpia->attachments->pluck('original_name')->implode(', ') ?: '—' }}</td></tr>
        </tbody>
    </table>
</body>
</html>
