# SalamPOS Design System Primitives (`components/ui`)

Direktori ini berisi komponen primitif UI standar **SalamPOS 2.0** yang mematuhi standar aksesibilitas **WCAG 2.2 AA**, palet resmi Teal (`#0F766E` / `#0D9488`), font **Plus Jakarta Sans**, dan angka **tabular-nums**.

---

## 1. Daftar Komponen Primitif

| Komponen | File | Deskripsi |
|---|---|---|
| `Button` | `Button.tsx` | Tombol standar dengan varian `primary`, `secondary`, `success`, `warning`, `error`, `ghost` dan ukuran `sm`, `md`, `lg`, `icon`. |
| `Input` | `Input.tsx` | Input field dengan label terhubung otomatis via `htmlFor`, helper hint, pesan error `aria-invalid`, dan tombol toggle sandi. |
| `Select` | `Select.tsx` | Dropdown select yang kompatibel dengan keyboard dan label standar. |
| `Textarea` | `Textarea.tsx` | Input multi-baris untuk catatan dan deskripsi. |
| `Checkbox` | `Checkbox.tsx` | Kotak centang dengan touch area luas dan indikator fokus keyboard. |
| `Modal` & `ConfirmModal` | `Modal.tsx` | Dialog pop-up dengan tombol Escape, focus trap, dan semantik `role="dialog"`. |
| `ToastProvider` & `useToast` | `Toast.tsx` | Sistem notifikasi modern menggantikan `alert()`. |
| `PageHeader` | `PageHeader.tsx` | Header konsisten dengan judul tunggal, breadcrumb, deskripsi, dan tombol aksi utama. |
| `Tabs` | `Tabs.tsx` | Navigasi tab dengan varian `pill` atau `underline` dan semantik `role="tablist"`. |
| `Card` | `Card.tsx` | Wadah kartu dengan elevasi shadow halus (maksimum radius 16px). |
| `Badge` & `StatusBadge` | `Badge.tsx` | Tag status semantik (Aktif, Nonaktif, Selesai, Menunggu). |
| `Table` | `Table.tsx` | Tabel data dengan wrapper overflow horizontal dan baris hover. |
| `EmptyState` / `ErrorState` | `EmptyState.tsx`, `ErrorState.tsx` | Tampilan status kosong dan error yang jujur dengan aksi pemulihan/retry. |

---

## 2. Cara Penggunaan Contoh

```tsx
import { Button, Input, Modal, useToast, PageHeader } from '@/components/ui';

export const MyScreen = () => {
  const toast = useToast();

  const handleSave = () => {
    toast.success('Data transaksi berhasil disimpan!');
  };

  return (
    <div>
      <PageHeader
        title="Manajemen Inventori"
        description="Kelola stok fisik dan kartu mutasi FIFO"
        actions={<Button onClick={handleSave}>Simpan Data</Button>}
      />
      <Input label="Nama Produk" placeholder="Masukkan nama..." />
    </div>
  );
};
```
