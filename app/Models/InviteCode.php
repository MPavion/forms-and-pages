<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * An invitation code for a paid order form. A valid code makes the whole order free. The code itself is
 * never shown on the form (Martin, 2026-12-12): someone arriving with ?code= sees "Your invitation has been applied".
 */
class InviteCode extends Model
{
    protected $fillable = ['workspace_id', 'form_id', 'label', 'external_ref', 'code', 'code_hash', 'max_uses', 'uses', 'expires_at', 'active'];

    protected function casts(): array
    {
        return ['code' => 'encrypted', 'expires_at' => 'datetime', 'active' => 'boolean', 'max_uses' => 'integer', 'uses' => 'integer'];
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    /** How long a new code lasts unless changed: 3 working days (Martin, 2026-12-21). */
    public const DEFAULT_WORKING_DAYS = 3;

    public static function hash(string $code): string
    {
        return hash('sha256', self::normalise($code));
    }

    /** Codes are matched without spaces, dashes or case. */
    public static function normalise(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
    }

    /** A new random code, easy to read aloud (no 0/O or 1/I): e.g. K7QM-4TXR-9PWD. */
    public static function generate(): string
    {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $raw = '';
        for ($i = 0; $i < 12; $i++) {
            $raw .= $chars[random_int(0, strlen($chars) - 1)];
        }

        return implode('-', str_split($raw, 4));
    }

    public static function make(int $workspaceId, string $label, ?string $code = null, ?int $maxUses = 1, ?int $formId = null, $expiresAt = null): self
    {
        $code = trim((string) $code) !== '' ? trim($code) : self::generate();

        return self::create(['workspace_id' => $workspaceId, 'form_id' => $formId, 'label' => Str::limit($label, 120, ''), 'code' => $code,
            'code_hash' => self::hash($code), 'max_uses' => $maxUses, 'expires_at' => $expiresAt]);
    }

    /** The code if it can still be used on this form, else null. */
    public static function usable(Form $form, ?string $code): ?self
    {
        if (strlen(self::normalise((string) $code)) < 4) {
            return null;
        }
        $c = self::where('workspace_id', $form->workspace_id)->where('code_hash', self::hash((string) $code))->first();

        return $c && $c->canBeUsedOn($form) ? $c : null;
    }

    /** Made by Martin's Leads for one business it emailed, not a general code. */
    public function isPersonal(): bool
    {
        return str_starts_with((string) $this->external_ref, 'lead:');
    }

    public function canBeUsedOn(Form $form): bool
    {
        return $this->active && $this->workspace_id === $form->workspace_id && (! $this->form_id || $this->form_id === $form->id)
            && (! $this->expires_at || $this->expires_at->isFuture()) && ($this->max_uses === null || $this->uses < $this->max_uses);
    }

    /** Counts one use, only while uses remain (safe if two people press at once). */
    public function useOnce(): bool
    {
        return (bool) self::whereKey($this->id)->where(fn ($q) => $q->whereNull('max_uses')->orWhereColumn('uses', '<', 'max_uses'))
            ->update(['uses' => DB::raw('uses + 1')]);
    }
}
