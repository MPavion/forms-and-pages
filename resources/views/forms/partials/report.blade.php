{{-- The person's AI report on their private page. Shown only once it is ready (approved when the form holds reports for review). --}}
<style>
    .report { margin-top: 20px; }
    .report h2 { font-size: 1.35rem; margin: 0 0 8px; }
    .report h3 { font-size: 1.1rem; margin: 22px 0 6px; }
    .report .summary { font-size: 1.05rem; color: #3e4c59; }
    .report .disclaimer { margin-top: 22px; padding-top: 12px; border-top: 1px solid #e3e8ee; font-size: .85rem; color: #616e7c; }
    .report-wait { margin-top: 20px; }
    @media print { header, footer, .trust, .report-print { display: none; } body { background: #fff; } .done { border: 0; padding: 0; } }
</style>
@if ($report->isVisible())
    <article class="done report">
        <h2>{{ $report->title }}</h2>
        @if ($report->summary)<p class="summary">{{ $report->summary }}</p>@endif
        @foreach ($report->sections as $section)
            <h3>{{ $section['heading'] }}</h3>
            @foreach (preg_split("/\n\s*\n/", (string) $section['body']) as $para)
                @if (trim($para) !== '')<p>{!! nl2br(e(trim($para))) !!}</p>@endif
            @endforeach
        @endforeach
        <p class="disclaimer">{{ $report->guide?->disclaimerText() ?? \App\Models\ReportGuide::DEFAULT_DISCLAIMER }}</p>
        <p class="report-print">
            @if ($report->guide?->pdf && \App\Services\Reports\PdfMaker::ready())
                <a href="{{ route('forms.report_pdf', [$report->entry->form->slug, $report->entry->token]) }}">Download as PDF</a> ·
            @endif
            <a href="#" onclick="window.print(); return false;">Print</a>
        </p>
    </article>
@elseif (in_array($report->status, ['queued', 'writing', 'held', 'over_cap'], true))
    <div class="done report-wait">
        <h2>Your personal report</h2>
        <p>We are preparing your personal report. It will appear on this page, and if you gave us your email address we will let you know when it is ready.</p>
    </div>
@endif
