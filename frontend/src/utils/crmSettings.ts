export type RecipientMode = 'off' | 'optional' | 'required';

export interface CrmTierSetting {
  name: string;
  discountPercent: number;
  pointMultiplier: number;
  minPoints?: number;
}

export interface CrmSettings {
  earnPerAmount: number;
  pointValue: number;
  minRedeemPoints: number;
  showPointsOnReceipt: boolean;
  defaultPaymentTerms: number;
  defaultCreditLimit: number;
  minTempoTransaction: number;
  maxUnpaidInvoices: number;
  overdueGraceDays: number;
  blockOverdueCredit: boolean;
  resellerOnlyTempo: boolean;
  requirePhoneForMember: boolean;
  restrictResellerAndCreditToAdmin: boolean;
  maxMemberTransactionsPerDay: number;
  recipientMode?: RecipientMode;
  tiers: CrmTierSetting[];
}

export const DEFAULT_CRM_SETTINGS: CrmSettings = {
  earnPerAmount: 10000,
  pointValue: 100,
  minRedeemPoints: 10,
  showPointsOnReceipt: true,
  defaultPaymentTerms: 14,
  defaultCreditLimit: 5000000,
  minTempoTransaction: 0,
  maxUnpaidInvoices: 5,
  overdueGraceDays: 0,
  blockOverdueCredit: true,
  resellerOnlyTempo: true,
  requirePhoneForMember: true,
  restrictResellerAndCreditToAdmin: true,
  maxMemberTransactionsPerDay: 5,
  recipientMode: 'optional',
  tiers: [
    { name: 'Reguler', discountPercent: 0, pointMultiplier: 1, minPoints: 0 },
    { name: 'Silver', discountPercent: 2, pointMultiplier: 1.5, minPoints: 100 },
    { name: 'Gold', discountPercent: 5, pointMultiplier: 2, minPoints: 500 },
    { name: 'Reseller', discountPercent: 8, pointMultiplier: 1, minPoints: 0 },
  ],
};

export function loadCrmSettings(): CrmSettings {
  try {
    const raw = typeof window !== 'undefined' ? localStorage.getItem('salampos_crm_settings') : null;
    if (!raw) return DEFAULT_CRM_SETTINGS;
    return { ...DEFAULT_CRM_SETTINGS, ...JSON.parse(raw) };
  } catch {
    return DEFAULT_CRM_SETTINGS;
  }
}

export function getEffectiveRecipientMode(): RecipientMode {
  const settings = loadCrmSettings();
  if (settings.recipientMode === 'off' || settings.recipientMode === 'optional' || settings.recipientMode === 'required') {
    return settings.recipientMode;
  }
  if (typeof window !== 'undefined' && localStorage.getItem('salampos_enable_recipients') === 'false') {
    return 'off';
  }
  return 'optional';
}

export function getTierConfig(tierName?: string): CrmTierSetting {
  const settings = loadCrmSettings();
  const normalized = (tierName || 'Reguler').trim().toLowerCase();

  const exact = settings.tiers.find((t) => t.name.toLowerCase() === normalized);
  if (exact) return exact;

  if (normalized.includes('reseller') || normalized.includes('grosir') || normalized.includes('business')) {
    const reseller = settings.tiers.find((t) => t.name.toLowerCase() === 'reseller');
    if (reseller) return reseller;
  }

  return (
    settings.tiers.find((t) => t.name.toLowerCase() === 'reguler') || {
      name: 'Reguler',
      discountPercent: 0,
      pointMultiplier: 1,
    }
  );
}

export function calculatePointsEarned(grandTotal: number, tierName?: string): number {
  const settings = loadCrmSettings();
  const tier = getTierConfig(tierName);
  const earnUnit = settings.earnPerAmount > 0 ? settings.earnPerAmount : 10000;
  const basePoints = Math.floor(Math.max(0, grandTotal) / earnUnit);
  return Math.floor(basePoints * (tier.pointMultiplier || 1));
}

/**
 * Menentukan tier efektif pelanggan:
 * - Reseller / business -> 'Reseller'
 * - Individu -> menggunakan tier manual (jika Silver/Gold) atau naik otomatis sesuai minPoints
 */
export function resolveEffectiveTierName(
  explicitTier: string | undefined,
  points: number,
  customerType?: string
): string {
  if (customerType === 'business' || (explicitTier || '').toLowerCase() === 'reseller') {
    return 'Reseller';
  }

  const settings = loadCrmSettings();
  const silverMin = Number(settings.tiers.find((t) => t.name === 'Silver')?.minPoints ?? 100);
  const goldMin = Number(settings.tiers.find((t) => t.name === 'Gold')?.minPoints ?? 500);

  if (explicitTier === 'Gold' || (goldMin > 0 && points >= goldMin)) {
    return 'Gold';
  }
  if (explicitTier === 'Silver' || (silverMin > 0 && points >= silverMin)) {
    return 'Silver';
  }

  return explicitTier || 'Reguler';
}
