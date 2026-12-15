import React from 'react';
import { Check } from 'lucide-react';

interface CheckboxProps extends Omit<React.InputHTMLAttributes<HTMLInputElement>, 'type'> {
  label: React.ReactNode;
  description?: string;
}

export const Checkbox: React.FC<CheckboxProps> = ({
  label,
  description,
  id,
  className = '',
  checked,
  onChange,
  disabled,
  ...props
}) => {
  const checkboxId = id || `checkbox-${Math.random().toString(36).substring(2, 9)}`;

  return (
    <label
      htmlFor={checkboxId}
      className={`flex items-start gap-3 cursor-pointer select-none ${
        disabled ? 'opacity-50 cursor-not-allowed' : ''
      } ${className}`}
    >
      <div className="relative flex items-center justify-center shrink-0 mt-0.5">
        <input
          id={checkboxId}
          type="checkbox"
          checked={checked}
          onChange={onChange}
          disabled={disabled}
          className="peer sr-only"
          {...props}
        />
        <div className="w-5 h-5 rounded-lg border-2 border-slate-300 bg-white transition-all peer-checked:bg-[#0F766E] peer-checked:border-[#0F766E] peer-focus-visible:ring-2 peer-focus-visible:ring-[#0F766E] peer-focus-visible:ring-offset-2" />
        <Check className="w-3.5 h-3.5 text-white absolute opacity-0 transition-opacity peer-checked:opacity-100 pointer-events-none stroke-[3]" />
      </div>

      <div className="flex flex-col">
        <span className="text-sm font-bold text-slate-800">{label}</span>
        {description && <span className="text-xs text-slate-500 mt-0.5">{description}</span>}
      </div>
    </label>
  );
};
