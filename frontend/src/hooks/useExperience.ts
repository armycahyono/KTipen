import { useExperienceStore } from '../stores/useExperienceStore';
import type { BusinessTypeCode, ExperienceModeCode } from '../services/api/experienceService';

export function useExperience() {
  const config = useExperienceStore((s) => s.config);
  const isLoading = useExperienceStore((s) => s.isLoading);
  const isUpdating = useExperienceStore((s) => s.isUpdating);
  const error = useExperienceStore((s) => s.error);
  const fetchConfiguration = useExperienceStore((s) => s.fetchConfiguration);
  const updateMode = useExperienceStore((s) => s.updateMode);
  const updateBusinessType = useExperienceStore((s) => s.updateBusinessType);
  const updatePreferences = useExperienceStore((s) => s.updatePreferences);
  const resetPreferences = useExperienceStore((s) => s.resetPreferences);
  const reset = useExperienceStore((s) => s.reset);
  const hasFeature = useExperienceStore((s) => s.hasFeature);

  const mode: ExperienceModeCode = config?.experience?.mode ?? 'business';
  const businessType: BusinessTypeCode = config?.business_type ?? config?.tenant?.business_type ?? 'retail';

  return {
    config,
    mode,
    businessType,
    businessProfile: config?.business_profile ?? null,
    availableBusinessTypes: config?.available_business_types ?? [],
    operationalSettings: config?.operational_settings ?? null,
    navigation: config?.navigation ?? [],
    hiddenByMode: config?.hidden_by_mode ?? [],
    dashboard: config?.dashboard ?? null,
    reports: config?.reports ?? [],
    workflows: config?.workflows ?? {},
    entitlements: config?.entitlements ?? null,
    availableModes: config?.available_modes ?? [],
    canManageExperience: config?.permissions?.can_manage_experience ?? false,
    userPreferences: config?.user_preferences ?? null,
    isLoading,
    isUpdating,
    error,
    refresh: fetchConfiguration,
    hasFeature,
    updateMode,
    updateBusinessType,
    updatePreferences,
    resetPreferences,
    reset,
  };
}
