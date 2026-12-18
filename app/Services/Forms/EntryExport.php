<?php

namespace App\Services\Forms;

use App\Models\Entry;
use App\Models\Form;

/** A spreadsheet of one form's entries: one row each, one column per question across every published version. */
class EntryExport
{
    /** @param resource $out */
    public static function write(Form $form, bool $finishedOnly, $out): void
    {
        $desk = app(FormDesk::class);
        $fields = $form->versions()->orderBy('number')->get()->flatMap(fn ($v) => $form->fields($v->steps))
            ->reject(fn ($f) => FormSchema::isDisplay($f))->unique('key')->values();
        fwrite($out, "\xEF\xBB\xBF"); // so Excel reads the pound sign and accents
        fputcsv($out, array_merge(['Entry', 'Status', 'Email', 'Started', 'Completed', 'Source'], $fields->pluck('label')->all(), ['Company number']));
        $form->entries()->with('version', 'files')->when($finishedOnly, fn ($q) => $q->whereIn('status', ['completed', 'awaiting_documents']))
            ->orderBy('id')->each(function (Entry $e) use ($out, $fields, $desk, $form) {
                $e->setRelation('form', $form);
                fputcsv($out, array_merge(
                    [$e->id, $e->statusLabel(), $e->email, $e->created_at?->timezone('Europe/London')->format('Y-m-d H:i'),
                        $e->completed_at?->timezone('Europe/London')->format('Y-m-d H:i'), $e->meta['utm_source'] ?? $e->meta['source_url'] ?? ''],
                    $fields->map(fn ($f) => self::safe($desk->display($f, $e->answers[$f['key']] ?? null, $e)))->all(),
                    [$e->answers['company_number'] ?? ''],
                ));
            });
    }

    /** Stops a spreadsheet treating an answer as a formula. */
    private static function safe(string $v): string
    {
        $v = $v === '(blank)' ? '' : $v;

        return preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v;
    }
}
