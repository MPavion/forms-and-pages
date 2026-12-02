<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One thing that happened on a form (view, start, step, abandon, complete...), for drop-off reports. */
class FormEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['form_id', 'entry_id', 'type', 'step'];

    public static function log(Entry $entry, string $type, ?int $step = null): void
    {
        self::create(['form_id' => $entry->form_id, 'entry_id' => $entry->id, 'type' => $type, 'step' => $step]);
    }
}
