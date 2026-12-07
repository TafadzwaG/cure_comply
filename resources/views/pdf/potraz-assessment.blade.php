@php
    $answerLabel = fn ($key) => $key !== null ? ($answerOptions[$key]['label'] ?? '') : '';
    $points = fn ($key) => $key === null ? '' : ($key === 'na' ? 'N/A' : (string) $answerOptions[$key]['points']);
    $remarks = fn ($key) => $answers[$key]['remarks'] ?? '';
    $percent = fn ($value) => $value === null ? '' : rtrim(rtrim(number_format($value, 1), '0'), '.').'%';
    $date = fn ($value) => $value ? $value->format('j F Y') : '';
    // The checklist keeps the regulator's published layout; the workspace identity sits in the footer.
    $brand = $brand ?? \App\Support\TenantBranding::forDocuments($assessment->tenant);
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $document['title'] }} — {{ $assessment->controller_name }}</title>
    <style>
        @page { margin: 86pt 57pt 56pt 57pt; }
        * { box-sizing: border-box; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: 10.5pt; line-height: 1.32; color: #231f20; margin: 0; }

        /* Repeated on every page: header band, crest and watermark (positions measured from the original). */
        .watermark { position: fixed; top: 120pt; left: 43pt; width: 404pt; z-index: -10; }
        .header { position: fixed; top: -64pt; left: 0; right: 0; height: 50pt; }
        .header .bar { position: absolute; left: 51pt; top: 21.5pt; width: 124pt; height: 6pt; background: #4871b8; }
        .header .line1 { position: absolute; left: 183pt; top: 6pt; font-size: 9.6pt; color: #231f20; }
        .header .line2 { position: absolute; left: 183pt; top: 18.5pt; font-size: 9.6pt; font-weight: bold; color: #00aeef; }
        .header .crest { position: absolute; left: 439pt; top: 0; width: 40pt; }

        h1 { font-weight: normal; font-size: 19pt; line-height: 1.25; color: #5b9bd3; margin: 0 0 14pt; }
        .field { font-size: 11.5pt; margin: 0 0 11pt; }
        table.fld { width: auto; border-collapse: collapse; margin: 0 0 9pt; }
        table.fld td { border: none; padding: 0; font-size: 11.5pt; vertical-align: bottom; white-space: nowrap; }
        table.fld td.val { border-bottom: 0.8pt solid #231f20; padding: 0 2pt 2pt 5pt; white-space: normal; }
        .options span.opt { margin-right: 6pt; }
        .box { display: inline-block; width: 8pt; height: 8pt; border: 0.8pt solid #231f20; margin-left: 3pt;
               font-size: 7pt; line-height: 8pt; text-align: center; font-weight: bold; vertical-align: -2pt; }

        h2 { font-weight: normal; font-size: 11.5pt; color: #243e91; margin: 20pt 0 6pt; }
        h2 .letter { margin-right: 24pt; }
        h3 { font-weight: normal; font-size: 11.5pt; color: #243e91; margin: 16pt 0 6pt; }
        p.plain { font-size: 11pt; margin: 0 0 11pt; }
        p.legend-title { font-size: 11pt; color: #3a6fc4; margin: 14pt 0 11pt; }

        table { width: 100%; border-collapse: collapse; page-break-inside: auto; }
        tr { page-break-inside: avoid; }
        thead { display: table-header-group; }
        th { color: #ffffff; font-weight: bold; font-size: 10pt; text-align: left; padding: 2pt 4pt; border: 0.6pt solid #4871b7; }
        td { font-size: 10pt; padding: 2pt 4pt; border: 0.6pt solid #4871b7; vertical-align: top; }
        th.c1 { background: #5b9ad3; }
        th.c2 { background: #4871b7; }
        th.c2d { background: #243d90; }
        th.c3 { background: #00adef; }
        td.answer, td.num { text-align: left; }
        .rem { font-size: 9pt; }

        .signature { margin-top: 18pt; }

        .brand-footer { position: fixed; bottom: -38pt; left: 0; right: 0; height: 20pt; border-top: 0.6pt solid {{ $brand['primary_border'] }}; padding-top: 5pt; }
        .brand-footer table { width: auto; }
        .brand-footer td { border: none; padding: 0 6pt 0 0; font-size: 7pt; color: #64748b; vertical-align: middle; }
        .brand-footer img { height: 13pt; max-width: 90pt; }
        .brand-footer .rule { width: 2pt; background: {{ $brand['accent_color'] }}; padding: 0; }
        .page-break { page-break-before: always; }
    </style>
</head>
<body>
    <img class="watermark" src="{{ $watermark }}" alt="">
    <div class="header">
        <div class="bar"></div>
        <div class="line1">{{ $document['header_line_1'] }}</div>
        <div class="line2">{{ $document['header_line_2'] }}</div>
        <img class="crest" src="{{ $crest }}" alt="">
    </div>
    <div class="brand-footer">
        <table><tr>
            @if ($brand['logo_data_uri'])<td><img src="{{ $brand['logo_data_uri'] }}" alt=""></td>@endif
            <td class="rule"></td>
            <td>Prepared by {{ $brand['organisation_name'] }} · Confidential @if ($brand['show_powered_by'])· Powered by PrivacyCure @endif</td>
        </tr></table>
    </div>

    <h1>{{ $document['title'] }}</h1>

    <table class="fld"><tr><td>Name of Data Controller:</td><td class="val" style="width: 300pt;">{{ $assessment->controller_name }}</td></tr></table>
    <table class="fld"><tr><td>Sector:</td><td class="val" style="width: 380pt;">{{ $assessment->sector }}</td></tr></table>
    <table class="fld"><tr><td>Date of Assessment:</td><td class="val" style="width: 320pt;">{{ $date($assessment->assessment_date) }}</td></tr></table>
    <p class="field options">Type of Assessment:
        @foreach($types as $key => $label)
            <span class="opt">{{ $label }}<span class="box">{{ $assessment->assessment_type === $key ? 'X' : '' }}</span></span>
        @endforeach
    </p>
    <p class="field options">Method:
        @foreach($methods as $key => $label)
            <span class="opt">{{ $label }}<span class="box">{{ $assessment->method === $key ? 'X' : '' }}</span></span>
        @endforeach
    </p>
    <table class="fld"><tr><td>Assessor(s):</td><td class="val" style="width: 360pt;">{{ $assessment->assessors }}</td></tr></table>

    {{-- Part 1: checklist --}}
    @foreach($sections as $section)
        @if($section['letter'])
            <h2><span class="letter">{{ $section['letter'] }}</span>{{ $section['title'] }}</h2>
        @else
            <h3>{{ $section['title'] }}</h3>
        @endif
        <table>
            <thead>
                <tr>
                    <th class="c1" style="width: 33%;">Requirement</th>
                    <th class="c2" style="width: 18%;">Yes/No</th>
                    <th class="c3" style="width: 49%;">Evidence/Remarks</th>
                </tr>
            </thead>
            <tbody>
                @foreach($section['items'] as $item)
                    @php $answer = $answers[$item['key']]['answer'] ?? null; @endphp
                    <tr>
                        <td>{{ $item['question'] }}</td>
                        <td class="answer">{{ $answerLabel($answer) }}</td>
                        <td class="rem">{{ $remarks($item['key']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endforeach

    {{-- H. Findings summary --}}
    <h2><span class="letter">H.</span>Findings Summary</h2>
    <table>
        <thead>
            <tr>
                <th class="c1" style="width: 33%;">Compliance Area</th>
                <th class="c2" style="width: 34%;">Status (Compliant / Partial / Non-Compliant)</th>
                <th class="c3" style="width: 33%;">Priority (High / Medium / Low)</th>
            </tr>
        </thead>
        <tbody>
            @foreach($sections as $section)
                <tr>
                    <td>{{ $section['title'] }}</td>
                    <td>{{ $findings[$section['key']]['status'] ? $statuses[$findings[$section['key']]['status']] : '' }}</td>
                    <td>{{ $findings[$section['key']]['priority'] ? $priorities[$findings[$section['key']]['priority']] : '' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <p class="plain" style="margin-top: 16pt;">Recommendations</p>
    <p class="plain">(To be completed in a separate Report)</p>
    <table class="fld"><tr><td>Assessor(s) Name &amp; Signature:</td><td class="val" style="width: 200pt;">{{ $assessment->signatory_name }}</td></tr></table>
    <table class="fld"><tr><td>Date:</td><td class="val" style="width: 150pt;">{{ $date($assessment->signed_on) }}</td></tr></table>

    {{-- Part 2: scoring checklist --}}
    <p class="plain" style="margin-top: 16pt;">{{ $document['scoring_title'] }}</p>
    <p class="plain">Scoring Method</p>
    <p class="plain">Yes = 2 points</p>
    <p class="plain">Partial = 1 point</p>
    <p class="plain">No = 0 points</p>
    <p class="plain">Not Applicable (N/A) = Excluded from scoring</p>
    <p class="plain">Compliance Percentage Formula: (Points Scored ÷ Max Points) × 100, where Max Points = 2 × requirements assessed (N/A excluded)</p>

    @foreach($sections as $index => $section)
        @php $sectionScore = $score['sections'][$section['key']]; @endphp
        <h3>{{ $index + 1 }}. {{ $section['title'] }} (Max {{ $sectionScore['max'] }} points)</h3>
        <table>
            <thead>
                <tr>
                    <th class="c1" style="width: 53%;">Requirement</th>
                    <th class="c2" style="width: 16%;">Score (0–2)</th>
                    <th class="c3" style="width: 31%;">Evidence/Remarks</th>
                </tr>
            </thead>
            <tbody>
                @foreach($section['items'] as $itemIndex => $item)
                    @php $answer = $answers[$item['key']]['answer'] ?? null; @endphp
                    <tr>
                        <td>{{ $index + 1 }}.{{ $itemIndex + 1 }} {{ $item['requirement'] }}</td>
                        <td class="num">{{ $points($answer) }}</td>
                        <td class="rem">{{ $remarks($item['key']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endforeach

    <p class="plain" style="margin-top: 16pt;">SUMMARY SCORING TABLE</p>
    <table>
        <thead>
            <tr>
                <th class="c1" style="width: 37%;">Section</th>
                <th class="c2d" style="width: 16%;">Max Points</th>
                <th class="c2" style="width: 16%;">Points Scored</th>
                <th class="c3" style="width: 31%;">Compliance % per Section</th>
            </tr>
        </thead>
        <tbody>
            @foreach($sections as $section)
                @php $sectionScore = $score['sections'][$section['key']]; @endphp
                <tr>
                    <td>{{ $section['title'] }}</td>
                    <td>{{ $sectionScore['max'] }}</td>
                    <td>{{ $sectionScore['answered'] ? $sectionScore['scored'] : '' }}</td>
                    <td>{{ $percent($sectionScore['percent']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div style="margin-top: 22pt;"></div><table class="fld"><tr><td>Overall Compliance %:</td><td class="val" style="width: 330pt;">{{ $percent($score['percent']) }}{{ $score['legend'] ? ' — '.$score['legend'] : '' }}</td></tr></table>

    <p class="legend-title">Compliance Status Legend</p>
    @foreach($legend as $band)
        <p class="plain">{{ $band['range'] }} = {{ $band['label'] }}</p>
    @endforeach
</body>
</html>
