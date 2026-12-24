<?php

namespace App\Services\Forms;

use App\Jobs\SendEntryToSheet;
use App\Jobs\SendFormWebhook;
use App\Jobs\SendOrderToLeads;
use App\Models\Entry;
use App\Models\EntryFile;
use App\Models\Form;
use App\Models\FormEvent;
use App\Models\Site;
use App\Models\User;
use App\Services\Orders\OrderDesk;
use App\Services\Reports\ReportDesk;
use App\Support\Countries;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;
use ZipArchive;

/**
 * Everything that happens to an entry after the form is made: private links, saving progress as people type,
 * uploads, completion (thank you, upload link, webhook), abandoned-form reminders and deleting old files.
 * Lifted from Leads' FormDesk; the lead handling stays in Leads and is reached through the webhook.
 */
class FormDesk
{
    public function __construct(private readonly FormMailer $mailer) {}

    /** A new private copy of the form (from the open link or an embed). */
    public function start(Form $form, array $meta = [], array $prefill = [], ?string $externalRef = null, ?Site $site = null): Entry
    {
        $entry = $form->entries()->create(['form_version_id' => $form->published_version_id, 'site_id' => $site?->id ?? $form->site_id,
            'status' => 'opened', 'opened_at' => now(),
            'meta' => $meta ?: null, 'prefill' => $prefill ?: null, 'external_ref' => $externalRef]);
        FormEvent::log($entry, 'view');

        return $entry;
    }

    /** A private link made for someone another system (Leads) already knows. One per form and reference, so it can be resumed. */
    public function linkFor(Form $form, string $externalRef, array $prefill = []): Entry
    {
        $entry = $form->entries()->firstOrCreate(['external_ref' => $externalRef],
            ['form_version_id' => $form->published_version_id, 'site_id' => $form->site_id, 'status' => 'sent']);
        if ($prefill && ! $entry->isDone()) {
            $entry->update(['prefill' => array_merge($entry->prefill ?? [], $prefill), 'email' => $entry->email ?: $this->validEmail($prefill['email'] ?? null)]);
        }

        return $entry;
    }

    public function opened(Entry $entry): void
    {
        if ($entry->status === 'sent') {
            $entry->update(['status' => 'opened', 'opened_at' => now()]);
            FormEvent::log($entry, 'view');
        }
    }

    /** Saves answers as they go. Only fields on the form are kept. The email is kept as soon as it is valid, for reminders. */
    public function progress(Entry $entry, array $answers, int $page): void
    {
        if ($entry->isDone() && $entry->form->private_answers) {
            return; // what they signed stays as they signed it
        }
        $answers = $this->onlyFormFields($entry, $answers);
        $merged = array_merge($entry->answers ?? [], $answers);
        $changes = ['answers' => $merged, 'last_activity_at' => now()];
        $steps = count($entry->steps());
        $page = max(0, min($page, $steps));
        if ($page > $entry->page_reached) {
            $changes['page_reached'] = $page;
            FormEvent::log($entry, 'step', $page);
        }
        if (in_array($entry->status, ['sent', 'opened'], true)) {
            $changes += ['status' => 'started', 'started_at' => now(), 'opened_at' => $entry->opened_at ?? now()];
            FormEvent::log($entry, 'start');
        }
        if ($email = $this->emailIn($entry, $merged)) {
            $changes['email'] = $email;
        }
        if ($entry->abandoned_at && ! $entry->isDone()) {
            $changes['abandoned_at'] = null; // they came back
        }
        $entry->update($changes);
    }

    /** Stores uploaded files privately. Returns the stored rows. */
    public function upload(Entry $entry, string $field, array $files): array
    {
        $def = collect($entry->fields())->firstWhere('key', $field);
        if (! $def || $def['type'] !== 'file') {
            return [];
        }
        $room = ($def['max_files'] ?? FormSchema::MAX_FILES) - $entry->files()->where('field', $field)->whereNull('deleted_at')->count();
        $stored = [];
        foreach (array_slice($files, 0, max(0, $room)) as $file) {
            /** @var UploadedFile $file */
            $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension());
            $path = $file->storeAs('entries/'.$entry->id, Str::random(24).'.'.$ext, 'local');
            $stored[] = $entry->files()->create(['field' => $field, 'path' => $path, 'size' => $file->getSize(),
                'name' => Str::limit(basename($file->getClientOriginalName()), 120, '')]);
        }
        if ($stored) {
            $entry->update(['last_activity_at' => now()]);
            if ($entry->status === 'awaiting_documents') {
                $entry->update(['status' => 'completed']);
                $this->tellTeam($entry, 'Documents received');
                $this->webhook($entry, 'form.documents_received');
                if (OrderDesk::isOrder($entry)) {
                    SendOrderToLeads::dispatch($entry->id); // the Contract Check documents they sent later
                }
            }
        }

