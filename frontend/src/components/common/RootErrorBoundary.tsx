import React from 'react';

interface RootErrorBoundaryState {
  hasError: boolean;
  errorMessage: string;
}

export class RootErrorBoundary extends React.Component<
  { children: React.ReactNode },
  RootErrorBoundaryState
> {
  constructor(props: { children: React.ReactNode }) {
    super(props);
    this.state = { hasError: false, errorMessage: '' };
  }

  static getDerivedStateFromError(error: unknown): RootErrorBoundaryState {
    const message = error instanceof Error ? error.message : 'Terjadi kesalahan antarmuka yang tidak terduga.';
    return { hasError: true, errorMessage: message };
  }

  componentDidCatch(error: unknown, info: React.ErrorInfo): void {
    console.error('KTipen RootErrorBoundary caught error:', error, info);
  }

  render() {
    if (this.state.hasError) {
      return (
        <div className="min-h-screen flex items-center justify-center bg-slate-50 px-4 font-sans text-slate-900">
          <div className="max-w-md w-full bg-white border border-slate-200 rounded-2xl shadow-sm p-6 text-center space-y-4">
            <div className="mx-auto w-12 h-12 rounded-2xl bg-teal-50 text-[#0D9488] flex items-center justify-center text-xl font-bold">
              !
            </div>
            <div className="space-y-1.5">
              <h1 className="text-base font-bold text-slate-900">Terjadi Gangguan Tampilan</h1>
              <p className="text-xs text-slate-500 leading-relaxed">
                Aplikasi mengalami kendala tak terduga. Data transaksi Anda tetap aman. Silakan muat ulang halaman.
              </p>
              {this.state.errorMessage && (
                <p className="text-[11px] font-mono text-rose-600 bg-rose-50 border border-rose-100 rounded-lg px-2.5 py-1.5 break-words">
                  {this.state.errorMessage}
                </p>
              )}
            </div>
            <button
              type="button"
              onClick={() => window.location.reload()}
              className="w-full min-h-[44px] px-4 rounded-xl bg-[#0D9488] hover:bg-[#0F766E] text-white text-xs font-bold transition-colors cursor-pointer"
            >
              Muat Ulang Aplikasi
            </button>
          </div>
        </div>
      );
    }

    return this.props.children;
  }
}
