import { useEffect, useState } from 'react';

export type DeviceMode = 'mobile' | 'tablet' | 'desktop';
export type ViewportOrientation = 'portrait' | 'landscape';

export interface DeviceModeState {
  deviceMode: DeviceMode;
  isMobile: boolean;
  isTablet: boolean;
  isDesktop: boolean;
  orientation: ViewportOrientation;
  viewportWidth: number;
  isTouchPrimary: boolean;
}

const MOBILE_MAX_WIDTH = 767;
const TABLET_MAX_WIDTH = 1023;

function resolveDeviceMode(width: number): DeviceMode {
  if (width <= MOBILE_MAX_WIDTH) return 'mobile';
  if (width <= TABLET_MAX_WIDTH) return 'tablet';
  return 'desktop';
}

function readViewportState(): DeviceModeState {
  if (typeof window === 'undefined') {
    return {
      deviceMode: 'desktop',
      isMobile: false,
      isTablet: false,
      isDesktop: true,
      orientation: 'landscape',
      viewportWidth: 1280,
      isTouchPrimary: false,
    };
  }

  const width = window.innerWidth;
  const height = window.innerHeight;
  const deviceMode = resolveDeviceMode(width);
  const orientation: ViewportOrientation = width >= height ? 'landscape' : 'portrait';
  const isTouchPrimary =
    typeof window.matchMedia === 'function'
      ? window.matchMedia('(pointer: coarse)').matches
      : false;

  return {
    deviceMode,
    isMobile: deviceMode === 'mobile',
    isTablet: deviceMode === 'tablet',
    isDesktop: deviceMode === 'desktop',
    orientation,
    viewportWidth: width,
    isTouchPrimary,
  };
}

/**
 * Hook terpusat untuk mendeteksi mode perangkat (mobile / tablet / desktop)
 * dan orientasi layar agar lapisan presentasi dapat beradaptasi secara native.
 */
export function useDeviceMode(): DeviceModeState {
  const [state, setState] = useState<DeviceModeState>(() => readViewportState());

  useEffect(() => {
    const update = () => {
      setState((prev) => {
        const next = readViewportState();
        if (
          prev.deviceMode === next.deviceMode &&
          prev.orientation === next.orientation &&
          prev.viewportWidth === next.viewportWidth &&
          prev.isTouchPrimary === next.isTouchPrimary
        ) {
          return prev;
        }
        return next;
      });
    };

    window.addEventListener('resize', update, { passive: true });
    window.addEventListener('orientationchange', update, { passive: true });
    return () => {
      window.removeEventListener('resize', update);
      window.removeEventListener('orientationchange', update);
    };
  }, []);

  return state;
}
