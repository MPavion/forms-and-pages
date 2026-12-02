<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** An address we must not email again (unsubscribed, bounced, complained). */
class Suppression extends Model
{
    protected $fillable = ['workspace_id', 'email', 'reason'];

    public static function add(int $workspaceId, string $email, string $reason): void
    {
        self::firstOrCreate(['workspace_id' => $workspaceId, 'email' => Str::lower(trim($email))], ['reason' => $reason]);
    }
}
