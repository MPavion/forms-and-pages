<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A record that an entry was deleted (or could not be): which, when and why. Never a name or an answer. */
class EntryDeletion extends Model
{
    public const REASONS = ['schedule' => 'on schedule', 'empty' => 'opened but never filled in', 'admin' => 'by an admin'];

    protected $fillable = ['workspace_id', 'form_id', 'entry_id', 'form_name', 'files', 'reason', 'ok', 'user_id'];

    protected function casts(): array
    {
        return ['ok' => 'boolean'];
    }
}
