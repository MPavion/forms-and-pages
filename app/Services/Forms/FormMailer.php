<?php

namespace App\Services\Forms;

use App\Models\Entry;
use App\Models\Form;
use App\Models\Setting;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Emails to people who fill in a form (thank you, upload link, reminders), sent through Resend in the
 * site's name. The Resend key and the default sender are entered under Admin > Settings.
 */
class FormMailer
{
    public static function ready(): bool
    {
        return filled(Setting::get('resend_api_key')) || app()->environment('testing');
    }

    /** Who emails about this form come from: the website it is shown on, else the sender under Settings. */
    public static function sender(Form $form): array
    {
        $site = $form->brandSite();

        return ['email' => $site?->from_email ?: Setting::get('mail_from_email') ?: (string) config('mail.from.address'),
            'name' => $site?->from_name ?: $site?->name ?: Setting::get('mail_from_name') ?: $form->brandName(),
            'reply_to' => $site?->reply_to ?: $form->privacyContact()];
    }

    public static function unsubscribeFooter(Entry $entry): string
    {
        return "\n\n--\nDon't want these emails? ".$entry->unsubscribeUrl();
    }

    /** Sends one plain email. Returns false (and reports why) instead of throwing, so a form never breaks. */
    /** @param array<string, string> $attachments file name => contents */
    public function send(Entry $entry, string $to, string $subject, string $body, bool $withUnsubscribe = false, array $attachments = [], ?string $replyTo = null): bool
    {
        if (! self::ready()) {
            return false;
        }
        config(['services.resend.key' => Setting::get('resend_api_key')]);
        ['email' => $fromEmail, 'name' => $fromName, 'reply_to' => $siteReply] = self::sender($entry->brandedForm());
        $replyTo = (filter_var($replyTo, FILTER_VALIDATE_EMAIL) ? $replyTo : null) ?: $siteReply;
        if ($withUnsubscribe) {
            $body .= self::unsubscribeFooter($entry);
        }
        try {
            Mail::mailer(app()->environment('testing') ? config('mail.default') : 'resend')
                ->raw($body, function (Message $m) use ($to, $subject, $fromEmail, $fromName, $replyTo, $entry, $withUnsubscribe, $attachments) {
                    $m->to($to)->subject($subject)->from($fromEmail, $fromName);
                    foreach ($attachments as $name => $data) {
                        $m->attachData($data, $name, ['mime' => 'application/pdf']);
                    }
                    if ($replyTo) {
                        $m->replyTo($replyTo, $fromName);
                    }
                    if ($withUnsubscribe) {
                        $headers = $m->getSymfonyMessage()->getHeaders();
                        $headers->addTextHeader('List-Unsubscribe', '<'.$entry->unsubscribeUrl().'>');
                        $headers->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
                    }
                });
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        return true;
    }
}
