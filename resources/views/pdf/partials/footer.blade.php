{{-- Running footer. The right-hand cell is left empty for the "Page X of Y" stamp drawn by App\Services\BrandedPdf. --}}
<div class="doc-footer">
    <table>
        <tr>
            <td style="width: 56%;">
                {{ $brand['organisation_name'] }} · Confidential · Generated {{ now()->format('d M Y, H:i') }}
            </td>
            <td class="powered" style="width: 26%;">
                @if ($brand['show_powered_by'])
                    Powered by
                    @if ($brand['powered_by_data_uri'])
                        <img src="{{ $brand['powered_by_data_uri'] }}" alt="PrivacyCure">
                    @else
                        PrivacyCure
                    @endif
                @endif
            </td>
            <td style="width: 18%;"></td>
        </tr>
    </table>
</div>
