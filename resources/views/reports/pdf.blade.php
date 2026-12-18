{{-- A report as a printable page, turned into a PDF by PdfMaker. No outside files: everything is inline. --}}
<!DOCTYPE html>
<html lang="en-GB">
<head>
<meta charset="utf-8">
<title>{{ $report->title }}</title>
<style>
    body { font-family: Georgia, 'Times New Roman', serif; color: #1f2933; font-size: 11.5pt; line-height: 1.55; margin: 0; }
    .brand { font-family: Helvetica, Arial, sans-serif; font-size: 9pt; letter-spacing: .08em; text-transform: uppercase; color: {{ $colour }}; border-bottom: 2px solid {{ $colour }}; padding-bottom: 6px; }
    h1 { font-size: 22pt; line-height: 1.2; margin: 22px 0 6px; }
    .for { font-family: Helvetica, Arial, sans-serif; font-size: 9.5pt; color: #616e7c; margin: 0 0 18px; }
    .summary { font-size: 12.5pt; color: #3e4c59; border-left: 3px solid {{ $colour }}; padding-left: 12px; margin: 0 0 18px; }
    h2 { font-size: 14pt; margin: 22px 0 6px; page-break-after: avoid; }
    p { margin: 0 0 9px; }
    .results { font-family: Helvetica, Arial, sans-serif; background: #f5f7fa; padding: 10px 14px; margin: 0 0 18px; font-size: 10pt; }
    .disclaimer { margin-top: 26px; padding-top: 10px; border-top: 1px solid #d9dee4; font-size: 8.5pt; color: #616e7c; }
</style>
</head>
<body>
    <div class="brand">{{ $brand }}</div>
    <h1>{{ $report->title }}</h1>
    <p class="for">{{ $form->headline }} · {{ ($report->approved_at ?? $report->written_at ?? now())->timezone('Europe/London')->format('j F Y') }}</p>
    @if ($report->summary)<p class="summary">{{ $report->summary }}</p>@endif
    @if ($entry->hasResults())
        <div class="results">
            @foreach ($entry->scores['results'] as $r)
                <div><strong>{{ $r['title'] }}</strong>@if ($line = \App\Services\Forms\FormScoring::scoreLine($r, $entry->scores)) · {{ $line }}@endif</div>
            @endforeach
        </div>
    @endif
    @foreach ($report->sections as $section)
        <h2>{{ $section['heading'] }}</h2>
        @foreach (preg_split("/\n\s*\n/", (string) $section['body']) as $para)
            @if (trim($para) !== '')<p>{!! nl2br(e(trim($para))) !!}</p>@endif
        @endforeach
    @endforeach
    <p class="disclaimer">{{ $report->guide?->disclaimerText() ?? \App\Models\ReportGuide::DEFAULT_DISCLAIMER }}</p>
</body>
</html>
