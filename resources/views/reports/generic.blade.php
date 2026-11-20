@extends('pdf._layout')

@section('title', $title)

@section('content')
    @if(empty($rows))
        <p class="muted">No records matched the selected filters.</p>
    @else
        <table>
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
                    <tr>
                        @foreach($row as $value)
                            <td>{{ is_array($value) ? json_encode($value) : ($value ?? '—') }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endsection
