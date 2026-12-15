import React, { useState } from 'react';

interface FormattedNumberInputProps {
  value: number;
  onChange: (value: number) => void;
  min?: number;
  max?: number;
  placeholder?: string;
  className?: string;
  disabled?: boolean;
  required?: boolean;
  autoFocus?: boolean;
  onBlur?: (e: React.FocusEvent<HTMLInputElement>) => void;
  onKeyDown?: (e: React.KeyboardEvent<HTMLInputElement>) => void;
  'aria-label'?: string;
}

/**
 * Input angka bulat dengan pemisah ribuan (format id-ID, mis. 10.000)
 * saat penulisan maupun tampilan, dengan dukungan `tabular-nums`.
 */
export const FormattedNumberInput: React.FC<FormattedNumberInputProps> = ({
  value,
  onChange,
  min,
  max,
  placeholder = '0',
  className = '',
  disabled = false,
  required = false,
  autoFocus = false,
  onBlur,
  onKeyDown,
  'aria-label': ariaLabel,
}) => {
  const [isFocused, setIsFocused] = useState(false);

  const safeValue = Number.isFinite(value) ? value : 0;
  const displayValue =
    isFocused && safeValue === 0 ? '' : safeValue.toLocaleString('id-ID');

  const handleChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    const digitsOnly = e.target.value.replace(/\D/g, '');
    if (digitsOnly === '') {
      onChange(0);
      return;
    }
    let parsed = Number(digitsOnly);
    if (max !== undefined && parsed > max) {
      parsed = max;
    }
    onChange(parsed);
  };

  const handleBlur = (e: React.FocusEvent<HTMLInputElement>) => {
    setIsFocused(false);
    if (min !== undefined && safeValue < min) {
      onChange(min);
    }
    if (onBlur) {
      onBlur(e);
    }
  };

  return (
    <input
      type="text"
      inputMode="numeric"
      value={displayValue}
      onChange={handleChange}
      onFocus={() => setIsFocused(true)}
      onBlur={handleBlur}
      onKeyDown={onKeyDown}
      placeholder={placeholder}
      disabled={disabled}
      required={required}
      autoFocus={autoFocus}
      aria-label={ariaLabel}
      className={`tabular-nums ${className}`}
    />
  );
};

interface OptionalFormattedNumberInputProps {
  value: number | null;
  onChange: (value: number | null) => void;
  min?: number;
  max?: number;
  placeholder?: string;
  className?: string;
  disabled?: boolean;
  'aria-label'?: string;
}

/**
 * Input angka opsional dengan pemisah ribuan (format id-ID).
 * Ketika dikosongkan mengembalikan `null` (bukan 0) agar field opsional seperti
 * Harga Modal tetap terbedakan dengan tegas dari nilai nol.
 */
export const OptionalFormattedNumberInput: React.FC<OptionalFormattedNumberInputProps> = ({
  value,
  onChange,
  min,
  max,
  placeholder = 'Kosongkan jika belum ada',
  className = '',
  disabled = false,
  'aria-label': ariaLabel,
}) => {
  const displayValue =
    value !== null && Number.isFinite(value) ? value.toLocaleString('id-ID') : '';

  const handleChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    const digitsOnly = e.target.value.replace(/\D/g, '');
    if (digitsOnly === '') {
      onChange(null);
      return;
    }
    let parsed = Number(digitsOnly);
    if (max !== undefined && parsed > max) {
      parsed = max;
    }
    onChange(parsed);
  };

  const handleBlur = () => {
    if (value !== null && min !== undefined && value < min) {
      onChange(min);
    }
  };

  return (
    <input
      type="text"
      inputMode="numeric"
      value={displayValue}
      onChange={handleChange}
      onBlur={handleBlur}
      placeholder={placeholder}
      disabled={disabled}
      aria-label={ariaLabel}
      className={`tabular-nums ${className}`}
    />
  );
};
