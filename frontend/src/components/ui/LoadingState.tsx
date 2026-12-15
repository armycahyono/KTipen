import React from 'react';

interface LoadingStateProps {
  message?: string;
  size?: 'sm' | 'md' | 'lg';
  variant?: 'spinner' | 'skeleton' | 'dots';
  className?: string;
}

export const LoadingState: React.FC<LoadingStateProps> = ({
  message = 'Memuat...',
  size = 'md',
  variant = 'spinner',
  className = '',
}) => {
  const sizeClasses = {
    sm: 'h-4 w-4',
    md: 'h-6 w-6',
    lg: 'h-8 w-8',
  };

  const textClasses = {
    sm: 'text-xs',
    md: 'text-sm',
    lg: 'text-base',
  };

  const renderSpinner = () => (
    <div className="flex flex-col items-center justify-center">
      <svg
        className={`animate-spin ${sizeClasses[size]} text-brand-600`}
        xmlns="http://www.w3.org/2000/svg"
        fill="none"
        viewBox="0 0 24 24"
      >
        <circle
          className="opacity-25"
          cx="12"
          cy="12"
          r="10"
          stroke="currentColor"
          strokeWidth="4"
        ></circle>
        <path
          className="opacity-75"
          fill="currentColor"
          d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"
        ></path>
      </svg>
      {message && (
        <span className={`mt-2 ${textClasses[size]} text-slate-500`}>
          {message}
        </span>
      )}
    </div>
  );

  const renderSkeleton = () => (
    <div className="space-y-4">
      <div className="space-y-2">
        <div className="h-4 bg-slate-200 rounded animate-pulse"></div>
        <div className="h-4 bg-slate-200 rounded animate-pulse w-3/4"></div>
        <div className="h-4 bg-slate-200 rounded animate-pulse w-5/6"></div>
      </div>
      <div className="h-32 bg-slate-200 rounded animate-pulse"></div>
    </div>
  );

  const renderDots = () => (
    <div className="flex items-center justify-center">
      <div className="flex space-x-1">
        <div className={`h-2 w-2 bg-brand-600 rounded-full animate-bounce ${sizeClasses[size]}`} style={{ animationDelay: '0ms' }}></div>
        <div className={`h-2 w-2 bg-brand-600 rounded-full animate-bounce ${sizeClasses[size]}`} style={{ animationDelay: '150ms' }}></div>
        <div className={`h-2 w-2 bg-brand-600 rounded-full animate-bounce ${sizeClasses[size]}`} style={{ animationDelay: '300ms' }}></div>
      </div>
      {message && (
        <span className={`ml-2 ${textClasses[size]} text-slate-500`}>
          {message}
        </span>
      )}
    </div>
  );

  const renderContent = () => {
    switch (variant) {
      case 'skeleton':
        return renderSkeleton();
      case 'dots':
        return renderDots();
      default:
        return renderSpinner();
    }
  };

  return (
    <div className={`flex flex-col items-center justify-center p-8 ${className}`}>
      {renderContent()}
    </div>
  );
};

interface LoadingOverlayProps {
  loading: boolean;
  message?: string;
  children: React.ReactNode;
  variant?: 'spinner' | 'skeleton' | 'dots';
}

export const LoadingOverlay: React.FC<LoadingOverlayProps> = ({
  loading,
  message = 'Memuat...',
  children,
  variant = 'spinner',
}) => {
  if (!loading) return <>{children}</>;

  return (
    <div className="relative">
      <div className="opacity-50 pointer-events-none">
        {children}
      </div>
      <div className="absolute inset-0 bg-white bg-opacity-80 flex items-center justify-center">
        <LoadingState message={message} variant={variant} />
      </div>
    </div>
  );
};
