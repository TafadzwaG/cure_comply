@php
    $m = [
        'top' => \App\Services\BrandedPdf::MARGIN_TOP,
        'side' => \App\Services\BrandedPdf::MARGIN_SIDE,
        'bottom' => \App\Services\BrandedPdf::MARGIN_BOTTOM,
    ];
    $baseSize = $baseSize ?? '9pt';
@endphp
        @page { margin: {{ $m['top'] }}pt {{ $m['side'] }}pt {{ $m['bottom'] }}pt {{ $m['side'] }}pt; }
        * { box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: {{ $baseSize }}; line-height: 1.45; color: #1E293B; margin: 0; }

        /* Running header and footer (every page) */
        .doc-header, .doc-footer { font-family: DejaVu Sans, sans-serif; }
        .doc-header { position: fixed; top: -{{ $m['top'] - 18 }}pt; left: 0; right: 0; height: {{ $m['top'] - 30 }}pt; }
        .doc-header table { width: 100%; border-collapse: collapse; margin: 0; }
        .doc-header td { border: none; padding: 0; vertical-align: middle; background: none; }
        .doc-header .logo img { height: 28pt; max-width: 170pt; }
        .doc-header .logo .wordmark { font-size: 13pt; font-weight: bold; color: {{ $brand['ink'] }}; }
        .doc-header .meta { text-align: right; }
        .doc-header .type { font-size: 6.5pt; font-weight: bold; letter-spacing: 1pt; text-transform: uppercase; color: {{ $brand['accent_text'] }}; }
        .doc-header .title { font-size: 9pt; font-weight: bold; color: {{ $brand['ink'] }}; margin-top: 1pt; }
        .doc-header .sub { font-size: 7pt; color: #64748B; margin-top: 1pt; }
        .doc-header .rule { margin-top: 7pt; }
        .doc-header .rule td { height: 2.5pt; padding: 0; font-size: 0; line-height: 0; }

        .doc-footer { position: fixed; bottom: -{{ $m['bottom'] - 12 }}pt; left: 0; right: 0; height: 18pt; border-top: 0.6pt solid #E2E8F0; padding-top: 5pt; }
        .doc-footer table { width: 100%; border-collapse: collapse; margin: 0; }
        .doc-footer td { border: none; padding: 0; font-size: 6.5pt; color: #64748B; vertical-align: middle; background: none; }
        .doc-footer .powered { text-align: center; }
        .doc-footer .powered img { height: 15pt; vertical-align: -5pt; }

        /* Title block on the first page */
        .title-block { margin: 0 0 12pt; }
        .eyebrow { font-size: 7pt; font-weight: bold; letter-spacing: 1pt; text-transform: uppercase; color: {{ $brand['accent_text'] }}; }
        h1.doc-title { font-size: 18pt; line-height: 1.2; color: {{ $brand['ink'] }}; margin: 3pt 0 3pt; }
        .doc-subtitle { font-size: 9pt; color: #475569; }

        /* Key figures */
        table.kpis { width: 100%; border-collapse: collapse; margin: 0 0 12pt; }
        table.kpis td.gap { width: 6pt; border: none; background: none; padding: 0; }
        table.kpis td { border: 0.6pt solid {{ $brand['primary_border'] }}; border-top: 2.5pt solid {{ $brand['ink'] }}; background: {{ $brand['primary_soft'] }}; padding: 6pt 8pt; vertical-align: top; }
        table.kpis .k { font-size: 6.5pt; letter-spacing: .5pt; text-transform: uppercase; color: #64748B; }
        table.kpis .v { font-size: 12pt; font-weight: bold; color: {{ $brand['ink'] }}; margin-top: 2pt; }

        /* Key / value details */
        table.details { width: 100%; border-collapse: collapse; margin: 0 0 12pt; }
        table.details td { border-bottom: 0.6pt solid #E2E8F0; padding: 5pt 6pt; vertical-align: top; }
        table.details td.k { width: 22%; font-size: 7pt; font-weight: bold; letter-spacing: .4pt; text-transform: uppercase; color: #64748B; background: {{ $brand['primary_soft'] }}; }

        /* Section headings */
        h2.section { font-size: 10.5pt; color: {{ $brand['ink'] }}; background: {{ $brand['primary_soft'] }}; border-left: 3pt solid {{ $brand['accent_color'] }}; padding: 5pt 8pt; margin: 16pt 0 6pt; page-break-after: avoid; }
        h2.section .meta { float: right; font-size: 7.5pt; font-weight: normal; color: #64748B; }
        h3.sub { font-size: 9.5pt; color: {{ $brand['ink'] }}; margin: 12pt 0 4pt; page-break-after: avoid; }
        .section-note { font-size: 8pt; color: #64748B; margin: 0 0 6pt; }

        /* Data tables */
        table.data { width: 100%; border-collapse: collapse; margin: 0 0 10pt; }
        table.data thead { display: table-header-group; }
        table.data tr { page-break-inside: avoid; }
        table.data th { background: {{ $brand['ink'] }}; color: #FFFFFF; font-size: 6.8pt; font-weight: bold; letter-spacing: .4pt; text-transform: uppercase; text-align: left; padding: 5pt 6pt; vertical-align: bottom; }
        table.data td { border-bottom: 0.6pt solid #E2E8F0; padding: 4.5pt 6pt; text-align: left; vertical-align: top; }
        table.data tr.alt td { background: {{ $brand['primary_soft'] }}; }
        table.data td.num { color: #64748B; white-space: nowrap; }

        .pill { display: inline-block; padding: 1pt 5pt; border-radius: 6pt; font-size: 6.5pt; font-weight: bold; letter-spacing: .3pt; text-transform: uppercase; }
        .pill.brand { background: {{ $brand['primary_tint'] }}; color: {{ $brand['ink'] }}; }
        .pill.ok { background: #D1FAE5; color: #065F46; }
        .pill.warn { background: #FEF3C7; color: #92400E; }
        .pill.bad { background: #FEE2E2; color: #991B1B; }
        .pill.muted { background: #F1F5F9; color: #64748B; }

        .muted { color: #64748B; }
        .empty { padding: 14pt; text-align: center; color: #64748B; border: 0.6pt dashed #CBD5E1; }
        .page-break { page-break-before: always; }
        .no-break { page-break-inside: avoid; }
