@php
    $statusValue = is_object($framework->status) ? $framework->status->value : $framework->status;
    $questionCount = $framework->sections->sum(fn ($section) => $section->questions->count());
    $evidenceCount = $framework->sections->sum(fn ($section) => $section->questions->where('requires_evidence', true)->count());
    $label = fn ($value) => \Illuminate\Support\Str::of((string) $value)->replace('_', ' ')->title();
@endphp
@extends('pdf._layout')

@section('title', $framework->name)
@section('document_type', 'Compliance framework')
@section('subtitle', $framework->version ? 'Version '.$framework->version : '')

@section('content')
    <table class="kpis">
        <tr>
            <td><div class="k">Status</div><div class="v"><span class="pill brand">{{ $label($statusValue) }}</span></div></td>
            <td class="gap"></td>
            <td><div class="k">Sections</div><div class="v">{{ $framework->sections->count() }}</div></td>
            <td class="gap"></td>
            <td><div class="k">Questions</div><div class="v">{{ $questionCount }}</div></td>
            <td class="gap"></td>
            <td><div class="k">Evidence required</div><div class="v">{{ $evidenceCount }}</div></td>
        </tr>
    </table>

    @if($framework->description)
        <table class="details">
            <tr>
                <td class="k">Description</td>
                <td>{{ $framework->description }}</td>
            </tr>
        </table>
    @endif

    @forelse($framework->sections as $sectionIndex => $section)
        <h2 class="section">
            {{ $sectionIndex + 1 }}. {{ $section->name }}
            <span class="meta">Weight {{ $section->weight }} · {{ $section->questions->count() }} {{ \Illuminate\Support\Str::plural('question', $section->questions->count()) }}</span>
        </h2>
        @if($section->description)
            <p class="section-note">{{ $section->description }}</p>
        @endif

        <table class="data">
            <thead>
                <tr>
                    <th style="width: 8%;">#</th>
                    <th>Question</th>
                    <th style="width: 15%;">Answer type</th>
                    <th style="width: 9%;">Weight</th>
                </tr>
            </thead>
            <tbody>
                @foreach($section->questions as $i => $q)
                    <tr class="{{ $i % 2 ? 'alt' : '' }}">
                        <td class="num">{{ $q->code ?: ($sectionIndex + 1).'.'.($i + 1) }}</td>
                        <td>
                            {{ $q->question_text }}
                            @if($q->requires_evidence)
                                <div><span class="pill warn">Evidence required</span></div>
                            @endif
                        </td>
                        <td class="muted">{{ $label(is_object($q->answer_type) ? $q->answer_type->value : $q->answer_type) }}</td>
                        <td>{{ $q->weight ?? 1 }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @empty
        <div class="empty">This framework has no sections yet.</div>
    @endforelse
@endsection
