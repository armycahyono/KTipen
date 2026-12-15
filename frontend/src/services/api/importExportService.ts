import { apiClient } from './apiClient';

export type ImportExportEntity =
  | 'products'
  | 'categories'
  | 'variants'
  | 'customers'
  | 'suppliers'
  | 'opening_stock'
  | 'customer_price_lists';

export type DuplicateMode = 'skip' | 'update' | 'reject';

export interface ImportRowError {
  row: number;
  message: string;
}

export interface ImportPreviewResult {
  entity: ImportExportEntity;
  duplicate_mode: DuplicateMode;
  total_rows: number;
  valid_count: number;
  invalid_count: number;
  errors: ImportRowError[];
  rows_preview: Array<{
    row: number;
    valid: boolean;
    error: string | null;
    data: Record<string, string>;
  }>;
}

export interface ImportExecuteSummary {
  created: number;
  updated: number;
  skipped: number;
  failed: number;
  errors: ImportRowError[];
}

function triggerBlobDownload(blob: Blob, filename: string) {
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = filename;
  document.body.appendChild(link);
  link.click();
  document.body.removeChild(link);
  URL.revokeObjectURL(url);
}

function sanitizeCsvCell(value: unknown): string {
  const str = String(value ?? '');
  const trimmed = str.replace(/\r?\n/g, ' ');
  const safe = /^[=+\-@\t\r]/.test(trimmed) ? `'${trimmed}` : trimmed;
  return `"${safe.replace(/"/g, '""')}"`;
}

export const importExportService = {
  async downloadTemplate(entity: ImportExportEntity): Promise<void> {
    const response = await apiClient.get(`/catalog/import-export/${entity}/template`, {
      responseType: 'blob',
    });
    triggerBlobDownload(new Blob([response.data], { type: 'text/csv;charset=utf-8;' }), `template-${entity}.csv`);
  },

  async exportCsv(
    entity: ImportExportEntity,
    filters?: { q?: string; warehouse_id?: number; branch_id?: number }
  ): Promise<void> {
    const response = await apiClient.get(`/catalog/import-export/${entity}/export`, {
      params: filters,
      responseType: 'blob',
    });
    triggerBlobDownload(
      new Blob([response.data], { type: 'text/csv;charset=utf-8;' }),
      `export-${entity}-${new Date().toISOString().slice(0, 10)}.csv`
    );
  },

  async previewImport(
    entity: ImportExportEntity,
    file: File,
    duplicateMode: DuplicateMode = 'skip'
  ): Promise<ImportPreviewResult> {
    const formData = new FormData();
    formData.append('file', file);
    formData.append('duplicate_mode', duplicateMode);

    const response = await apiClient.post(`/catalog/import-export/${entity}/preview`, formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
      timeout: 30000,
    });
    return response.data.data;
  },

  async executeImport(
    entity: ImportExportEntity,
    file: File,
    duplicateMode: DuplicateMode = 'skip',
    warehouseId?: number | null
  ): Promise<ImportExecuteSummary> {
    const formData = new FormData();
    formData.append('file', file);
    formData.append('duplicate_mode', duplicateMode);
    if (warehouseId) {
      formData.append('warehouse_id', String(warehouseId));
    }

    const response = await apiClient.post(`/catalog/import-export/${entity}/execute`, formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
      timeout: 60000,
    });
    return response.data.data;
  },

  downloadErrorReport(entity: ImportExportEntity, errors: ImportRowError[]): void {
    const lines = ['"Baris","Pesan Kesalahan"'];
    for (const err of errors) {
      lines.push(`${sanitizeCsvCell(err.row)},${sanitizeCsvCell(err.message)}`);
    }
    const blob = new Blob([`\uFEFF${lines.join('\r\n')}`], { type: 'text/csv;charset=utf-8;' });
    triggerBlobDownload(blob, `error-import-${entity}-${new Date().toISOString().slice(0, 10)}.csv`);
  },
};
