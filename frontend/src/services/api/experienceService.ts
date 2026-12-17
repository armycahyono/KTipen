import { apiClient } from './apiClient';
import type { BusinessTab } from '../../App';

export type ExperienceModeCode = 'simple' | 'business' | 'professional';
export type BusinessTypeCode = 'retail' | 'fnb' | 'fashion' | 'services';

export interface BusinessTypeProfile {
  code: BusinessTypeCode;
  name: string;
  tagline: string;
  description?: string;
  examples?: string[];
  characteristics?: string[];
  recommended_defaults?: {
    default_product_type?: 'goods' | 'service';
  };
}

export interface OperationalSettings {
  enable_table_management: boolean;
  enable_dine_in_takeaway: boolean;
  enable_kitchen_orders: boolean;
  enable_multi_unit: boolean;
  recipient_mode: 'off' | 'optional' | 'required';
  allow_negative_stock: boolean;
  enable_fnb_mode?: boolean;
}

export interface ExperienceNavItem {
  id: BusinessTab;
  code: string;
  group: string;
  group_label: string;
  label: string;
  short_label: string;
  description: string;
  route: string;
  icon: string;
  sort_order: number;
  visible: boolean;
  required_entitlement: string | null;
}

export interface ExperienceModeSummary {
  code: ExperienceModeCode;
  name: string;
  tagline: string;
  description: string;
  highlights: string[];
  is_unlocked?: boolean;
  required_plan?: string;
}

export interface ExperienceDashboardConfig {
  layout: ExperienceModeCode;
  title: string;
  subtitle: string;
  widgets: string[];
}

export interface ExperienceWorkflowConfig {
  quick_product_add?: boolean;
  direct_stock_adjust?: boolean;
  require_po_for_restock?: boolean;
  show_advanced_accounting?: boolean;
  show_multi_warehouse?: boolean;
}

export interface UserPreferences {
  favorite_menus: string[];
  effective_favorite_menus: string[];
  menu_order: string[];
  effective_menu_order: string[];
  hidden_dashboard_widgets: string[];
  dashboard_widget_order: string[];
  effective_dashboard_widgets: string[];
  theme: 'light' | 'dark';
  font_scale: 'sm' | 'base' | 'lg';
  ui_density: 'comfortable' | 'compact';
  default_tab: string | null;
  effective_default_tab: string | null;
  show_product_photos: boolean;
  catalog_view_mode: 'card' | 'list';
  sidebar_collapsed: boolean;
}

export interface ExperienceConfiguration {
  tenant: {
    id: number;
    name: string;
    slug?: string | null;
    business_type?: BusinessTypeCode;
  };
  business_type?: BusinessTypeCode;
  business_profile?: BusinessTypeProfile;
  available_business_types?: BusinessTypeProfile[];
  operational_settings?: OperationalSettings;
  experience: {
    mode: ExperienceModeCode;
    name: string;
    tagline: string;
    description: string;
    is_default: boolean;
    version: number;
    ui: {
      navigation_style?: string;
      dashboard_type?: string;
      form_complexity?: string;
      terminology?: string;
    };
  };
  available_modes: ExperienceModeSummary[];
  navigation: ExperienceNavItem[];
  hidden_by_mode: BusinessTab[];
  mobile_primary_tabs: BusinessTab[];
  dashboard: ExperienceDashboardConfig;
  reports?: string[];
  workflows: ExperienceWorkflowConfig;
  entitlements: {
    lifecycle_state: string;
    modules: Record<string, boolean>;
    effective_features?: string[];
    features?: Record<
      string,
      {
        feature_key: string;
        is_enabled: boolean;
        feature_type: string;
        source: string[];
      }
    >;
    plan?: {
      code?: string;
      name?: string;
    } | null;
  };
  permissions: {
    effective_role: string;
    can_manage_experience: boolean;
  };
  user_preferences?: UserPreferences;
}

export type UpdateUserPreferencesPayload = Partial<
  Pick<
    UserPreferences,
    | 'favorite_menus'
    | 'menu_order'
    | 'hidden_dashboard_widgets'
    | 'dashboard_widget_order'
    | 'theme'
    | 'font_scale'
    | 'ui_density'
    | 'default_tab'
    | 'show_product_photos'
    | 'catalog_view_mode'
    | 'sidebar_collapsed'
  >
>;

export const experienceService = {
  async getConfiguration(): Promise<ExperienceConfiguration> {
    const res: any = await apiClient.get('/experience/configuration');
    return res?.data as ExperienceConfiguration;
  },

  async updateMode(mode: ExperienceModeCode): Promise<ExperienceConfiguration> {
    const res: any = await apiClient.put('/experience/settings', {
      experience_mode: mode,
    });
    return res?.data as ExperienceConfiguration;
  },

  async updateBusinessType(businessType: BusinessTypeCode): Promise<ExperienceConfiguration> {
    const res: any = await apiClient.put('/experience/settings', {
      business_type: businessType,
    });
    return res?.data as ExperienceConfiguration;
  },

  async updatePreferences(payload: UpdateUserPreferencesPayload): Promise<ExperienceConfiguration> {
    const res: any = await apiClient.put('/experience/preferences', payload);
    return res?.data as ExperienceConfiguration;
  },

  async resetPreferences(): Promise<ExperienceConfiguration> {
    const res: any = await apiClient.delete('/experience/preferences');
    return res?.data as ExperienceConfiguration;
  },
};
