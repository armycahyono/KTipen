import type { PublicStoreProduct } from '../services/api/omnichannelService';
import type { StorefrontCartItem } from '../features/omnichannel/templates/types';

export interface CartReconciliationResult {
  items: StorefrontCartItem[];
  notices: string[];
  changed: boolean;
}

/**
 * Rekonsiliasikan item keranjang (dari localStorage) terhadap katalog produk terbaru dari server.
 * - Memperbarui harga, nama, dan stock_available berdasarkan product_variant_id.
 * - Menghapus item yang sudah tidak aktif / tidak tersedia / stok 0 tanpa mengosongkan item lain.
 * - Menyesuaikan kuantitas jika melebihi stock_available terbaru.
 */
export function reconcileStorefrontCart(
  cart: StorefrontCartItem[],
  latestProducts: PublicStoreProduct[]
): CartReconciliationResult {
  if (!Array.isArray(cart) || cart.length === 0) {
    return { items: [], notices: [], changed: false };
  }

  const productMap = new Map<number, PublicStoreProduct>();
  for (const p of latestProducts) {
    productMap.set(Number(p.product_variant_id), p);
  }

  const reconciled: StorefrontCartItem[] = [];
  const notices: string[] = [];
  let changed = false;

  for (const entry of cart) {
    const variantId = Number(entry?.product?.product_variant_id);
    if (!variantId || !entry || typeof entry.quantity !== 'number' || entry.quantity <= 0) {
      changed = true;
      continue;
    }

    const latest = productMap.get(variantId);
    const label = entry.product.variant_name
      ? `${entry.product.product_name} (${entry.product.variant_name})`
      : entry.product.product_name;

    if (!latest || Number(latest.stock_available) <= 0 || Number(latest.price) <= 0) {
      changed = true;
      notices.push(`${label} dikeluarkan dari keranjang karena sudah tidak tersedia, belum memiliki harga, atau stok habis.`);
      continue;
    }

    const availableStock = Number(latest.stock_available);
    let nextQty = Math.floor(entry.quantity);
    if (nextQty <= 0) nextQty = 1;

    if (nextQty > availableStock) {
      nextQty = availableStock;
      changed = true;
      notices.push(`Jumlah ${label} disesuaikan menjadi ${availableStock} sesuai sisa stok terbaru.`);
    }

    if (Number(latest.price) !== Number(entry.product.price)) {
      changed = true;
      notices.push(
        `Harga ${label} diperbarui menjadi Rp ${Number(latest.price).toLocaleString('id-ID')}.`
      );
    } else if (
      Number(latest.stock_available) !== Number(entry.product.stock_available) ||
      latest.product_name !== entry.product.product_name ||
      latest.variant_name !== entry.product.variant_name
    ) {
      changed = true;
    }

    reconciled.push({
      product: latest,
      quantity: nextQty,
    });
  }

  return { items: reconciled, notices, changed };
}