        return $stored;
    }

    /**
     * The server's checks on a set of answers, without finishing the form (an order checks them before payment).
     *
     * @return array<string, string> errors by field
     */
    public function validate(Entry $entry, array $answers): array
    {
        return $this->check($entry, array_merge($entry->answers ?? [], $this->onlyFormFields($entry, $answers)));
    }

    /**
     * Checks the answers on the server (required fields, email, UK mobile, postcode) and finishes the form.
     *
     * @return array<string, string> errors by field; empty when it went through
     */
    public function complete(Entry $entry, array $answers): array
    {
        if ($entry->isDone() && $entry->form->private_answers) {
            return [];
        }
        $answers = array_merge($entry->answers ?? [], $this->onlyFormFields($entry, $answers));
        $errors = $this->check($entry, $answers);
        if ($errors) {
            return $errors;
        }
        foreach ($entry->fields() as $f) {
            if ($f['type'] === 'uk_mobile' && filled($answers[$f['key']] ?? null)) {
                $answers[$f['key']] = FormSchema::normaliseMobile($answers[$f['key']]);
            }
            if ($f['type'] === 'uk_postcode' && filled($answers[$f['key']] ?? null)) {
                $answers[$f['key']] = FormSchema::normalisePostcode($answers[$f['key']]);
            }
            if ($f['type'] === 'phone' && filled($answers[$f['key']] ?? null)) {
                $answers[$f['key']] = FormSchema::normalisePhone($answers[$f['key']]);
            }
        }
        if ($entry->isDone()) {
            $entry->update(['answers' => $answers]);

            return [];
        }

        $missing = $this->missingDocuments($entry, $answers);
        // Keep the exact agreement they ticked, so it can be shown later even if the form's wording changes.
        $meta = $entry->meta ?? [];
        if (in_array('yes', (array) ($answers['consent'] ?? []), true) && ($label = collect($entry->fields())->firstWhere('key', 'consent')['options'][0]['label'] ?? null)) {
            $meta['consent_text'] = $label;
            $meta['consent_at'] = now()->toIso8601String();
        }
        $scores = FormScoring::results($entry->scoring(), $entry->fields(), $answers);
        $entry->update(['answers' => $answers, 'scores' => $scores, 'meta' => $meta ?: null, 'status' => $missing ? 'awaiting_documents' : 'completed', 'completed_at' => now(),
            'page_reached' => count($entry->steps()), 'started_at' => $entry->started_at ?? now(), 'opened_at' => $entry->opened_at ?? now(),
            'last_activity_at' => now(), 'abandoned_at' => null, 'email' => $this->emailIn($entry, $answers) ?? $entry->email]);
        FormEvent::log($entry, 'complete');

        $form = $entry->form;
        $this->email($entry, ...$this->thanksText($entry));
        if ($missing) {
            $this->sendUploadLink($entry);
        }
        $this->tellTeam($entry, $missing ? 'Form completed, documents to come' : 'Form completed');
        $this->notifyOwner($entry, $missing);
        $this->webhook($entry, $missing ? 'form.awaiting_documents' : 'form.completed');
        if (! $form->private_answers && preg_match(SendEntryToSheet::URL_PATTERN, trim((string) $form->sheet_url))) {
            SendEntryToSheet::dispatch($entry->id);
        }
        app(ReportDesk::class)->queue($entry); // an AI report, when the form has a report guide switched on

        return [];
    }

    /** Tells the form's webhook address, if it has one, in the background. Never for a private form. */
    public function webhook(Entry $entry, string $event): void
    {
        if (filled($entry->form?->webhook_url) && ! $entry->form->private_answers) {
            SendFormWebhook::dispatch($entry->id, $event);
        }
    }

    /** File fields they were shown but left empty, by label. */
    public function missingDocuments(Entry $entry, ?array $answers = null): array
    {
        $have = $entry->files()->whereNull('deleted_at')->pluck('field')->unique();

        return collect($entry->fields())
            ->filter(fn ($f) => $f['type'] === 'file' && FormSchema::visible($f, $answers ?? $entry->answers ?? []) && ! $have->contains($f['key']))
            ->pluck('label')->values()->all();
    }

    public function sendUploadLink(Entry $entry): void
    {
        if ($this->email($entry, ...$this->uploadText($entry, $this->missingDocuments($entry)))) {
            $entry->update(['upload_link_sent_at' => now()]);
        }
    }

    // The wording of each email, as [subject, text]. EmailPreviews shows the same wording in the admin.

    /** After finishing: the thank-you message, with the results when the form emails them. @return array{0: string, 1: string} */
    public function thanksText(Entry $entry): array
    {
        $form = $entry->form;
        $thanks = $form->thank_you ?: 'Thank you. We have your details and will be in touch shortly.';
        if ($entry->hasResults() && ! empty($entry->scoring()['email']) && ! $form->private_answers) {
            return ['Your results', $thanks."\n\n".FormScoring::text($entry->scores)
                ."\n\nYou can see your results again at any time here (the link is private to you):\n{$entry->url()}"];
        }

        return ['Thank you', $thanks];
    }

    /** @return array{0: string, 1: string} */
    public function uploadText(Entry $entry, array $missing): array
    {
        $missing = implode(', ', $missing) ?: 'your documents';

        return ['Your secure upload link',
            "When you have them to hand, you can send us {$missing} here:\n\n{$entry->uploadUrl()}\n\nThe link is private to you. Files are kept confidential and deleted once we are done with them."];
    }

    /** @return array{0: string, 1: string} */
    public function remindText(Entry $entry): array
    {
        return $entry->status === 'awaiting_documents'
            ? ['A reminder about your documents', "Just a reminder: when you have them, you can upload your documents securely here:\n\n{$entry->uploadUrl()}\n\nThere's no need to start again."]
            : ['Your form is saved', $this->reminderText($entry)];
    }

    /** "Save and finish later". @return array{0: string, 1: string} */
    public function laterText(Entry $entry): array
    {
        return ['Your link to finish later', "Your answers so far are saved. Carry on whenever you are ready with this link:\n\n{$entry->url()}\n\nThe link is private to you, so please don't share it."];
    }

    /** The email to the owner about a new entry. @return array{0: string, 1: string} */
    public function ownerText(Entry $entry, array $missing): array
    {
        $form = $entry->form;
        $link = 'Open it in the admin: '.url('/admin/entries/'.$entry->id);
        if ($form->private_answers) { // a private form's email says only that one arrived
            return ['New entry: '.$form->name, "A new entry on {$form->name}.\n\n{$link}"];
        }

        return ['New entry: '.$form->name.($entry->email ? ' ('.$entry->email.')' : ''),
            'A new entry'.($entry->email ? ' from '.$entry->email : '')." on {$form->name}.\n\n{$link}"
            .($missing ? "\n\nDocuments still to come: ".implode(', ', $missing) : '')."\n\n".$this->answersText($entry)];
    }

    /** The whole email to a person: greeting, text and sign-off in the website's name. @return array{0: string, 1: string} */
    public function wrap(Entry $entry, string $subject, string $text): array
    {
        $form = $entry->brandedForm(); // written as the website the person used
        $first = collect($entry->fields())->firstWhere('prefill', 'first_name');
        $name = $first ? trim((string) ($entry->answers[$first['key']] ?? '')) : '';
        $name = $name ?: (string) ($entry->prefill['first_name'] ?? '');
        $from = (string) ($form->brandSite()?->from_name ?: $form->brandName());

        return [$subject.': '.$form->headline, ($name ? "Hi {$name},\n\n" : "Hello,\n\n").$text."\n\nThanks,\n{$from}"];
    }

    /** Most times one person can ask for their link, so the button can't be used to pester an address. */
    public const MAX_LATER_EMAILS = 3;

    /**
     * "Save and finish later": emails someone the link to the form they are part way through, because they asked for it.
     * The address is used for this email only: it is not kept and never gets reminders. Returns an error, or null when sent.
     */
    public function finishLater(Entry $entry, string $address): ?string
    {
        $to = $this->validEmail($address);
        if (! $to) {
            return 'Please enter a valid email address.';
        }
        $sent = (int) ($entry->meta['later_emails'] ?? 0);
        if ($sent >= self::MAX_LATER_EMAILS) {
            return 'We have already sent you this link. Please check your inbox and spam folder.';
        }
        if ($entry->unsubscribed_at || $entry->form->workspace->suppresses($to)) {
            return 'We can\'t email this address, because it has asked us not to. Copy the link instead.';
        }
        $entry->update(['meta' => ['later_emails' => $sent + 1] + ($entry->meta ?? [])]); // counted first, even if sending fails
        [$subject, $body] = $this->wrap($entry, ...$this->laterText($entry));

        return $this->mailer->send($entry, $to, $subject, $body) ? null : 'Sorry, the email could not be sent. Copy the link instead.';
    }

    /**
     * Abandoned-form reminders, and reminders for documents not sent. Returns how many went out.
     * The first goes first_reminder_after_hours after they stop, the rest every reminder_every_days, up to max_reminders,
     * only between 8am and 8pm UK time. Entries with no email address are skipped without using up a reminder.
     * An entry is marked abandoned when its first reminder is due; it stops the moment they finish or unsubscribe.
     */
    public function remind(): int
    {
        $hour = (int) now('Europe/London')->format('G');
        if ($hour < config('forms.quiet_before') || $hour >= config('forms.quiet_after')) {
            return 0;
        }
        $sent = 0;
        Entry::with('form.site', 'form.workspace', 'version')->whereIn('status', ['opened', 'started', 'awaiting_documents'])
            ->whereNotNull('email')->whereNull('unsubscribed_at')
            ->whereHas('form', fn ($q) => $q->where('active', true))
            ->where('created_at', '>=', now()->subDays(60))
            ->each(function (Entry $entry) use (&$sent) {
                $form = $entry->form;
                if ($entry->reminders_sent >= $form->max_reminders || $form->workspace->suppresses($entry->email)) {
                    return;
                }
                $since = $entry->last_reminded_at ?? $entry->upload_link_sent_at ?? $entry->last_activity_at ?? $entry->updated_at;
                $wait = $entry->reminders_sent === 0 && $entry->status !== 'awaiting_documents'
                    ? now()->subHours(max(1, $form->first_reminder_after_hours))
                    : now()->subDays(max(1, $form->reminder_every_days));
                if ($since->gt($wait)) {
                    return;
                }
                if (! $entry->abandoned_at && $entry->status !== 'awaiting_documents') {
                    $entry->update(['abandoned_at' => now()]);
                    FormEvent::log($entry, 'abandon', $entry->page_reached ?: null);
                    if ($form->webhook_on_abandon) {
                        $this->webhook($entry, 'form.abandoned');
                    }
                }
                [$subject, $text] = $this->remindText($entry);
                $ok = $this->email($entry, $subject, $text, true);
                // Count the attempt even when sending failed, so we do not keep trying.
                $entry->update(['reminders_sent' => $entry->reminders_sent + 1, 'last_reminded_at' => now()]);
                if ($ok) {
                    FormEvent::log($entry, 'reminder');
                    $sent++;
                }
            });

        return $sent;
    }

    private function reminderText(Entry $entry): string
    {
        $steps = count($entry->steps());
        $where = $entry->status === 'started' && $steps && $entry->page_reached > 0
            ? "You got to step {$entry->page_reached} of {$steps} of our short form and your answers are saved."
            : 'You started our short form'.($entry->status === 'started' ? ' and your answers are saved' : '').'.';

        return $where." You can pick up where you left off here:\n\n{$entry->url()}\n\nIt only takes a couple of minutes.";
    }

    /** Deletes uploaded files once the form's keep-for period has passed. */
    public function deleteOldFiles(): int
    {
        $count = 0;
        Entry::with('form')->whereNull('files_deleted_at')->whereHas('files', fn ($q) => $q->whereNull('deleted_at'))
            ->each(function (Entry $entry) use (&$count) {
                $from = $entry->completed_at ?? $entry->created_at;
                if ($from->gt(now()->subDays(max(1, $entry->form->delete_files_after_days)))) {
                    return;
                }
                $entry->files()->whereNull('deleted_at')->each(function (EntryFile $f) use (&$count) {
                    Storage::disk('local')->delete($f->path);
                    $f->update(['deleted_at' => now()]);
                    $count++;
                });
                Storage::disk('local')->deleteDirectory('entries/'.$entry->id);
                $entry->update(['files_deleted_at' => now()]);
            });

        return $count;
    }

    /** A zip with the answers and the files. Returns the temp file path. */
    public function pack(Entry $entry): string
    {
        $path = tempnam(sys_get_temp_dir(), 'pack').'.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('answers.txt', $this->answersText($entry));
        foreach ($entry->files()->whereNull('deleted_at')->get() as $i => $f) {
            if (Storage::disk('local')->exists($f->path)) {
                $zip->addFromString(($i + 1).'-'.preg_replace('/[^\w.\- ]/', '_', $f->name), Storage::disk('local')->get($f->path));
            }
        }
        $zip->close();

        return $path;
    }

    public function answersText(Entry $entry): string
    {
        $form = $entry->form;
        $lines = [$form->headline, 'Form: '.$form->name, 'Status: '.$entry->statusLabel(),
            'Completed: '.($entry->completed_at?->timezone('Europe/London')->format('j M Y H:i') ?? 'not yet'), ''];
        foreach ($entry->steps() as $step) {
            $lines[] = '== '.$step['title'];
            foreach ($step['fields'] as $f) {
                if (! FormSchema::isDisplay($f)) {
                    $lines[] = $f['label'].': '.$this->display($f, $entry->answers[$f['key']] ?? null, $entry);
                }
            }
            $lines[] = '';
        }
        if ($entry->answers['company_number'] ?? null) {
            $lines[] = 'Company number: '.$entry->answers['company_number'];
        }
        if ($entry->hasResults()) {
            $lines[] = '== Results';
            $lines[] = FormScoring::text($entry->scores);
        }

        return implode("\n", $lines);
    }

    public function display(array $f, mixed $value, Entry $entry): string
    {
        if ($f['type'] === 'file') {
            $names = $entry->files->where('field', $f['key'])->pluck('name');

            return $names->isEmpty() ? '(none)' : $names->implode(', ').($entry->files_deleted_at ? ' (deleted)' : '');
        }
        if ($f['type'] === 'signature') {
            return FormSchema::validSignature($value) ? '(signed)' : '(blank)';
        }
        if ($f['type'] === 'grid') {
            $cols = collect($f['options'])->pluck('label', 'value');
            $lines = collect($f['rows'])->filter(fn ($r) => isset($value[$r['value']]))->map(fn ($r) => $r['label'].': '.($cols[$value[$r['value']]] ?? $value[$r['value']]));

            return $lines->isEmpty() ? '(blank)' : $lines->implode('; ');
        }
        $labels = collect($f['options'] ?? [])->pluck('label', 'value')->all() + ['yes' => 'Yes', 'no' => 'No'];
        $values = is_array($value) ? $value : (filled($value) ? [$value] : []);

        return $values ? implode(', ', array_map(fn ($v) => $labels[$v] ?? (string) $v, $values)) : '(blank)';
    }

    public static function postcodeIsReal(string $postcode): bool
    {
        try {
            $r = Http::timeout(5)->get('https://api.postcodes.io/postcodes/'.rawurlencode($postcode).'/validate');

            return $r->successful() ? (bool) $r->json('result') : true; // if the checker is down, accept the format check
        } catch (Throwable) {
            return true;
        }
    }

    private function check(Entry $entry, array $answers): array
    {
        $errors = [];
        $haveFiles = $entry->files()->whereNull('deleted_at')->pluck('field');
        foreach ($entry->fields() as $f) {
            if (! FormSchema::visible($f, $answers) || FormSchema::isDisplay($f) || $f['type'] === 'hidden') {
                continue;
            }
            $v = $answers[$f['key']] ?? null;
            if ($f['type'] === 'file') {
                if (! empty($f['required']) && ! $haveFiles->contains($f['key'])) {
                    $errors[$f['key']] = 'Please upload a file.';
                }

                continue;
            }
            $empty = is_array($v) ? $v === [] : trim((string) $v) === '';
            if ($empty) {
                if (! empty($f['required'])) {
                    $errors[$f['key']] = 'Please fill this in.';
                }

                continue;
            }
            $error = match ($f['type']) {
                'email' => filter_var(trim((string) $v), FILTER_VALIDATE_EMAIL) ? null : 'Please enter a valid email address.',
                'uk_mobile' => FormSchema::normaliseMobile((string) $v) ? null : 'Please enter a UK mobile number beginning with 07.',
                'uk_postcode' => ($pc = FormSchema::normalisePostcode((string) $v)) && self::postcodeIsReal($pc) ? null : 'Please enter a valid UK postcode (e.g. M1 1AA).',
                'phone' => FormSchema::normalisePhone((string) $v) ? null : 'Please enter a phone number, with the country code if outside the UK.',
                'dropdown', 'radio' => in_array((string) $v, array_column($f['options'], 'value'), true) ? null : 'Please choose one of the options.',
                'country' => Countries::valid((string) $v) ? null : 'Please choose a country from the list.',
                'slider', 'rating' => is_numeric($v) && $v >= $f['min'] && $v <= $f['max'] ? null : "Please choose a number from {$f['min']} to {$f['max']}.",
                'grid' => ! empty($f['required']) && count((array) $v) < count($f['rows']) ? 'Please answer every row.' : null,
                'signature' => FormSchema::validSignature($v) ? null : 'Please sign again.',
                'checkbox', 'choice_images' => array_diff(array_map('strval', (array) $v), array_column($f['options'], 'value')) ? 'Please choose from the options.' : null,
                'yes_no' => in_array((string) $v, ['yes', 'no'], true) ? null : 'Please choose yes or no.',
                'order' => array_diff(array_map('strval', (array) $v), array_column($f['options'], 'value')) ? 'Please choose from the options.' : null,
                'premises' => $v === 'none' || preg_match(OrderDesk::REF, (string) $v) ? null : 'Please choose your business, or "None of these".',
                'invite_code' => mb_strlen(trim((string) $v)) <= 40 ? null : 'That code is too long.',
                'appointment' => preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', (string) $v) ? null : 'Please choose a time.',
                'number' => is_numeric(trim((string) $v)) ? null : 'Please enter a number.',
                'date' => self::isDate((string) $v) ? null : 'Please enter a date.',
                default => null,
            } ?? $this->checkRules($f, $v, $answers);
            if ($error) {
                $errors[$f['key']] = $f['error'] ?? $error;
            }
        }

        return $errors;
    }

    /** The question's own checks (length, range, dates, number of ticks, same as another answer). Null when they pass. */
    private function checkRules(array $f, mixed $v, array $answers): ?string
    {
        if (in_array($f['type'], FormSchema::LENGTH_TYPES, true)) {
            $len = mb_strlen(trim((string) $v));
            if ((isset($f['min_length']) && $len < $f['min_length']) || (isset($f['max_length']) && $len > $f['max_length'])) {
                return FormSchema::lengthMessage($f);
            }
        }
        if ($f['type'] === 'number') {
            $n = (float) trim((string) $v);
            if ((isset($f['min']) && $n < $f['min']) || (isset($f['max']) && $n > $f['max'])) {
                return FormSchema::numberMessage($f);
            }
            if (! empty($f['whole']) && ! preg_match('/^\s*-?\d+\s*$/', (string) $v)) {
                return 'Please enter a whole number.';
            }
        }
        if ($f['type'] === 'date') {
            $d = trim((string) $v);
            if (isset($f['min_date']) && $d < FormSchema::checkDate($f['min_date'])) {
                return $f['min_date'] === 'today' ? 'Please choose today or a later date.' : 'Please choose a date from '.date('j M Y', strtotime($f['min_date'])).'.';
            }
            if (isset($f['max_date']) && $d > FormSchema::checkDate($f['max_date'])) {
                return $f['max_date'] === 'today' ? 'Please choose today or an earlier date.' : 'Please choose a date up to '.date('j M Y', strtotime($f['max_date'])).'.';
            }
        }
        if (in_array($f['type'], FormSchema::TICK_TYPES, true)) {
            $n = count((array) $v);
            if (isset($f['min_choices']) && $n < $f['min_choices']) {
                return "Please choose at least {$f['min_choices']}.";
            }
            if (isset($f['max_choices']) && $n > $f['max_choices']) {
                return "Please choose no more than {$f['max_choices']}.";
            }
        }
        if (isset($f['same_as'])) {
            $norm = fn ($x) => mb_strtolower(trim((string) (is_scalar($x) ? $x : '')));
            if ($norm($v) !== $norm($answers[$f['same_as']] ?? null)) {
                return 'This does not match.';
            }
        }

        return null;
    }

    private static function isDate(string $v): bool
    {
        $v = trim($v);

        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4));
    }

    private function onlyFormFields(Entry $entry, array $answers): array
    {
        $fields = collect($entry->fields())->reject(fn ($f) => FormSchema::isDisplay($f) || $f['type'] === 'file')->keyBy('key');
        $clean = [];
        foreach ($answers as $k => $v) {
            $f = $fields[$k] ?? null;
            if ((! $f && $k !== 'company_number') || ($f['type'] ?? null) === 'hidden') { // hidden values come from the entry, never the browser
                continue;
            }
            $clean[$k] = match ($f['type'] ?? null) {
                // A grid answer is {row: column}, only for rows and columns the question has.
                'grid' => is_array($v) ? array_filter(array_intersect_key(array_map(fn ($x) => is_scalar($x) ? (string) $x : null, $v), array_flip(array_column($f['rows'], 'value'))),
                    fn ($x) => in_array($x, array_column($f['options'], 'value'), true)) : null,
                'signature' => FormSchema::validSignature($v) ? $v : null,
                default => is_array($v) ? array_slice(array_map(fn ($x) => mb_substr((string) $x, 0, 200), array_filter($v, 'is_scalar')), 0, FormSchema::MAX_OPTIONS)
                    : (is_scalar($v) ? mb_substr((string) $v, 0, 5000) : null),
            };
        }
        foreach ($fields->where('type', 'hidden') as $key => $f) {
            if (filled($entry->prefill[$key] ?? null)) {
                $clean[$key] = (string) $entry->prefill[$key];
            }
        }

        return $clean;
    }

    /** The first valid email answer on the form. */
    private function emailIn(Entry $entry, array $answers): ?string
    {
        foreach ($entry->fields() as $f) {
            if ($f['type'] === 'email' && ($email = $this->validEmail($answers[$f['key']] ?? null))) {
                return $email;
            }
        }

        return null;
    }

    private function validEmail(mixed $v): ?string
    {
        $v = is_string($v) ? Str::lower(trim($v)) : '';

        return filter_var($v, FILTER_VALIDATE_EMAIL) ? $v : null;
    }

    private function recipient(Entry $entry): ?string
    {
        $to = $entry->email ?: $this->validEmail($entry->prefill['email'] ?? null);

        return $to && ! $entry->unsubscribed_at && ! $entry->form->workspace->suppresses($to) ? $to : null;
    }

    /** Emails the person in the site's name. */
    private function email(Entry $entry, string $subject, string $text, bool $reminder = false): bool
    {
        $to = $this->recipient($entry);
        if (! $to) {
            return false;
        }
        [$subject, $body] = $this->wrap($entry, $subject, $text);

        return $this->mailer->send($entry, $to, $subject, $body, $reminder);
    }

    /** An email about the new entry to the addresses on the form (the owner, not the person who filled it in). */
    private function notifyOwner(Entry $entry, array $missing): void
    {
        $form = $entry->form;
        $to = $form->notifyEmails();
        if (! $to) {
            return;
        }
        [$subject, $body] = $this->ownerText($entry, $missing);
        foreach ($to as $address) {
            $this->mailer->send($entry, $address, $subject, $body, false, [], $form->private_answers ? null : $entry->email);
        }
    }

    /** A bell notification for the admins. */
    private function tellTeam(Entry $entry, string $what): void
    {
        $company = $entry->form->private_answers ? null : $entry->answers['company'] ?? $entry->answers['company_name_manual'] ?? null;
        Notification::make()->success()->title($what.($company ? ': '.Str::limit((string) $company, 50) : ''))
            ->body('Form: '.$entry->form->name)
            ->actions([Action::make('view')->label('Open entry')->url(url('/admin/entries/'.$entry->id))->markAsRead()])
            ->sendToDatabase(User::where('is_admin', true)->where('workspace_id', $entry->form->workspace_id)->get());
    }
}
