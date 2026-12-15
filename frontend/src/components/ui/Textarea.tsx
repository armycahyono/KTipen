import React from 'react';

interface TextareaProps extends React.TextareaHTMLAttributes<HTMLTextAreaElement> {
  label?: string;
  hint?: string;
  error?: string;
  required?: boolean;
}

export const Textarea: React.FC<TextareaProps> = ({
  label,
  hint,
  error,
  required = false,
  className = '',
  id,
  rows = 3,
  value,
  ...props
}) => {
  const textareaId = id || `textarea-${Math.random().toString(36).substring(2, 9)}`;
  const hasError = !!error;

  return (
    <div className="w-full">
      {label && (
        <label htmlFor={textareaId} className="input-label">
          {label}
          {required && <span className="text-rose-600 ml-1">*</span>}
        </label>
      )}

      <textarea
        id={textareaId}
        rows={rows}
        value={value}
        className={`input resize-y min-h-[80px] ${hasError ? 'input-error' : ''} ${className}`}
        aria-invalid={hasError}
        aria-describedby={hint ? `${textareaId}-hint` : undefined}
        {...props}
      />

      {hint && !hasError && (
        <div id={`${textareaId}-hint`} className="input-hint">
          {hint}
        </div>
      )}

      {hasError && (
        <div className="input-error-text">
          {error}
        </div>
      )}
    </div>
  );
};
