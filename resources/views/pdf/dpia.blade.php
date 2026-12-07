@php
    $data = $dpia->data ?? [];
    $screening = $dpia->screening ?? [];
    $organisation = $dpia->tenant?->name ?: 'the organisation';
    $author = 'PrivacyCure (Pvt) Ltd';
    $ownerName = $dpia->owner?->name ?: 'Not assigned';
    $reviewerName = $dpia->reviewer?->name ?: '—';
    $statusLabel = \Illuminate\Support\Str::of((string) $dpia->status)->replace('_', ' ')->title();
    $documentStatus = match ($dpia->status) {
        'approved' => 'Approved DPIA',
        'in_review' => 'DPIA in Review',
        'returned' => 'Returned DPIA',
        'not_required' => 'DPIA Not Required',
        'screening' => 'Screening in Progress',
        default => 'Draft DPIA',
    };

    $answer = function ($value) {
        if (is_array($value)) {
            return implode(', ', array_filter($value));
        }

        return filled($value) ? (string) $value : null;
    };

    $isYesNo = fn ($value) => in_array($value, ['Yes', 'No', 'Partial', 'Not applicable'], true);

    $sectionTitles = [
        'overview' => 'SECTION 1 – PRODUCT / SYSTEM INFORMATION',
        'collection' => 'SECTION 2 – DATA COLLECTION & PROCESSING',
        'legal_basis' => 'SECTION 3 – LEGAL BASIS FOR PROCESSING',
        'storage' => 'SECTION 4 – STORAGE & CROSS BORDER TRANSFERS',
        'retention' => 'SECTION 5 – DATA RETENTION & DELETION',
        'security' => 'SECTION 6 – USER ACCESS & PERMISSIONS',
        'third_parties' => 'SECTION 7 – THIRD-PARTY INTEGRATIONS & CONTRACTS',
        'rights' => 'SECTION 8 – DATA SUBJECT ACCESS RIGHTS',
        'incidents' => 'SECTION 9 – INCIDENT & BREACH MANAGEMENT',
        'conclusion' => 'SECTION 10 – CONSULTATION AND CONCLUSION',
    ];

    $visibleSections = [];
    foreach ($sections as $section) {
        $fields = array_values(array_filter($section['fields'], fn ($field) => $forms->visible($field, $data)));
        $visibleSections[] = [
            'key' => $section['key'],
            'title' => $sectionTitles[$section['key']] ?? strtoupper($section['title']),
            'fields' => $fields,
        ];
    }

    $screeningTriggers = collect($screeningQuestions)
        ->filter(fn ($question) => ($screening[$question['key']] ?? null) === 'yes')
        ->values();

    $toc = [
        'Disclaimer',
        'DEFINITION OF TERMS',
        'INTRODUCTION',
    ];
    foreach ($visibleSections as $section) {
        $toc[] = $section['title'];
    }
    if ($dpia->status !== 'not_required') {
        $toc[] = 'SECTION 11 – IDENTIFICATION AND ASSESSMENT OF RISKS';
        $toc[] = 'ASSESSMENT';
        $toc[] = 'RECOMMENDATIONS';
        $toc[] = 'Sign off and record outcomes';
    }

    $definitions = [
        'CDPA – Cyber and Data Protection Act [Chapter 12:07] of Zimbabwe',
        'DPIA – Data Protection Impact Assessment',
        'POTRAZ – Postal and Telecommunications Regulatory Authority of Zimbabwe',
        'DPO – Data Protection Officer',
        'Personal data – information relating to an identified or identifiable natural person',
        'Sensitive personal data – special categories of personal data under the CDPA',
        'Data controller – the person who alone or jointly determines the purposes and means of processing',
        'Data processor – the person who processes personal data on behalf of a controller',
    ];
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $dpia->reference }} · {{ $dpia->title }}</title>
    <style>
        @page { margin: 72px 64px 56px 64px; size: letter; }
        * { box-sizing: border-box; }
        body {
            font-family: DejaVu Serif, Times New Roman, serif;
            font-size: 11px;
            line-height: 1.45;
            color: #000;
            margin: 0;
        }

        .page-break { page-break-before: always; }
        .cover {
            page-break-after: always;
            padding-top: 260px;
            text-align: left;
        }
        .cover h1 {
            font-size: 34px;
            font-weight: bold;
            line-height: 1.15;
            margin: 0 0 18px;
        }
        .cover .subtitle {
            font-size: 22px;
            font-weight: bold;
            margin: 0;
        }

        h1.section {
            font-size: 14px;
            font-weight: bold;
            text-transform: uppercase;
            margin: 0 0 10px;
        }
        h2 {
            font-size: 12px;
            font-weight: bold;
            text-transform: uppercase;
            margin: 18px 0 8px;
        }
        h3 {
            font-size: 11px;
            font-weight: bold;
            margin: 12px 0 6px;
        }
        p { margin: 0 0 8px; text-align: justify; }
        ol, ul { margin: 0 0 10px 18px; padding: 0; }
        li { margin: 0 0 4px; text-align: justify; }

        .meta-table, .qa-table, .risk-table, .measures-table {
            width: 100%;
            border-collapse: collapse;
            margin: 0 0 14px;
        }
        .meta-table td {
            border: 1px solid #000;
            padding: 7px 8px;
            vertical-align: top;
            font-size: 10px;
        }
        .meta-table td.k {
            width: 42%;
            font-weight: bold;
            text-transform: uppercase;
            background: #f3f3f3;
        }

        .qa-table td {
            border: none;
            padding: 4px 0;
            vertical-align: top;
        }
        .qa-table td.q {
            font-weight: bold;
            padding-top: 8px;
        }
        .qa-table td.a {
            padding-left: 4px;
            white-space: pre-line;
        }

        .checks { margin: 2px 0 6px; }
        .check {
            display: inline-block;
            margin-right: 14px;
            font-size: 11px;
        }
        .box {
            display: inline-block;
            width: 11px;
            height: 11px;
            border: 1px solid #000;
            text-align: center;
            line-height: 10px;
            font-size: 9px;
            font-weight: bold;
            margin-right: 3px;
            vertical-align: -1px;
        }

        .risk-table th, .risk-table td,
        .measures-table th, .measures-table td,
        .liability-table th, .liability-table td {
            border: 1px solid #000;
            padding: 5px 6px;
            vertical-align: top;
            font-size: 9.5px;
        }
        .risk-table th, .measures-table th, .liability-table th {
            background: #efefef;
            font-weight: bold;
            text-align: left;
        }

        .note {
            margin: 10px 0;
            padding: 8px 10px;
            border: 1px solid #000;
            font-size: 10px;
        }
        .muted { color: #444; }
        .pre { white-space: pre-line; }
        .small { font-size: 10px; }
        .center { text-align: center; }
        .no-break { page-break-inside: avoid; }
        footer {
            position: fixed;
            bottom: -36px;
            left: 0;
            right: 0;
            font-size: 8px;
            color: #555;
            border-top: 0.5px solid #999;
            padding-top: 4px;
        }
    </style>
</head>
<body>
    <footer>
        {{ $dpia->reference }} · {{ $organisation }} · Confidential
    </footer>

    {{-- Cover --}}
    <div class="cover">
        <h1>{{ $documentStatus }}</h1>
        <p class="subtitle">{{ $dpia->title }}</p>
    </div>

    {{-- Disclaimer --}}
    <h1 class="section">Disclaimer</h1>
    <p>
        This Data Protection Impact Assessment (DPIA) has been prepared exclusively for
        {{ $organisation }} for the purpose of assessing privacy, security, and compliance risks
        associated with the processing activities described herein, in accordance with the Cyber and
        Data Protection Act [Chapter 12:07] and applicable regulations and guidelines.
    </p>
    <p>
        The findings, recommendations, and conclusions in this document are based on the information
        made available at the time of assessment, including documentation, systems demonstrations,
        and representations by the client&apos;s personnel.
    </p>
    <p>
        No responsibility is accepted for errors, omissions, or conclusions that may arise from any
        information that was inaccurate, incomplete, or withheld. This DPIA is not legal advice for
        third parties and must not be shared, reproduced, or distributed without prior written consent
        from the assessor.
    </p>
    <p>
        The client remains responsible for implementing technical, organisational, and procedural
        controls recommended in this report and for ensuring ongoing compliance.
    </p>

    {{-- Meta + contents --}}
    <div class="page-break">
        <table class="meta-table">
            <tr>
                <td class="k">Name of the organisation</td>
                <td>{{ strtoupper($organisation) }}</td>
            </tr>
            <tr>
                <td class="k">Author</td>
                <td>{{ strtoupper($author) }}</td>
            </tr>
            <tr>
                <td class="k">DPIA reference</td>
                <td>{{ $dpia->reference }} · Revision {{ $dpia->revision }}</td>
            </tr>
            <tr>
                <td class="k">DPIA owner</td>
                <td>{{ $ownerName }}</td>
            </tr>
            <tr>
                <td class="k">Status</td>
                <td>{{ $documentStatus }}</td>
            </tr>
            <tr>
                <td class="k">Assessment / review period</td>
                <td>
                    {{ optional($dpia->created_at)->format('d F Y') ?? '—' }}
                    @if($dpia->approved_at)
                        – {{ $dpia->approved_at->format('d F Y') }}
                    @elseif($dpia->reviewed_at)
                        – {{ $dpia->reviewed_at->format('d F Y') }}
                    @else
                        – {{ now()->format('d F Y') }}
                    @endif
                </td>
            </tr>
        </table>

        <h2>Contents</h2>
        <ol>
            @foreach($toc as $item)
                <li>{{ $item }}</li>
            @endforeach
        </ol>

        <p class="small">
            This Data Protection Impact Assessment has been prepared by {{ $author }} for
            {{ $organisation }} in relation to {{ $dpia->title }}.
        </p>
    </div>

    {{-- Definitions + introduction --}}
    <div class="page-break">
        <h1 class="section">Definition of terms</h1>
        <ol>
            @foreach($definitions as $definition)
                <li>{{ $definition }}</li>
            @endforeach
        </ol>

        <h1 class="section">Introduction</h1>
        <p class="pre">{{ $answer($data['processing_nature'] ?? null) ?: 'Describe the nature of the processing activity in the DPIA workspace.' }}</p>
        <p class="pre">{{ $answer($data['purpose'] ?? null) ?: 'Describe the purpose of processing personal data in the DPIA workspace.' }}</p>

        <h3>Why is a DPIA required?</h3>
        <p>
            The Cyber and Data Protection Act [Chapter 12:07] (&quot;CDPA&quot;) requires organisations to
            conduct a Data Protection Impact Assessment (DPIA) where high-risk processing is likely
            to result in significant risks to the rights and freedoms of data subjects, particularly
            in cases involving large-scale processing, centralised systems, automated processing, or
            introduction of new technologies.
        </p>

        @if($dpia->screening_outcome === 'not_required')
            <p>
                Screening concluded that a full DPIA is not required for this processing activity.
            </p>
            @if($dpia->screening_justification)
                <p class="pre"><strong>Justification:</strong> {{ $dpia->screening_justification }}</p>
            @endif
        @elseif($screeningTriggers->isNotEmpty())
            <p>A Data Protection Impact Assessment is required for the following reasons:</p>
            <ol>
                @foreach($screeningTriggers as $trigger)
                    <li>{{ $trigger['label'] }}</li>
                @endforeach
            </ol>
        @else
            <p>
                Screening has been completed in the DPIA workspace. Recorded screening answers and
                justification should be reviewed before approval.
            </p>
        @endif

        <h3>Key objectives of the DPIA</h3>
        <ol>
            <li>The lawful basis for processing</li>
            <li>The proportionality and necessity of the processing activity</li>
            <li>Risks to data subjects</li>
            <li>Safeguards to ensure compliance with the CDPA and related regulations</li>
        </ol>
    </div>

    @if($dpia->status === 'not_required')
        <div class="page-break">
            <h1 class="section">Screening outcome</h1>
            <p>Status: DPIA not required.</p>
            @if($dpia->screening_justification)
                <p class="pre">{{ $dpia->screening_justification }}</p>
            @endif
            <table class="qa-table">
                @foreach($screeningQuestions as $question)
                    @php $value = $screening[$question['key']] ?? null; @endphp
                    <tr>
                        <td class="q">{{ $question['label'] }}</td>
                    </tr>
                    <tr>
                        <td class="a">
                            <div class="checks">
                                <span class="check"><span class="box">{{ $value === 'yes' ? 'X' : '' }}</span> Yes</span>
                                <span class="check"><span class="box">{{ $value === 'no' ? 'X' : '' }}</span> No</span>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </table>
        </div>
    @else
        {{-- Form sections --}}
        @foreach($visibleSections as $sectionIndex => $section)
            <div class="page-break">
                <h1 class="section">{{ $section['title'] }}</h1>

                @foreach($section['fields'] as $index => $field)
                    @php
                        $value = $answer($data[$field['key']] ?? null);
                        $number = ($index + 1);
                    @endphp
                    <div class="no-break">
                        <h3>{{ $sectionIndex + 1 }}.{{ $number }}. {{ $field['label'] }}</h3>

                        @if(($field['type'] ?? null) === 'select' && $isYesNo($value))
                            <div class="checks">
                                @foreach($field['options'] as $option)
                                    <span class="check">
                                        <span class="box">{{ $value === $option ? 'X' : '' }}</span>
                                        {{ $option }}
                                    </span>
                                @endforeach
                            </div>
                        @elseif(($field['type'] ?? null) === 'select')
                            <div class="checks">
                                @foreach($field['options'] as $option)
                                    <span class="check">
                                        <span class="box">{{ $value === $option ? 'X' : '' }}</span>
                                        {{ $option }}
                                    </span>
                                @endforeach
                            </div>
                            @if($value && ! $isYesNo($value))
                                <p class="pre">{{ $value }}</p>
                            @endif
                        @elseif(($field['type'] ?? null) === 'multiselect')
                            @if($value)
                                <ul>
                                    @foreach(explode(', ', $value) as $item)
                                        <li>{{ $item }}</li>
                                    @endforeach
                                </ul>
                            @else
                                <p class="muted">Not answered.</p>
                            @endif
                        @else
                            <p class="pre">{{ $value ?: 'Not answered.' }}</p>
                        @endif
                    </div>
                @endforeach
            </div>
        @endforeach

        {{-- Risks --}}
        <div class="page-break">
            <h1 class="section">SECTION 11 – IDENTIFICATION AND ASSESSMENT OF RISKS</h1>

            @if($dpia->risks->isEmpty())
                <p class="muted">No risks have been recorded in the risk register.</p>
            @else
                <table class="risk-table">
                    <thead>
                        <tr>
                            <th style="width:28%;">Risk</th>
                            <th style="width:28%;">Impact on individuals</th>
                            <th style="width:14%;">Likelihood</th>
                            <th style="width:15%;">Overall risk</th>
                            <th style="width:15%;">Residual risk</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($dpia->risks as $risk)
                            <tr>
                                <td><strong>{{ $risk->title }}</strong></td>
                                <td class="pre">{{ $risk->impact_on_individuals ?: '—' }}</td>
                                <td>{{ $risk->likelihood }}/5</td>
                                <td>{{ ucfirst($risk->inherent_level) }} ({{ $risk->inherent_score }})</td>
                                <td>
                                    @if($risk->residual_score !== null)
                                        {{ ucfirst($risk->residual_level) }} ({{ $risk->residual_score }})
                                    @else
                                        {{ ucfirst($risk->inherent_level) }}
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                <h3>Step 6: Identify measures to reduce risk</h3>
                <table class="measures-table">
                    <thead>
                        <tr>
                            <th style="width:22%;">Risk</th>
                            <th style="width:38%;">Mitigation options</th>
                            <th style="width:14%;">Effect on risk</th>
                            <th style="width:13%;">Residual risk</th>
                            <th style="width:13%;">Approved</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($dpia->risks as $risk)
                            <tr>
                                <td><strong>{{ $risk->title }}</strong></td>
                                <td class="pre">{{ $risk->mitigation ?: '—' }}</td>
                                <td>
                                    @if($risk->residual_score !== null && $risk->residual_score < $risk->inherent_score)
                                        Reduced
                                    @elseif($risk->residual_score !== null && $risk->residual_score === $risk->inherent_score)
                                        Unchanged
                                    @else
                                        Under review
                                    @endif
                                </td>
                                <td>
                                    @if($risk->residual_score !== null)
                                        {{ ucfirst($risk->residual_level) }}
                                    @else
                                        {{ ucfirst($risk->inherent_level) }}
                                    @endif
                                </td>
                                <td>
                                    {{ in_array($risk->status, ['mitigated', 'accepted', 'closed'], true) || $dpia->status === 'approved' ? 'Yes' : 'Pending' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif

            <h3>Technical, organisational &amp; contractual measures</h3>
            <table class="measures-table">
                <thead>
                    <tr>
                        <th style="width:33%;">Technical</th>
                        <th style="width:33%;">Organisational</th>
                        <th style="width:34%;">Contractual</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td class="pre">{{ $answer($data['technical_measures'] ?? null) ?: '—' }}</td>
                        <td class="pre">{{ $answer($data['organisational_measures'] ?? null) ?: '—' }}</td>
                        <td class="pre">{{ $answer($data['contractual_measures'] ?? null) ?: '—' }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        {{-- Assessment --}}
        <div class="page-break">
            <h1 class="section">Assessment</h1>
            <p>
                a) Is the deployment of {{ $dpia->title }} compliant with the CDPA?
            </p>
            @php
                $compliant = $dpia->status === 'approved'
                    || filled($answer($data['conclusion'] ?? null));
            @endphp
            <div class="checks">
                <span class="check"><span class="box">{{ $compliant ? 'X' : '' }}</span> Yes, subject to implementation of safeguards</span>
                <span class="check"><span class="box">{{ $compliant ? '' : 'X' }}</span> Pending completion</span>
            </div>

            <p><strong>Findings:</strong></p>
            <p class="pre">{{ $answer($data['conclusion'] ?? null) ?: 'Record the overall conclusion and recommendation in the DPIA workspace.' }}</p>

            <h3>b) Lawful basis</h3>
            @php $grounds = $answer($data['lawful_grounds'] ?? null); @endphp
            @if($grounds)
                <ul>
                    @foreach(explode(', ', $grounds) as $ground)
                        <li>{{ $ground }}</li>
                    @endforeach
                </ul>
            @else
                <p class="muted">Not answered.</p>
            @endif
            <p class="pre">{{ $answer($data['legal_mandate'] ?? null) }}</p>

            <h3>c) Proportionality and safeguards</h3>
            <p class="pre">{{ $answer($data['necessity'] ?? null) ?: 'Not answered.' }}</p>
            <p>
                Residual risk:
                <strong>{{ $dpia->residual_risk_level?->label() ?? 'Not assessed' }}</strong>
                · Inherent risk:
                <strong>{{ $dpia->inherent_risk_level?->label() ?? 'Not assessed' }}</strong>
            </p>
            @if($dpia->regulator_consultation)
                <div class="note">
                    High residual risk has been accepted. Consider consulting the supervisory authority before proceeding.
                    <div class="pre">{{ $dpia->accepted_risk_justification }}</div>
                </div>
            @endif
        </div>

        {{-- Recommendations --}}
        <div class="page-break">
            <h1 class="section">Recommendations</h1>
            <p>
                We recommend that {{ $organisation }} undertakes the following actions to achieve and
                maintain compliance with the CDPA:
            </p>
            <ol>
                <li>Complete and maintain Data Processing Agreements with all processors, partners and third parties involved in this processing activity.</li>
                <li>Ensure technical and organisational measures recorded in this DPIA are implemented and periodically tested.</li>
                <li>Keep retention, deletion, and backup controls aligned to statutory requirements and the storage limitation principle.</li>
                <li>Operate a published Data Subject Access Request channel and respond within required timelines.</li>
                <li>Maintain a clear Data Breach Incident Plan with notification routes to POTRAZ and affected parties without undue delay.</li>
                <li>Review this DPIA annually and after any material change to the processing activity.</li>
            </ol>
            @if($answer($data['dpo_advice'] ?? null))
                <h3>DPO advice</h3>
                <p class="pre">{{ $answer($data['dpo_advice']) }}</p>
            @endif
            @if($answer($data['stakeholders_consulted'] ?? null))
                <h3>Stakeholders consulted</h3>
                <p class="pre">{{ $answer($data['stakeholders_consulted']) }}</p>
            @endif
            <p>
                If these measures are implemented, {{ $organisation }} can demonstrate compliance with
                the Cyber and Data Protection Act [Chapter 12:07], while maintaining trust and legal
                defensibility.
            </p>
        </div>

        {{-- Sign off --}}
        <div class="page-break">
            <h1 class="section">Sign off and record outcomes</h1>
            <table class="meta-table">
                <tr>
                    <td class="k">Measures approved by</td>
                    <td>{{ $ownerName }}</td>
                </tr>
                <tr>
                    <td class="k">Edited / prepared by</td>
                    <td>{{ $author }}</td>
                </tr>
                <tr>
                    <td class="k">Residual risks approved by</td>
                    <td>{{ $reviewerName }}</td>
                </tr>
                <tr>
                    <td class="k">DPO advice provided</td>
                    <td class="pre">{{ $answer($data['dpo_advice'] ?? null) ?: '—' }}</td>
                </tr>
                <tr>
                    <td class="k">Consultation responses reviewed by</td>
                    <td>{{ $reviewerName }}</td>
                </tr>
                <tr>
                    <td class="k">This DPIA will be kept under review by</td>
                    <td>The DPO and project leadership; review annually and after major changes.</td>
                </tr>
                <tr>
                    <td class="k">Validation by</td>
                    <td>{{ $reviewerName }}</td>
                </tr>
                <tr>
                    <td class="k">Status</td>
                    <td>{{ $documentStatus }}</td>
                </tr>
                <tr>
                    <td class="k">Approved on</td>
                    <td>{{ optional($dpia->approved_at)->format('d F Y') ?? '—' }}</td>
                </tr>
                <tr>
                    <td class="k">Next review due</td>
                    <td>{{ optional($dpia->next_review_at)->format('d F Y') ?? '—' }}</td>
                </tr>
                <tr>
                    <td class="k">Supporting files</td>
                    <td>{{ $dpia->attachments->pluck('original_name')->implode(', ') ?: '—' }}</td>
                </tr>
            </table>
        </div>
    @endif
</body>
</html>
