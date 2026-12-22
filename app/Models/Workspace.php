<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** An account. Martin's is the only one for now; every form, site and user belongs to one, so selling accounts later needs no rebuild. */
class Workspace extends Model
{
    protected $fillable = ['name'];

    public function sites(): HasMany
    {
        return $this->hasMany(Site::class);
    }

    public function forms(): HasMany
    {
        return $this->hasMany(Form::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** Makes a new key for other systems (Leads) and returns it once; only its hash is kept. */
    public function newApiKey(): string
    {
        $key = 'fap_'.Str::random(40);
        $this->forceFill(['api_key_hash' => hash('sha256', $key)])->save();

        return $key;
    }

    /** A separate key for Martin's brain, so it and Leads can be switched off one at a time. Returned once; only its hash is kept. */
    public function newBrainKey(): string
    {
        $key = 'fapb_'.Str::random(40);
        $this->forceFill(['brain_key_hash' => hash('sha256', $key)])->save();

        return $key;
    }

    public static function forBrainKey(?string $key): ?self
    {
        return $key ? self::where('brain_key_hash', hash('sha256', $key))->first() : null;
    }

    /** YEUK Marketing's key: drafts and totals only, never anyone's answers. Returned once; only its hash is kept. */
    public function newPlannerKey(): string
    {
        $key = 'fapy_'.Str::random(40);
        $this->forceFill(['planner_key_hash' => hash('sha256', $key)])->save();

        return $key;
    }

    public static function forPlannerKey(?string $key): ?self
    {
        return $key ? self::where('planner_key_hash', hash('sha256', $key))->first() : null;
    }

    public static function forApiKey(?string $key): ?self
    {
        return $key ? self::where('api_key_hash', hash('sha256', $key))->first() : null;
    }

    public static function main(): self
    {
        return self::orderBy('id')->first() ?? self::create(['name' => 'Martin Pavion']);
    }

    public function suppresses(?string $email): bool
    {
        return $email && Suppression::where('workspace_id', $this->id)->where('email', Str::lower(trim($email)))->exists();
    }
}
