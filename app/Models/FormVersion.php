<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A published copy of a form's questions. Entries remember which one they answered. */
class FormVersion extends Model
{
    protected $fillable = ['form_id', 'number', 'steps', 'scoring', 'published_by'];

    protected function casts(): array
    {
        return ['steps' => 'array', 'scoring' => 'array'];
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }
}
