<?php

namespace App\Modules\Reporting\Application\Services;

use App\Core\Support\CsvSpreadsheetHelper;
use App\Modules\Inventory\Domain\Models\InventoryTransactionItem;
use App\Modules\Reporting\Domain\Models\AnalyticsDailySales;
use App\Modules\Reporting\Domain\Models\ReportExport;
use App\Modules\Sales\Domain\Models\CashMovement;
use App\Modules\Sales\Domain\Models\Sale;
use App\Modules\Sales\Domain\Models\SaleItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportStreamingExporterService
{
    /**
     * Mengalirkan data laporan ke browser via StreamedResponse (Memory-Safe Chunking Generator)
     */
    public function streamExport(
        int $tenantId,
        string $reportType,
        array $filters = [],
        ?int $userId = null
    ): StreamedResponse {
        $exportNumber = 'EXP-' . date('Ymd') . '-' . strtoupper(Str::random(6));
        $timestamp = date('Ymd_His');
        $filename = "SalamPOS_{$reportType}_{$timestamp}.csv";

        // Catat metadata ekspor di tabel report_exports
        $exportRecord = ReportExport::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'user_id' => $userId ?? 1,
            'export_number' => $exportNumber,
            'format' => 'csv',
            'status' => 'completed',
            'file_path' => $filename,
            'file_size_bytes' => 0,
            'expires_at' => now()->addDays(7),
        ]);

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        return response()->streamDownload(function () use ($tenantId, $reportType, $filters) {
            $handle = fopen('php://output', 'w');

            // 1. Tulis UTF-8 Byte Order Mark (BOM) agar Microsoft Excel membuka tanpa mojibake
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));

            // 2. Tentukan Header & Eksekusi Generator sesuai tipe laporan
            switch ($reportType) {
                case 'sales_items':
                    $this->streamSalesItems($handle, $tenantId, $filters);
                    break;

                case 'inventory_movements':
                    $this->streamInventoryMovements($handle, $tenantId, $filters);
                    break;

                case 'executive_summary':
                    $this->streamExecutiveSummary($handle, $tenantId, $filters);
                    break;

                case 'cash_book':
                    $this->streamCashBook($handle, $tenantId, $filters);
                    break;

                case 'sales':
                default:
                    $this->streamSalesTransactions($handle, $tenantId, $filters);
                    break;
            }

            fclose($handle);
        }, $filename, $headers);
    }

    /**
     * Stream Laporan Transaksi Penjualan (Header-level)
     */
    protected function streamSalesTransactions($handle, int $tenantId, array $filters): void
    {
        // Header kolom CSV
        fputcsv($handle, [
            'No. Invoice',
            'Tanggal & Waktu',
            'Tipe Pesanan',
            'Kasir',
            'Pelanggan',
            'Subtotal Kotor',
            'Diskon Transaksi',
            'PPN 11%',
            'Pembulatan',
            'Total Bersih (Grand Total)',
            'Total Bayar',
            'Kembalian',
            'Status Bayar',
            'Catatan',
        ]);

        $query = Sale::withoutGlobalScopes()
            ->with(['user', 'customer'])
            ->where('tenant_id', $tenantId)
            ->whereIn('status', ['completed', 'partially_returned', 'returned'])
            ->whereNull('deleted_at')
            ->orderByDesc('id');

        if (!empty($filters['start_date'])) {
            $query->whereDate('sale_date', '>=', $filters['start_date']);
        }
        if (!empty($filters['end_date'])) {
            $query->whereDate('sale_date', '<=', $filters['end_date']);
        }
        if (!empty($filters['branch_id'])) {
            $query->where('branch_id', (int) $filters['branch_id']);
        } elseif (array_key_exists('allowed_branch_ids', $filters)) {
            $this->applyIdScope($query, 'branch_id', $filters['allowed_branch_ids']);
        }

        // Chunking agar eager-loading with() berjalan tanpa N+1 dan hemat memori
        $query->chunk(500, function ($sales) use ($handle) {
            foreach ($sales as $sale) {
                $this->putSanitizedCsvRow($handle, [
                    $sale->invoice_number,
                    $sale->sale_date ? $sale->sale_date->format('Y-m-d H:i:s') : '-',
                    strtoupper($sale->order_type ?? 'pos'),
                    $sale->user?->name ?? 'Kasir',
                    $sale->customer?->name ?? 'Pelanggan Umum',
                    number_format((float) $sale->subtotal, 2, '.', ''),
                    number_format((float) $sale->discount_amount, 2, '.', ''),
                    number_format((float) $sale->tax_amount, 2, '.', ''),
                    number_format((float) $sale->rounding_amount, 2, '.', ''),
                    number_format((float) $sale->grand_total, 2, '.', ''),
                    number_format((float) $sale->paid_amount, 2, '.', ''),
                    number_format((float) $sale->change_amount, 2, '.', ''),
                    strtoupper($sale->payment_status ?? 'paid'),
                    $sale->notes ?? '',
                ]);
            }
        });
    }

    /**
     * Stream Laporan Rincian Produk Terjual & Laba Kotor HPP (Item-level)
     */
    protected function streamSalesItems($handle, int $tenantId, array $filters): void
    {
        fputcsv($handle, [
            'No. Invoice',
            'Waktu Transaksi',
            'SKU',
            'Nama Produk',
            'Varian',
            'Qty Terjual',
            'Harga Jual Satuan',
            'Diskon Item',
            'Subtotal Netto',
            'HPP Satuan (MAC)',
            'Total HPP (COGS)',
            'Laba Kotor (Gross Profit)',
            'Margin Laba (%)',
        ]);

        $query = SaleItem::withoutGlobalScopes()
            ->with(['sale'])
            ->where('tenant_id', $tenantId)
            ->orderByDesc('id');

        $query->whereHas('sale', function ($q) use ($filters) {
            $q->whereIn('status', ['completed', 'partially_returned', 'returned'])
                ->whereNull('deleted_at');
            if (!empty($filters['start_date'])) {
                $q->whereDate('sale_date', '>=', $filters['start_date']);
            }
            if (!empty($filters['end_date'])) {
                $q->whereDate('sale_date', '<=', $filters['end_date']);
            }
            if (!empty($filters['branch_id'])) {
                $q->where('branch_id', (int) $filters['branch_id']);
            } elseif (array_key_exists('allowed_branch_ids', $filters)) {
                $this->applyIdScope($q, 'branch_id', $filters['allowed_branch_ids']);
            }
        });

        $query->chunk(500, function ($items) use ($handle) {
            foreach ($items as $item) {
                $qty = (float) $item->quantity;
                $sellPrice = (float) $item->unit_price;
                $subtotalNet = max(0.0, (float) $item->subtotal - (float) $item->discount_amount);
                $cogsPerUnit = (float) ($item->unit_cost ?? 0);
                $totalCogs = $qty * $cogsPerUnit;
                $grossProfit = $subtotalNet - $totalCogs;
                $marginPct = $subtotalNet > 0 ? round(($grossProfit / $subtotalNet) * 100, 2) : 0.0;

                $this->putSanitizedCsvRow($handle, [
                    $item->sale?->invoice_number ?? '-',
                    $item->sale?->sale_date ? $item->sale->sale_date->format('Y-m-d H:i') : '-',
                    $item->sku ?? '-',
                    $item->product_name ?? 'Item Produk',
                    $item->variant_name ?? '-',
                    number_format($qty, 2, '.', ''),
                    number_format($sellPrice, 2, '.', ''),
                    number_format((float) $item->discount_amount, 2, '.', ''),
                    number_format($subtotalNet, 2, '.', ''),
                    number_format($cogsPerUnit, 2, '.', ''),
                    number_format($totalCogs, 2, '.', ''),
                    number_format($grossProfit, 2, '.', ''),
                    number_format($marginPct, 2, '.', '') . '%',
                ]);
            }
        });
    }

    /**
     * Stream Laporan Kartu Mutasi Stok Fisik FIFO
     */
    protected function streamInventoryMovements($handle, int $tenantId, array $filters): void
    {
        fputcsv($handle, [
            'Waktu Mutasi',
            'No. Transaksi Mutasi',
            'Jenis Mutasi',
            'Gudang',
            'SKU',
            'Nama Produk',
            'Qty Mutasi',
            'Saldo Akhir Fisik',
            'HPP Satuan (Rp)',
            'Nilai Total (Rp)',
            'Tipe Referensi',
            'Ref ID',
            'Keterangan',
        ]);

        $query = InventoryTransactionItem::withoutGlobalScopes()
            ->with(['transaction.warehouse', 'variant.product'])
            ->where('tenant_id', $tenantId)
            ->orderByDesc('id');

        if (!empty($filters['start_date'])) {
            $query->whereDate('created_at', '>=', $filters['start_date']);
        }
        if (!empty($filters['end_date'])) {
            $query->whereDate('created_at', '<=', $filters['end_date']);
        }
        if (array_key_exists('allowed_warehouse_ids', $filters)) {
            $allowedWarehouseIds = $filters['allowed_warehouse_ids'];
            if (is_array($allowedWarehouseIds) && empty($allowedWarehouseIds)) {
                $query->whereRaw('1 = 0');
            } elseif (is_array($allowedWarehouseIds)) {
                $query->whereHas('transaction', function ($q) use ($allowedWarehouseIds) {
                    $q->whereIn('warehouse_id', $allowedWarehouseIds);
                });
            }
        }

        $query->chunk(500, function ($items) use ($handle) {
            foreach ($items as $item) {
                $qty = (float) $item->quantity;
                $unitCost = (float) $item->unit_cost;
                $totalCost = (float) $item->total_cost;
                $tx = $item->transaction;

                $this->putSanitizedCsvRow($handle, [
                    $item->created_at ? $item->created_at->format('Y-m-d H:i:s') : '-',
                    $tx?->transaction_number ?? '-',
                    strtoupper($tx?->transaction_type ?? 'MUTASI'),
                    $tx?->warehouse?->name ?? 'Gudang Utama',
                    $item->variant?->sku ?? '-',
                    $item->variant?->product?->product_name ?? $item->variant?->variant_name ?? 'Barang',
                    number_format($qty, 2, '.', ''),
                    number_format((float) $item->balance_after_qty, 2, '.', ''),
                    number_format($unitCost, 2, '.', ''),
                    number_format($totalCost, 2, '.', ''),
                    $tx?->reference_type ?? '-',
                    $tx?->reference_id ?? '-',
                    $item->notes ?? '',
                ]);
            }
        });
    }

    /**
     * Stream Ringkasan Eksekutif Harian (BI Daily Summary)
     */
    protected function streamExecutiveSummary($handle, int $tenantId, array $filters): void
    {
        fputcsv($handle, [
            'Tanggal',
            'Cabang',
            'Jumlah Transaksi',
            'Omzet Kotor (Gross Sales)',
            'Total Diskon',
            'Omzet Bersih (Net Sales)',
            'Total HPP (COGS)',
            'Laba Kotor (Gross Profit)',
            'Margin Laba Bersih (%)',
        ]);

        $query = AnalyticsDailySales::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->orderByDesc('date');

        if (!empty($filters['start_date'])) {
            $query->where('date', '>=', $filters['start_date']);
        }
        if (!empty($filters['end_date'])) {
            $query->where('date', '<=', $filters['end_date']);
        }
        if (!empty($filters['branch_id'])) {
            $query->where('branch_id', (int) $filters['branch_id']);
        } elseif (array_key_exists('allowed_branch_ids', $filters)) {
            $this->applyIdScope($query, 'branch_id', $filters['allowed_branch_ids']);
        }

        foreach ($query->cursor() as $row) {
            $net = (float) $row->net_sales;
            $profit = (float) $row->gross_profit;
            $margin = $net > 0 ? round(($profit / $net) * 100, 2) : 0.0;

            fputcsv($handle, [
                $row->date,
                "Cabang #{$row->branch_id}",
                $row->total_orders,
                number_format((float) $row->gross_sales, 2, '.', ''),
                number_format((float) $row->discounts, 2, '.', ''),
                number_format($net, 2, '.', ''),
                number_format((float) $row->cogs, 2, '.', ''),
                number_format($profit, 2, '.', ''),
                number_format($margin, 2, '.', '') . '%',
            ]);
        }
    }

    /**
     * Stream Buku Kas Operasional & Mutasi Kasir
     */
    protected function streamCashBook($handle, int $tenantId, array $filters): void
    {
        fputcsv($handle, [
            'Waktu Transaksi',
            'Tipe Mutasi',
            'No. Referensi / Shift',
            'Kas Masuk (Debit)',
            'Kas Keluar (Kredit)',
            'Petugas Kasir',
            'Alasan / Keterangan',
        ]);

        $query = CashMovement::withoutGlobalScopes()
            ->with(['user', 'cashierShift'])
            ->where('tenant_id', $tenantId)
            ->orderByDesc('id');

        if (!empty($filters['start_date'])) {
            $query->whereDate('created_at', '>=', $filters['start_date']);
        }
        if (!empty($filters['end_date'])) {
            $query->whereDate('created_at', '<=', $filters['end_date']);
        }
        if (!empty($filters['branch_id']) || array_key_exists('allowed_branch_ids', $filters)) {
            $query->whereHas('cashierShift', function ($q) use ($filters) {
                if (!empty($filters['branch_id'])) {
                    $q->where('branch_id', (int) $filters['branch_id']);
                } elseif (array_key_exists('allowed_branch_ids', $filters)) {
                    $this->applyIdScope($q, 'branch_id', $filters['allowed_branch_ids']);
                }
            });
        }

        $query->chunk(500, function ($movements) use ($handle) {
            foreach ($movements as $mov) {
                $type = (string) ($mov->type ?? ''); // 'cash_in' | 'cash_out'
                $amount = (float) $mov->amount;

                $cashIn = $type === 'cash_in' ? $amount : 0.0;
                $cashOut = $type === 'cash_out' ? $amount : 0.0;

                $this->putSanitizedCsvRow($handle, [
                    $mov->created_at ? $mov->created_at->format('Y-m-d H:i:s') : '-',
                    strtoupper($type),
                    $mov->cashierShift?->shift_number ?? "Shift #{$mov->cashier_shift_id}",
                    number_format($cashIn, 2, '.', ''),
                    number_format($cashOut, 2, '.', ''),
                    $mov->user?->name ?? 'Kasir',
                    $mov->reason ?? '',
                ]);
            }
        });
    }

    protected function putSanitizedCsvRow($handle, array $cells): void
    {
        $sanitized = array_map(
            static fn ($cell) => is_string($cell)
                ? CsvSpreadsheetHelper::sanitizeCell($cell)
                : $cell,
            $cells
        );
        fputcsv($handle, $sanitized);
    }

    /**
     * Terapkan pembatasan ID secara aman:
     * - null = akses penuh dalam tenant
     * - [] = tidak memiliki akses (blokir semua baris)
     * - array non-empty = filter whereIn
     */
    protected function applyIdScope(object $query, string $column, ?array $allowedIds): void
    {
        if ($allowedIds === null) {
            return;
        }

        if (empty($allowedIds)) {
            $query->whereRaw('1 = 0');
            return;
        }

        $query->whereIn($column, $allowedIds);
    }
}
