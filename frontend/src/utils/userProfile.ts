import { apiClient } from '../services/api/apiClient';
import { getUserStorageKey } from './ecosystem';

export function updateCachedCurrentUser(patch: Record<string, any>): any {
  try {
    const key = getUserStorageKey();
    const raw = localStorage.getItem(key);
    const prev = raw ? JSON.parse(raw) : {};
    const merged = { ...prev, ...patch };
    localStorage.setItem(key, JSON.stringify(merged));
    window.dispatchEvent(new CustomEvent('salampos:user-updated', { detail: merged }));
    return merged;
  } catch {
    return null;
  }
}

export async function uploadMyProfileAvatar(file: File): Promise<string | null> {
  const formData = new FormData();
  formData.append('avatar', file);
  const res: any = await apiClient.post('/auth/me/avatar', formData, {
    headers: { 'Content-Type': 'multipart/form-data' },
  });
  const data = res?.data?.data || res?.data || {};
  const avatarUrl: string | null = data.avatar_url || data.user?.avatar_url || null;
  if (avatarUrl) {
    updateCachedCurrentUser({ avatar_url: avatarUrl });
  }
  return avatarUrl;
}

export async function uploadEmployeeProfileAvatar(
  employeeId: number,
  file: File
): Promise<string | null> {
  const formData = new FormData();
  formData.append('avatar', file);
  const res: any = await apiClient.post(`/saas/store-settings/employees/${employeeId}/avatar`, formData, {
    headers: { 'Content-Type': 'multipart/form-data' },
  });
  const data = res?.data?.data || res?.data || {};
  const avatarUrl: string | null = data.avatar_url || null;
  if (avatarUrl) {
    try {
      const raw = localStorage.getItem(getUserStorageKey());
      const me = raw ? JSON.parse(raw) : null;
      if (me && Number(me.id) === Number(employeeId)) {
        updateCachedCurrentUser({ avatar_url: avatarUrl });
      }
    } catch {
      // ignore
    }
  }
  return avatarUrl;
}
