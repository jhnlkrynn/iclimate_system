<!DOCTYPE html>
<html>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $title }}</title>
        @include('partials.favicon')
        @vite(['resources/css/app.css'])
        <style>
            body { color: var(--palette-ink); }
            .print-header { border-bottom: 3px solid var(--sage-700); padding-bottom: 1rem; margin-bottom: 1rem; }
            .print-logo { width: 64px; height: 64px; object-fit: contain; flex: 0 0 auto; }
            .print-meta { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .75rem; margin-bottom: 1rem; }
            .meta-box { border: 1px solid var(--sage-100); border-radius: 8px; background: #fff; padding: .75rem; }
            .meta-label { color: var(--sage-700); font-size: .72rem; font-weight: 800; text-transform: uppercase; }
            .meta-value { font-weight: 800; margin-top: .2rem; }
            table { font-size: .9rem; }
            thead th { background: var(--sage-50) !important; color: var(--palette-ink); white-space: nowrap; }
            td, th { vertical-align: top; }
            @media print {
                .no-print { display: none !important; }
                body { background: #fff !important; }
                .container { max-width: none; width: 100%; padding: 0; }
                .card { box-shadow: none !important; border: 0 !important; }
                a[href]::after { content: ""; }
                table { page-break-inside: auto; }
                tr { page-break-inside: avoid; page-break-after: auto; }
            }
            @media (max-width: 767.98px) { .print-meta { grid-template-columns: 1fr; } }
        </style>
    </head>
    <body class="bg-light">
        <main class="container py-4">
            <div class="print-header d-flex justify-content-between align-items-start gap-3">
                {{-- SQA 2026-12-04 (TC-RPT-010): the MAO seal heads the printed report, as on the other pages. --}}
                <div class="d-flex align-items-start gap-3">
                <img class="print-logo" src="{{ asset('images/mao-lian-seal.png') }}" alt="Municipal Agriculture Office of Lian logo" width="64" height="64" data-print-logo>
                <div>
                    <div class="text-uppercase fw-bold text-success small">Municipal Agriculture Office · Lian, Batangas · iClimate Report</div>
                    <h1 class="h3 mb-1">{{ $title }}</h1>
                    <p class="text-muted mb-0">Generated {{ $generatedAt?->format('Y-m-d H:i') }}</p>
                </div>
                </div>
                <div class="d-flex gap-2 no-print">
                    <button class="btn btn-primary" data-print>Print</button>
                    <button class="btn btn-outline-secondary" data-window-close>Close</button>
                </div>
            </div>

            <section class="print-meta">
                <div class="meta-box"><div class="meta-label">Rows</div><div class="meta-value">{{ number_format($totalRows) }}</div></div>
                <div class="meta-box"><div class="meta-label">Date Range</div><div class="meta-value">{{ ($filters['date_from'] ?? null) ?: 'Start' }} to {{ ($filters['date_to'] ?? null) ?: 'Latest' }}</div></div>
                <div class="meta-box"><div class="meta-label">Barangay</div><div class="meta-value">{{ ($filters['barangay'] ?? null) ?: 'All' }}</div></div>
                <div class="meta-box"><div class="meta-label">Season / Year</div><div class="meta-value">{{ ($filters['season'] ?? null) ? \App\Support\RiceSeason::label($filters['season'], null, 'en') : 'All seasons' }}{{ ! empty($filters['year']) ? ' / '.$filters['year'] : '' }}</div></div>
            </section>

            @if ($reportTypeInfo ?? null)
                <div class="alert alert-light border small">
                    <strong>About this report:</strong> {{ $reportTypeInfo['purpose'] }}
                </div>
            @endif

            @if($tooManyRows)
                <div class="alert alert-warning border">
                    <strong>Too many rows to print at once.</strong> This filter matches {{ number_format($totalRows) }} records, more than the {{ number_format($rowCap) }}-row print limit. Narrow the date range, season, or barangay filter and print again, or use <strong>Download CSV</strong> instead — CSV export has no row limit.
                </div>
            @else
                <div class="alert alert-light border small">
                    This report is generated from iClimate records using the selected filters. Review source records before making final operational decisions.
                </div>
                <div class="card border-0 shadow-sm">
                    <div class="table-responsive">
                        <table class="table table-bordered mb-0">
                            <thead><tr>@foreach ($columns as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
                            <tbody>@forelse ($rows as $row)<tr>@foreach ($columns as $field => $label)<td>{{ data_get($row, $field) }}</td>@endforeach</tr>@empty<tr><td colspan="{{ count($columns) }}" class="text-center text-muted">No records found.</td></tr>@endforelse</tbody>
                        </table>
                    </div>
                </div>
            @endif
        </main>
    <script @nonce>
if (!window.__icDataActions) {
    // Replaces inline on* handlers (strict CSP, script-src-attr none): data-autosubmit, data-print, data-window-close.
    window.__icDataActions = true;
    document.addEventListener("change", (e) => {
        const el = e.target instanceof Element ? e.target.closest("[data-autosubmit]") : null;
        if (el && el.form) (el.form.requestSubmit ? el.form.requestSubmit() : el.form.submit());
    });
    document.addEventListener("click", (e) => {
        const el = e.target instanceof Element ? e.target.closest("[data-print], [data-window-close]") : null;
        if (!el) return;
        e.preventDefault();
        el.hasAttribute("data-print") ? window.print() : window.close();
    });
}
</script>
</body>
</html>
