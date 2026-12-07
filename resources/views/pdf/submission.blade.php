@php
    $responsesByQuestion = $responsesByQuestion ?? $submission->responses->keyBy('compliance_question_id');
    $statusValue = is_object($submission->status) ? $submission->status->value : $submission->status;
    $overallScore = $submission->score?->overall_score;
    $scorePill = $overallScore === null ? 'muted' : ($overallScore >= 80 ? 'ok' : ($overallScore >= 50 ? 'warn' : 'bad'));
    $sections = $submission->framework?->sections ?? collect();
    $totalQuestions = $sections->sum(fn ($section) => $section->questions->count());
    $answeredCount = $sections->sum(fn ($section) => $section->questions->filter(function ($question) use ($responsesByQuestion) {
        $response = $responsesByQuestion->get($question->id);

        return filled($response?->answer_value) || filled($response?->answer_text);
    })->count());
    $evidenceCount = $submission->responses->sum(fn ($response) => $response->evidenceFiles->count());
    $label = fn ($value) => \Illuminate\Support\Str::of((string) $value)->replace('_', ' ')->title();
    $documentTitle = $submission->title ?: 'Compliance submission';
    $brand = \App\Support\TenantBranding::forDocuments($submission->tenant);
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
            background: {{ $brand['header_color'] }}; color: {{ $brand['header_foreground'] }}; padding: 7px 12px;
            border-bottom: 2px solid {{ $brand['accent_color'] }};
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

        .summary { margin: 4px 0 6px; }
        .summary td { width: 16.66%; border: 1px solid #e2e8f0; padding: 4px 6px; }
        .summary .k { font-size: 6.5px; text-transform: uppercase; letter-spacing: .4px; color: #64748b; }
        .summary .v { font-size: 9px; font-weight: bold; margin-top: 1px; }

        .scores { margin-bottom: 4px; }
        .scores th { background: #f1f5f9; font-size: 6.5px; text-transform: uppercase; letter-spacing: .4px; color: #475569; border-bottom: 1px solid #cbd5e1; }
        .scores td { border-bottom: 1px solid #e2e8f0; }

        .questions thead { display: table-header-group; }
        .questions tr { page-break-inside: avoid; }
        .questions th {
            background: #f1f5f9; font-size: 6.5px; text-transform: uppercase; letter-spacing: .4px;
            color: #475569; border-bottom: 1px solid #cbd5e1;
        }
        .questions td { border-bottom: 1px solid #e2e8f0; }
        .questions tr.alt td { background: #f8fafc; }
        .questions .num { color: #64748b; }
        .questions .req { color: #b45309; font-size: 6.5px; }
        .questions .files { color: #475569; font-size: 7px; }

        .pill { display: inline-block; padding: 1px 5px; border-radius: 6px; font-size: 6.5px; font-weight: bold; text-transform: uppercase; }
        .pill.brand { background: #e0edff; color: #14417A; }
        .pill.ok { background: #d1fae5; color: #065f46; }
        .pill.warn { background: #fef3c7; color: #92400e; }
        .pill.bad { background: #fee2e2; color: #991b1b; }
        .pill.muted { background: #f1f5f9; color: #64748b; }
    </style>
</head>
<body>
    <header>
        <table>
            <tr>
                <td>
                    @if ($brand['logo_data_uri'])
                        <img src="{{ $brand['logo_data_uri'] }}" alt="" style="height: 22px; max-width: 120px; background: #fff; padding: 2px 4px; border-radius: 3px;">
                    @else
                        <div class="brand">{{ $brand['app_name'] }}</div>
                    @endif
                    <div class="tag">Compliance submission report</div>
                </td>
                <td class="doc">
                    {{ \Illuminate\Support\Str::limit($documentTitle, 90) }}
                    <span>{{ $submission->tenant?->name ?? 'Platform' }} · {{ $submission->framework?->name ?? 'Framework' }}</span>
                </td>
            </tr>
        </table>
    </header>

    <footer>
        Generated {{ now()->format('d M Y H:i') }} · Confidential — do not distribute without authorization.
        @if ($brand['show_powered_by'])
            <span style="float: right;">Powered by @if ($brand['powered_by_data_uri'])<img src="{{ $brand['powered_by_data_uri'] }}" alt="PrivacyCure" style="height: 8px; vertical-align: middle;">@else PrivacyCure @endif</span>
        @endif
    </footer>

    <h1>{{ $documentTitle }}</h1>
    <div class="muted">
        {{ $submission->framework?->name ?? '—' }}@if($submission->framework?->version) (v{{ $submission->framework->version }})@endif
        · {{ $submission->tenant?->name ?? 'Platform' }}
    </div>

    <table class="summary">
        <tr>
            <td><div class="k">Status</div><div class="v"><span class="pill brand">{{ $label($statusValue) }}</span></div></td>
            <td><div class="k">Reporting period</div><div class="v">{{ $submission->reporting_period ?: '—' }}</div></td>
            <td><div class="k">Submitted</div><div class="v">{{ optional($submission->submitted_at)->format('d M Y H:i') ?: '—' }}</div></td>
            <td><div class="k">Answered</div><div class="v">{{ $answeredCount }} / {{ $totalQuestions }}</div></td>
            <td><div class="k">Evidence files</div><div class="v">{{ $evidenceCount }}</div></td>
            <td>
                <div class="k">Overall score</div>
                <div class="v">
                    @if($overallScore !== null)
                        <span class="pill {{ $scorePill }}">{{ round((float) $overallScore, 1) }}%</span>
                    @else
                        <span class="pill muted">Not scored</span>
                    @endif
                </div>
            </td>
        </tr>
    </table>

    @if($submission->sectionScores && $submission->sectionScores->count())
        <table class="scores">
            <thead>
                <tr>
                    <th style="width:70%;">Section score</th>
                    <th style="width:10%;">Score</th>
                    <th style="width:12%;">Rating</th>
                    <th style="width:8%;">Weight</th>
                </tr>
            </thead>
            <tbody>
                @foreach($submission->sectionScores as $sectionScore)
                    <tr>
                        <td>{{ $sectionScore->section?->name ?? 'Section' }}</td>
                        <td>{{ round((float) $sectionScore->score, 1) }}%</td>
                        <td>{{ $label($sectionScore->rating?->value ?? $sectionScore->rating ?? '—') }}</td>
                        <td>{{ $sectionScore->section?->weight ?? 1 }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @foreach($sections as $sectionIndex => $section)
        @php
            $sectionAnswered = $section->questions->filter(fn ($question) => filled($responsesByQuestion->get($question->id)?->answer_value) || filled($responsesByQuestion->get($question->id)?->answer_text))->count();
        @endphp
        <h2>
            {{ $sectionIndex + 1 }}. {{ $section->name }}
            <span class="meta">{{ $sectionAnswered }} of {{ $section->questions->count() }} answered</span>
        </h2>
        <table class="questions">
            <thead>
                <tr>
                    <th style="width:8%;">#</th>
                    <th style="width:37%;">Question</th>
                    <th style="width:9%;">Answer</th>
                    <th style="width:26%;">Notes</th>
                    <th style="width:15%;">Evidence</th>
                    <th style="width:5%;">Score</th>
                </tr>
            </thead>
            <tbody>
                @foreach($section->questions as $i => $question)
                    @php
                        $response = $responsesByQuestion->get($question->id);
                        $answerValue = $response?->answer_value;
                        $answerText = $response?->answer_text;
                        $normalized = strtolower((string) $answerValue);
                        $pill = in_array($normalized, ['yes', 'compliant', 'pass'], true) ? 'ok'
                            : (in_array($normalized, ['no', 'fail', 'non_compliant'], true) ? 'bad'
                            : (in_array($normalized, ['na', 'n/a', 'not_applicable'], true) ? 'muted' : 'warn'));
                        $files = $response?->evidenceFiles ?? collect();
                        $score = $response?->response_score;
                    @endphp
                    <tr class="{{ $i % 2 ? 'alt' : '' }}">
                        <td class="num">{{ $question->code ?: ($sectionIndex + 1).'.'.($i + 1) }}</td>
                        <td>
                            {{ $question->question_text }}
                            @if($question->requires_evidence)
                                <div class="req">Evidence required</div>
                            @endif
                        </td>
                        <td>
                            @if(filled($answerValue))
                                <span class="pill {{ $pill }}">{{ $label($answerValue) }}</span>
                                @if(filled($answerText))
                                    <div style="margin-top:2px;">{{ $answerText }}</div>
                                @endif
                            @elseif(filled($answerText))
                                {{ $answerText }}
                            @else
                                <span class="muted">Not answered</span>
                            @endif
                        </td>
                        <td>{{ $response?->comment_text ?: '—' }}</td>
                        <td class="files">
                            @forelse($files as $file)
                                <div>{{ \Illuminate\Support\Str::limit($file->original_name ?: $file->file_name, 34) }}@if($file->review_status) <span class="muted">({{ $label($file->review_status?->value ?? $file->review_status) }})</span>@endif</div>
                            @empty
                                <span class="muted">—</span>
                            @endforelse
                        </td>
                        <td>{{ $score !== null ? round((float) $score, 1) : '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endforeach
</body>
</html>
