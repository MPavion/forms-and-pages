<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Someone who ticked "Remember me". Their browser keeps a random key (never stored here, only its hash),
 * and the next form on the same website fills in their name and email from it and hides those questions.
 * Each use keeps it for another MONTHS months; "Not you?" forgets it at once; `forms:tidy-remembered` deletes old ones.
 */
class RememberedPerson extends Model
{
    public const MONTHS = 12;

    /** What can be remembered, by the form's `prefill` names. */
    public const DETAILS = ['email', 'first_name', 'last_name'];

    protected $table = 'remembered_people';

    protected $fillable = ['workspace_id', 'key_hash', 'email', 'first_name', 'last_name', 'last_used_at', 'expires_at', 'forgotten_at'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime', 'expires_at' => 'datetime', 'forgotten_at' => 'datetime'];
    }

    /** Remembers the person who finished this entry. Returns the key for their browser, or null without an email. */
    public static function remember(Entry $entry): ?string
    {
        if (! $entry->email) {
            return null;
        }
        $details = self::detailsFrom($entry);
        $key = Str::random(48);
        self::create(['workspace_id' => $entry->form->workspace_id, 'key_hash' => self::hash($key), 'email' => Str::lower($entry->email),
            'first_name' => $details['first_name'] ?? null, 'last_name' => $details['last_name'] ?? null,
            'last_used_at' => now(), 'expires_at' => now()->addMonths(self::MONTHS)]);

        return $key;
    }

    public static function findByKey(?string $key, int $workspaceId): ?self
    {
        if (! is_string($key) || ! preg_match('/^[A-Za-z0-9]{48}$/', $key)) {
            return null;
        }

        return self::where('key_hash', self::hash($key))->where('workspace_id', $workspaceId)
            ->whereNull('forgotten_at')->where('expires_at', '>', now())->first();
    }

    public static function hash(string $key): string
    {
        return hash('sha256', $key);
    }

    /**
     * The form's questions that remembered details can answer: field key => detail. The first email question takes
     * the email; questions set to be filled with first_name or last_name (or with those keys) take the names.
     *
     * @return array<string, string>
     */
    public static function fieldsFor(array $fields): array
    {
        $out = [];
        $email = false;
        foreach ($fields as $f) {
            $type = $f['type'] ?? '';
            if ($type === 'email' && ! $email) {
                $out[$f['key']] = 'email';
                $email = true;

                continue;
            }
            if ($type === 'text') {
                $detail = $f['prefill'] ?? $f['key'];
                if (in_array($detail, ['first_name', 'last_name'], true) && ! in_array($detail, $out, true)) {
                    $out[$f['key']] = $detail;
                }
            }
        }

        return $email ? $out : [];
    }

    /** Answers for this entry's questions from what is remembered. */
    public function answersFor(Entry $entry): array
    {
        $out = [];
        foreach (self::fieldsFor($entry->fields()) as $key => $detail) {
            if (filled($this->{$detail})) {
                $out[$key] = (string) $this->{$detail};
            }
        }

        return $out;
    }

    /** Keeps it for another MONTHS months and takes newer names from a finished entry. */
    public function used(?Entry $finished = null): void
    {
        $changes = ['last_used_at' => now(), 'expires_at' => now()->addMonths(self::MONTHS)];
        if ($finished) {
            $changes += array_filter(self::detailsFrom($finished), fn ($v, $k) => $k !== 'email' && filled($v), ARRAY_FILTER_USE_BOTH);
        }
        $this->update($changes);
    }

    public function forget(): void
    {
        $this->update(['forgotten_at' => now()]);
    }

    private static function detailsFrom(Entry $entry): array
    {
        $out = [];
        foreach (self::fieldsFor($entry->fields()) as $key => $detail) {
            $v = $entry->answers[$key] ?? null;
            if (is_scalar($v) && trim((string) $v) !== '') {
                $out[$detail] = mb_substr(trim((string) $v), 0, 120);
            }
        }

        return $out;
    }
}
