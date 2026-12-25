<?php

namespace App\Services\Forms;

use App\Models\Entry;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\Site;
use Illuminate\Support\Str;

/**
 * Every email a form sends, filled in with made-up answers, for the admin's email preview. The wording comes from
 * FormDesk, which sends the real ones, so the two can't drift apart. Nothing is saved or sent.
 */
class EmailPreviews
{
    public function __construct(private FormDesk $desk) {}

    /** @return list<array{name: string, when: string, sent: bool, from: string, reply_to: ?string, to: string, subject: string, body: string}> */
    public function for(Form $form, ?Site $site = null): array
    {
        $entry = $this->sample($form, $site);
        $sender = FormMailer::sender($entry->brandedForm());
        $asksEmail = filled($entry->email);
        $steps = $form->steps ?? [];
        $files = collect($form->fields($steps))->where('type', 'file')->pluck('label')->values()->all();
        $noEmail = 'Not sent: the form does not ask for an email address.';
        $out = [];
        $add = function (string $name, string $when, bool $sent, array $email, bool $unsubscribe = false, ?string $to = null, ?string $replyTo = null) use (&$out, $entry, $sender) {
            $out[] = ['name' => $name, 'when' => $when, 'sent' => $sent, 'from' => "{$sender['name']} <{$sender['email']}>", 'reply_to' => $replyTo ?: $sender['reply_to'],
                'to' => $to ?: (string) ($entry->email ?: 'the person'), 'subject' => $email[0], 'body' => $email[1].($unsubscribe ? FormMailer::unsubscribeFooter($entry) : '')];
        };
        $person = fn (array $text) => $this->desk->wrap($entry, ...$text);

        $add($entry->hasResults() && ! empty($form->scoring['email']) && ! $form->private_answers ? 'Results' : 'Thank you',
            $asksEmail ? 'Straight after someone finishes the form.' : $noEmail, $asksEmail, $person($this->desk->thanksText($entry)));
        if ($files) {
            $add('Upload link', $asksEmail ? 'Straight after finishing, when documents are still to come.' : $noEmail, $asksEmail, $person($this->desk->uploadText($entry, $files)));
        }
        $entry->status = 'started';
        $reminds = $asksEmail && $form->max_reminders > 0;
        $add('Reminder', $reminds ? "{$form->first_reminder_after_hours} ".Str::plural('hour', (int) $form->first_reminder_after_hours)
            ." after someone stops part way, then every {$form->reminder_every_days} ".Str::plural('day', (int) $form->reminder_every_days).", {$form->max_reminders} at most, 8am to 8pm."
            : ($asksEmail ? 'Not sent: reminders are set to 0.' : $noEmail), $reminds, $person($this->desk->remindText($entry)), true);
        if ($files) {
            $entry->status = 'awaiting_documents';
            $add('Reminder about documents', $reminds ? "Every {$form->reminder_every_days} ".Str::plural('day', (int) $form->reminder_every_days).' while documents are still to come.' : ($asksEmail ? 'Not sent: reminders are set to 0.' : $noEmail),
                $reminds, $person($this->desk->remindText($entry)), true);
        }
        $entry->status = 'started';
        $add('Save and finish later', $form->save_later ? 'When someone asks for their link.' : 'Not sent: "Save and finish later" is off for this form.', (bool) $form->save_later,
            $person($this->desk->laterText($entry)));
        $entry->status = 'completed';
        $to = $form->notifyEmails();
        $add('New entry, to you', $to ? 'Straight after someone finishes the form.' : 'Not sent: add your address under Form settings, "Email each new entry to".', (bool) $to,
            $this->desk->ownerText($entry, []), false, implode(', ', $to) ?: 'you', $form->private_answers ? null : $entry->email);

        return $out;
    }

    /** An unsaved entry that answered every question of the draft. */
    private function sample(Form $form, ?Site $site): Entry
    {
        $steps = $form->steps ?? [];
        $answers = [];
        foreach ($form->fields($steps) as $f) {
            if (FormSchema::isDisplay($f) || ! FormSchema::visible($f, $answers) || ($value = $this->answer($f)) === null) {
                continue;
            }
            $answers[$f['key']] = $value;
        }
        $email = collect($form->fields($steps))->firstWhere('type', 'email');
        $entry = new Entry(['form_id' => $form->id, 'token' => str_repeat('x', 40), 'status' => 'completed', 'site_id' => $site?->id, 'page_reached' => 1, 'completed_at' => now()]);
        $entry->id = 0;
        $entry->setRelation('form', $form)->setRelation('site', $site)->setRelation('files', collect())
            ->setRelation('version', (new FormVersion)->forceFill(['steps' => $steps, 'scoring' => $form->scoring]));
        $entry->answers = $answers;
        $entry->email = $email ? 'jane@example.com' : null;
        $entry->scores = FormScoring::results($form->scoring, $form->fields($steps), $answers);

        return $entry;
    }

    private function answer(array $f): mixed
    {
        $first = $f['options'][0]['value'] ?? null;
        $middle = fn () => $f['min'] + intdiv($f['max'] - $f['min'], 2);

        return match ($f['type']) {
            'radio', 'dropdown' => $f['options'][intdiv(count($f['options']), 2)]['value'],
            'checkbox', 'choice_images' => [$first],
            'grid' => collect($f['rows'])->mapWithKeys(fn ($r) => [$r['value'] => $first])->all(),
            'yes_no' => 'yes', 'slider', 'rating' => $middle(), 'number' => $f['min'] ?? 1, 'date' => now()->toDateString(),
            'email' => 'jane@example.com', 'phone', 'uk_mobile' => '07123456789', 'uk_postcode' => 'PR8 1AB', 'country' => 'United Kingdom',
            'company_search' => 'Example Ltd', 'hidden', 'file', 'signature', 'premises', 'order', 'invite_code', 'appointment' => null,
            default => match ($f['prefill'] ?? $f['key']) {
                'first_name' => 'Jane', 'last_name' => 'Smith', 'company_name' => 'Example Ltd', default => 'Their answer',
            },
        };
    }
}
