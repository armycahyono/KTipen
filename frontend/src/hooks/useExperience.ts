import { useExperienceStore } from '../stores/useExperienceStore';
import type { ExperienceModeCode } from '../services/api/experienceService';

export function useExperience() {
  const config = useExperienceStore((s) => s.config);
  const isLoading = useExperienceStore((s) => s.isLoading);
  const isUpdating = useExperienceStore((s) => s.isUpdating);
  const error = useExperienceStore((s) => s.error);
  const fetchConfiguration = useExperienceStore((s) => s.fetchConfiguration);
  const updateMode = useExperienceStore((s) => s.updateMode);
  const updatePreferences = useExperienceStore((s) => s.updatePreferences);
  const resetPreferences = useExperienceStore((s) => s.resetPreferences);
  const reset = useExperienceStore((s) => s.reset);
  const hasFeature = useExperienceStore((s) => s.hasFeature);

  const mode: ExperienceModeCode = config?.experience?.mode ?? 'business';

  return {
    config,
    mode,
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
    updatePreferences,
    resetPreferences,
    reset,
  };
}
