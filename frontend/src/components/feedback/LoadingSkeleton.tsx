import React from 'react';

interface LoadingSkeletonProps {
  type?: 'card' | 'table' | 'list' | 'kpi';
  count?: number;
}

export const LoadingSkeleton: React.FC<LoadingSkeletonProps> = ({ type = 'card', count = 3 }) => {
  if (type === 'kpi') {
    return (
      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 animate-pulse">
        {Array.from({ length: 4 }).map((_, i) => (
          <div key={i} className="bg-white p-5 rounded-3xl border border-slate-200/80 shadow-xs space-y-3">
            <div className="flex justify-between items-center">
              <div className="h-3 w-24 bg-slate-200 rounded-md" />
              <div className="w-10 h-10 rounded-2xl bg-slate-100" />
            </div>
            <div className="h-6 w-32 bg-slate-200 rounded-lg" />
            <div className="h-3 w-20 bg-slate-100 rounded-md" />
          </div>
        ))}
      </div>
    );
  }

  if (type === 'table') {
    return (
      <div className="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden animate-pulse">
        <div className="p-4 border-b border-slate-100 flex justify-between">
          <div className="h-4 w-36 bg-slate-200 rounded-md" />
          <div className="h-4 w-20 bg-slate-200 rounded-md" />
        </div>
        <div className="divide-y divide-slate-100 p-2">
          {Array.from({ length: count }).map((_, i) => (
            <div key={i} className="py-3.5 px-3 flex items-center justify-between space-x-4">
              <div className="flex items-center space-x-3 flex-1">
                <div className="w-8 h-8 rounded-xl bg-slate-100" />
                <div className="space-y-1.5 flex-1 max-w-xs">
                  <div className="h-3.5 w-3/4 bg-slate-200 rounded-md" />
                  <div className="h-2.5 w-1/2 bg-slate-100 rounded-md" />
                </div>
              </div>
              <div className="h-3 w-20 bg-slate-200 rounded-md" />
              <div className="h-3 w-16 bg-slate-100 rounded-md" />
            </div>
          ))}
        </div>
      </div>
    );
  }

  if (type === 'list') {
    return (
      <div className="space-y-2.5 animate-pulse">
        {Array.from({ length: count }).map((_, i) => (
          <div key={i} className="p-4 bg-white rounded-2xl border border-slate-200 shadow-xs flex items-center justify-between">
            <div className="space-y-2 flex-1">
              <div className="h-3.5 w-1/3 bg-slate-200 rounded-md" />
              <div className="h-2.5 w-1/4 bg-slate-100 rounded-md" />
            </div>
            <div className="h-6 w-16 bg-slate-100 rounded-xl" />
          </div>
        ))}
      </div>
    );
  }

  // Default: Grid Cards
  return (
    <div className="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-4 gap-3 sm:gap-4 animate-pulse">
      {Array.from({ length: count || 4 }).map((_, i) => (
        <div key={i} className="bg-white border border-slate-200/80 rounded-2xl p-4 flex flex-col justify-between space-y-3">
          <div className="w-full h-24 bg-slate-100 rounded-xl" />
          <div className="space-y-1.5">
            <div className="h-3 w-16 bg-slate-200 rounded-md" />
            <div className="h-4 w-3/4 bg-slate-200 rounded-md" />
            <div className="h-2.5 w-1/2 bg-slate-100 rounded-md" />
          </div>
          <div className="pt-2 border-t border-slate-100 flex justify-between items-center">
            <div className="h-4 w-20 bg-slate-200 rounded-md" />
            <div className="w-7 h-7 rounded-lg bg-slate-100" />
          </div>
        </div>
      ))}
    </div>
  );
};
