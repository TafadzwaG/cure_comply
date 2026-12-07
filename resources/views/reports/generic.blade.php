@extends('pdf._layout')

@section('title', $title)
@section('document_type', 'Register export')
@section('subtitle', count($rows).' '.\Illuminate\Support\Str::plural('record', count($rows)))

@section('content')
    @if(empty($rows))
        <div class="empty">No records matched the selected filters.</div>
    @else
        <table class="data">
            @if(!empty($headings))
                <thead>
                    <tr>
                        @foreach($headings as $heading)
                            <th>{{ $heading }}</th>
                        @endforeach
                    </tr>
                </thead>
            @endif
            <tbody>
                @foreach($rows as $row)
                    <tr class="{{ $loop->even ? 'alt' : '' }}">
                        @foreach($row as $value)
                            <td>{{ is_array($value) ? implode(', ', array_map(fn ($item) => is_scalar($item) ? (string) $item : json_encode($item), $value)) : (filled($value) ? $value : '—') }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endsection
