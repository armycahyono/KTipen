/**
 * Escape karakter HTML berbahaya untuk mencegah Stored XSS saat
 * menyisipkan string dinamis ke template cetak HTML (`document.write`).
 */
export const escapeHtml = (value: unknown): string => {
  if (value === null || value === undefined) return '';
  return String(value)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
};
