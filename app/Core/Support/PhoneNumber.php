<?php

namespace App\Core\Support;

class PhoneNumber
{
    /**
     * Normalisasi nomor telepon ke format E.164 (contoh: +6285119922949, +60123456789).
     * Mengembalikan null jika input kosong.
     */
    public static function normalizeE164(?string $raw, string $defaultCountryCode = '62'): ?string
    {
        if ($raw === null) {
            return null;
        }

        $trimmed = trim($raw);
        if ($trimmed === '' || $trimmed === '-') {
            return null;
        }

        // Hapus spasi, tanda hubung, titik, kurung, dan karakter non-digit selain '+' di depan
        $hasPlus = str_starts_with($trimmed, '+');
        $digits = preg_replace('/\D/', '', $trimmed) ?? '';

        if ($digits === '') {
            return null;
        }

        // 1. Jika diawali '+' (mis. +62 851-1992-2949, +60 12..., +65 91...)
        if ($hasPlus) {
            // Tangani kesalahan umum +620851... -> +62851...
            if (str_starts_with($digits, $defaultCountryCode . '0')) {
                $digits = $defaultCountryCode . substr($digits, strlen($defaultCountryCode) + 1);
            }
            return '+' . $digits;
        }

        // 2. Prefix internasional IDD '00' (mis. 0060123456789 -> +60123456789)
        if (str_starts_with($digits, '00') && strlen($digits) > 4) {
            return '+' . substr($digits, 2);
        }

        // 3. Sudah diawali kode negara default tanpa '+' (mis. 6285119922949)
        if (str_starts_with($digits, $defaultCountryCode) && strlen($digits) >= 10) {
            if (str_starts_with($digits, $defaultCountryCode . '0')) {
                $digits = $defaultCountryCode . substr($digits, strlen($defaultCountryCode) + 1);
            }
            return '+' . $digits;
        }

        // 4. Nomor lokal diawali '0' (mis. 085119922949 -> +6285119922949)
        if (str_starts_with($digits, '0')) {
            return '+' . $defaultCountryCode . substr($digits, 1);
        }

        // 5. Nomor tanpa '0' atau kode negara (mis. 85119922949 -> +6285119922949)
        return '+' . $defaultCountryCode . $digits;
    }

    /**
     * Ambil 4 digit terakhir untuk indeks pencarian cepat.
     */
    public static function last4(?string $raw): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $raw) ?? '';
        return strlen($digits) >= 4 ? substr($digits, -4) : null;
    }

    /**
     * Format angka murni tanpa '+' untuk tautan wa.me/<digits> lintas negara.
     */
    public static function toWhatsAppDigits(?string $raw, string $defaultCountryCode = '62'): string
    {
        $e164 = self::normalizeE164($raw, $defaultCountryCode);
        return $e164 ? ltrim($e164, '+') : '';
    }
}
