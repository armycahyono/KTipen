<?php

namespace App\Core\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * Mengenkripsi kolom string sensitif saat ditulis ke DB,
 * dan tetap aman membaca nilai plaintext lama (backward-compatible)
 * tanpa melempar DecryptException.
 */
class SafeEncryptedString implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        try {
            return Crypt::decryptString((string) $value);
        } catch (DecryptException) {
            return (string) $value;
        }
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        // Hindari double-encrypt jika nilai sudah terenkripsi valid
        try {
            Crypt::decryptString((string) $value);
            return (string) $value;
        } catch (DecryptException) {
            return Crypt::encryptString((string) $value);
        }
    }
}
