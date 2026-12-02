<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A website Martin runs. Its forms may be shown on its domains, and emails to people go out in its name. */
class Site extends Model
{
    protected $fillable = ['workspace_id', 'name', 'domains', 'from_name', 'from_email', 'reply_to', 'controller_name', 'controller_details', 'privacy_email'];

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function forms(): HasMany
    {
        return $this->hasMany(Form::class);
    }
}
