<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * A value that may be stored encrypted. Reads both kinds: plain (ordinary forms) and "enc:" + ciphertext (private
 * forms). Writing gives the plain value; Entry encrypts it on the way to the database when its form is private,
 * because only then is the form known. PrivateValue::class.':string' is for text, the default is for lists.
 * A value that can't be decrypted throws: returning nothing would let the next save overwrite it.
 */
class PrivateValue implements CastsAttributes
{
    public const PREFIX = 'enc:';

    public function __construct(private readonly string $type = 'array') {}

    public function get(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        if ($value === null) {
            return null;
        }
        $plain = self::isEncrypted($value) ? Crypt::decryptString(substr($value, strlen(self::PREFIX))) : $value;

        return $this->type === 'array' ? json_decode($plain, true) : $plain;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return $this->type === 'array' ? json_encode($value, JSON_THROW_ON_ERROR) : (string) $value;
    }

    public static function isEncrypted(mixed $stored): bool
    {
        return is_string($stored) && str_starts_with($stored, self::PREFIX);
    }

    public static function encrypt(string $stored): string
    {
        return self::PREFIX.Crypt::encryptString($stored);
    }
}
