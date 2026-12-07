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
    $brand = $brand ?? \App\Support\TenantBranding::forDocuments($submission->tenant);
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $documentTitle }}</title>
    <style>
        @include('pdf.partials.styles', ['baseSize' => '7.5pt'])
        table.data th, table.data td { padding: 3.5pt 5pt; }
        table.data .req { color: #B45309; font-size: 6.5pt; margin-top: 1pt; }
        table.data .files { color: #475569; font-size: 6.8pt; }
        table.data .answer-text { margin-top: 2pt; }
    </style>
</head>
<body>
    @include('pdf.partials.header', [
        'documentType' => 'Compliance submission report',
        'headerTitle' => $documentTitle,
        'headerSubtitle' => ($submission->framework?->name ?? 'Framework').' · '.$brand['organisation_name'],
    ])
    @include('pdf.partials.footer')

    <div class="title-block">
        <div class="eyebrow">Compliance submission report</div>
        <h1 class="doc-title">{{ $documentTitle }}</h1>
        <div class="doc-subtitle">
            {{ $submission->framework?->name ?? '—' }}@if($submission->framework?->version) (v{{ $submission->framework->version }})@endif
            · {{ $submission->tenant?->name ?? $brand['organisation_name'] }}
        </div>
    </div>

    <table class="kpis">
        <tr>
            <td><div class="k">Status</div><div class="v"><span class="pill brand">{{ $label($statusValue) }}</span></div></td>
            <td class="gap"></td>
            <td><div class="k">Reporting period</div><div class="v">{{ $submission->reporting_period ?: '—' }}</div></td>
            <td class="gap"></td>
            <td><div class="k">Submitted</div><div class="v">{{ optional($submission->submitted_at)->format('d M Y H:i') ?: '—' }}</div></td>
            <td class="gap"></td>
            <td><div class="k">Answered</div><div class="v">{{ $answeredCount }} / {{ $totalQuestions }}</div></td>
            <td class="gap"></td>
            <td><div class="k">Evidence files</div><div class="v">{{ $evidenceCount }}</div></td>
            <td class="gap"></td>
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
        <h2 class="section">Section scores</h2>
        <table class="data">
            <thead>
                <tr>
                    <th style="width:70%;">Section</th>
                    <th style="width:10%;">Score</th>
                    <th style="width:12%;">Rating</th>
                    <th style="width:8%;">Weight</th>
                </tr>
            </thead>
            <tbody>
                @foreach($submission->sectionScores as $sectionScore)
                    <tr class="{{ $loop->even ? 'alt' : '' }}">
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
        <h2 class="section">
            {{ $sectionIndex + 1 }}. {{ $section->name }}
            <span class="meta">{{ $sectionAnswered }} of {{ $section->questions->count() }} answered</span>
        </h2>
        <table class="data">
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
                                    <div class="answer-text">{{ $answerText }}</div>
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
