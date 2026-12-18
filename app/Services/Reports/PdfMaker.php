<?php

namespace App\Services\Reports;

use App\Models\EntryReport;
use App\Models\Setting;
use Closure;
use RuntimeException;
use Spatie\Browsershot\Browsershot;

/**
 * Turns a report into a PDF with Browsershot (MIT), which drives a headless Chrome. The server needs Node, Puppeteer and
 * Chrome for this, so it stays off until Martin has said yes to installing them and switched "PDF reports" on under
 * Settings. Until then people use the page's own "Print or save as PDF".
 */
class PdfMaker
{
    /** Tests swap this in: fn (string $html) => string (the PDF's bytes). */
    public static ?Closure $fake = null;

    public static function ready(): bool
    {
        return self::$fake !== null || (bool) Setting::get('pdf_enabled');
    }

    public function html(EntryReport $report): string
    {
        $entry = $report->entry;

        return view('reports.pdf', ['report' => $report, 'form' => $entry->form, 'entry' => $entry,
            'colour' => $entry->brandedForm()->colour(), 'brand' => $entry->brandedForm()->brandName()])->render();
    }

    public function bytes(EntryReport $report): string
    {
        if (! $report->isVisible()) {
            throw new RuntimeException('This report is not ready.');
        }
        $html = $this->html($report);
        if (self::$fake) {
            return (self::$fake)($html);
        }
        if (! self::ready()) {
            throw new RuntimeException('PDF reports are switched off under Settings.');
        }
        $shot = Browsershot::html($html)->format('A4')->margins(18, 16, 18, 16)->showBackground()
            ->noSandbox()->timeout(60);
        foreach (['node' => 'setNodeBinary', 'npm' => 'setNpmBinary', 'chrome' => 'setChromePath', 'node_modules' => 'setNodeModulePath'] as $key => $method) {
            if ($path = config("reports.pdf.{$key}")) {
                $shot->{$method}($path);
            }
        }

        return $shot->pdf();
    }
}
