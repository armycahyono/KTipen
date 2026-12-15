/**
 * Normalisasi nomor telepon ke format internasional E.164 (contoh: +6285119922949, +60123456789).
 * Mendukung copy-paste dari WhatsApp (+62 851-1992-2949), awalan 00, lokal 08..., maupun kode negara lain.
 */
export function normalizePhoneE164(raw: string, defaultCountryCode = '62'): string {
  const trimmed = (raw || '').trim();
  if (!trimmed || trimmed === '-') return '';

  const hasPlus = trimmed.startsWith('+');
  let digits = trimmed.replace(/\D/g, '');
  if (!digits) return '';

  // 1. Sudah diawali '+' (pertahankan kode negara apapun, mis. +62, +60, +65, +1)
  if (hasPlus) {
    if (digits.startsWith(`${defaultCountryCode}0`)) {
      digits = defaultCountryCode + digits.slice(defaultCountryCode.length + 1);
    }
    return `+${digits}`;
  }

  // 2. Prefix internasional IDD '00' (mis. 0060123456789 -> +60123456789)
  if (digits.startsWith('00') && digits.length > 4) {
    return `+${digits.slice(2)}`;
  }

  // 3. Sudah diawali kode negara default tanpa '+' (mis. 6285119922949)
  if (digits.startsWith(defaultCountryCode) && digits.length >= 10) {
    if (digits.startsWith(`${defaultCountryCode}0`)) {
      digits = defaultCountryCode + digits.slice(defaultCountryCode.length + 1);
    }
    return `+${digits}`;
  }

  // 4. Nomor lokal diawali '0' (mis. 085119922949 -> +6285119922949)
  if (digits.startsWith('0')) {
    return `+${defaultCountryCode}${digits.slice(1)}`;
  }

  // 5. Nomor tanpa '0' atau kode negara (mis. 85119922949 -> +6285119922949)
  return `+${defaultCountryCode}${digits}`;
}

/**
 * Mengubah nomor ke digit murni untuk tautan wa.me/<digits> lintas negara.
 */
export function toWaDigits(raw: string, defaultCountryCode = '62'): string {
  const e164 = normalizePhoneE164(raw, defaultCountryCode);
  return e164.replace(/^\+/, '');
}

/**
 * Mencocokkan query pencarian nomor telepon (0851..., +62 851..., 62851..., atau 4 digit akhir)
 * terhadap nomor tersimpan.
 */
export function matchesPhoneQuery(storedPhone: string | undefined, query: string): boolean {
  if (!storedPhone || storedPhone === '-') return false;
  const queryDigits = query.replace(/\D/g, '');
  if (!queryDigits) return false;

  const storedDigits = storedPhone.replace(/\D/g, '');
  if (storedDigits.includes(queryDigits)) return true;

  const normalizedQueryDigits = normalizePhoneE164(query).replace(/\D/g, '');
  if (normalizedQueryDigits && storedDigits.includes(normalizedQueryDigits)) return true;

  return false;
}
