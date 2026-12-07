{{-- Running header: workspace logo on the left, document identity on the right, brand rule underneath. --}}
<div class="doc-header">
    <table>
        <tr>
            <td class="logo">
                @if ($brand['logo_data_uri'])
                    <img src="{{ $brand['logo_data_uri'] }}" alt="{{ $brand['organisation_name'] }}">
                @else
                    <span class="wordmark">{{ $brand['app_name'] }}</span>
                @endif
            </td>
            <td class="meta">
                @if (filled($documentType ?? null))
                    <div class="type">{{ $documentType }}</div>
                @endif
                <div class="title">{{ \Illuminate\Support\Str::limit($headerTitle ?? '', 80) }}</div>
                @if (filled($headerSubtitle ?? null))
                    <div class="sub">{{ \Illuminate\Support\Str::limit($headerSubtitle, 90) }}</div>
                @endif
            </td>
        </tr>
    </table>
    <table class="rule">
        <tr>
            <td style="width: 14%; background: {{ $brand['accent_color'] }};"></td>
            <td style="background: {{ $brand['ink'] }};"></td>
        </tr>
    </table>
</div>
