import { create } from 'zustand';
import type {
  ExperienceConfiguration,
  ExperienceModeCode,
  UpdateUserPreferencesPayload,
  UserPreferences,
} from '../services/api/experienceService';
import { usePosStore } from './usePosStore';

const PREFS_STORAGE_KEY = 'ktipen_ui_preferences_v1';

const DEFAULT_PREFS = {
  theme: 'light',
  font_scale: 'base',
  ui_density: 'comfortable',
  sidebar_collapsed: false,
  show_product_photos: true,
  catalog_view_mode: 'card',
  effective_default_tab: 'pos',
  effective_favorite_menus: [],
  effective_menu_order: [],
} as unknown as UserPreferences;

function loadLocalPrefs(): UserPreferences {
  if (typeof window === 'undefined') return { ...DEFAULT_PREFS };
  try {
    const raw = window.localStorage.getItem(PREFS_STORAGE_KEY);
    if (!raw) return { ...DEFAULT_PREFS };
    return { ...DEFAULT_PREFS, ...JSON.parse(raw) };
  } catch {
    return { ...DEFAULT_PREFS };
  }
}

function saveLocalPrefs(prefs: UserPreferences): void {
  if (typeof window === 'undefined') return;
  try {
    window.localStorage.setItem(PREFS_STORAGE_KEY, JSON.stringify(prefs));
  } catch {
    // Abaikan error kuota penyimpanan
  }
}

function buildLocalConfig(prefs: UserPreferences): ExperienceConfiguration {
  return {
    mode: 'business',
    mode_label: 'KTipen',
    mode_description: 'Konfigurasi antarmuka operasional KTipen',
    navigation: [],
    hidden_by_mode: [],
    mobile_primary_tabs: ['dashboard', 'catalog', 'reports'],
    features: {},
    user_preferences: prefs,
    tenant: { id: 0, name: 'KTipen Store' },
  } as unknown as ExperienceConfiguration;
}

function applyUserPreferencesToDom(prefs?: UserPreferences | null): void {
  if (typeof document === 'undefined') return;
  const theme = prefs?.theme ?? 'light';
  const fontScale = prefs?.font_scale ?? 'base';
  const density = prefs?.ui_density ?? 'comfortable';

  if (theme === 'dark') {
    document.documentElement.classList.add('dark');
  } else {
    document.documentElement.classList.remove('dark');
  }

  if (fontScale === 'sm') {
    document.documentElement.style.fontSize = '14px';
  } else if (fontScale === 'lg') {
    document.documentElement.style.fontSize = '18px';
  } else {
    document.documentElement.style.fontSize = '16px';
  }

  document.documentElement.dataset.density = density;

  if (prefs) {
    const posState = usePosStore.getState();
    if (typeof prefs.show_product_photos === 'boolean' && posState.showProductPhotos !== prefs.show_product_photos) {
      posState.setShowProductPhotos(prefs.show_product_photos);
    }
    if (prefs.catalog_view_mode && posState.catalogViewMode !== prefs.catalog_view_mode) {
      posState.setCatalogViewMode(prefs.catalog_view_mode);
    }
  }
}

interface ExperienceState {
  config: ExperienceConfiguration | null;
  isLoading: boolean;
  isUpdating: boolean;
  error: string | null;
  fetchConfiguration: () => Promise<ExperienceConfiguration | null>;
  resyncOnFeatureDenied: () => Promise<ExperienceConfiguration | null>;
  updateMode: (mode: ExperienceModeCode) => Promise<ExperienceConfiguration>;
  updatePreferences: (payload: UpdateUserPreferencesPayload) => Promise<ExperienceConfiguration>;
  resetPreferences: () => Promise<ExperienceConfiguration>;
  hasFeature: (featureKey: string) => boolean;
  reset: () => void;
}

export const useExperienceStore = create<ExperienceState>((set, get) => ({
  config: null,
  isLoading: false,
  isUpdating: false,
  error: null,

  fetchConfiguration: async () => {
    const prefs = loadLocalPrefs();
    applyUserPreferencesToDom(prefs);
    const cfg = buildLocalConfig(prefs);
    set({ config: cfg, isLoading: false, error: null });
    return cfg;
  },

  resyncOnFeatureDenied: async () => {
    return get().config;
  },

  updateMode: async (_mode: ExperienceModeCode) => {
    const cfg = get().config ?? buildLocalConfig(loadLocalPrefs());
    set({ config: cfg, isUpdating: false, error: null });
    return cfg;
  },

  updatePreferences: async (payload: UpdateUserPreferencesPayload) => {
    const current = get().config?.user_preferences ?? loadLocalPrefs();
    const nextPrefs: UserPreferences = { ...current, ...payload };
    saveLocalPrefs(nextPrefs);
    applyUserPreferencesToDom(nextPrefs);
    const cfg = buildLocalConfig(nextPrefs);
    set({ config: cfg, isUpdating: false, error: null });
    return cfg;
  },

  resetPreferences: async () => {
    const nextPrefs = { ...DEFAULT_PREFS };
    saveLocalPrefs(nextPrefs);
    applyUserPreferencesToDom(nextPrefs);
    const cfg = buildLocalConfig(nextPrefs);
    set({ config: cfg, isUpdating: false, error: null });
    return cfg;
  },

  hasFeature: () => true,

  reset: () => {
    set({ config: null, isLoading: false, isUpdating: false, error: null });
  },
}));
