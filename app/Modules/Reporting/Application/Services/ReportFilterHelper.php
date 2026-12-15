<?php

namespace App\Modules\Reporting\Application\Services;

use Carbon\Carbon;

class ReportFilterHelper
{
    /**
     * Resolve inclusive date range (start_at, end_at, start_date, end_date)
     * plus matching previous period for comparison.
     *
     * @return array{
     *   preset: string,
     *   start_date: string,
     *   end_date: string,
     *   start_at: string,
     *   end_at: string,
     *   prev_start_date: string,
     *   prev_end_date: string,
     *   prev_start_at: string,
     *   prev_end_at: string,
     *   timezone: string
     * }
     */
    public function resolvePeriod(array $filters, string $defaultPreset = 'today'): array
    {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $now = Carbon::now($tz);
        $preset = strtolower(trim((string) ($filters['preset'] ?? '')));

        if ($preset === '' && (!empty($filters['date_from']) || !empty($filters['date_to']))) {
            $preset = 'custom';
        }
        if ($preset === '') {
            $preset = $defaultPreset;
        }

        switch ($preset) {
            case 'yesterday':
                $start = $now->copy()->subDay()->startOfDay();
                $end = $now->copy()->subDay()->endOfDay();
                break;
            case 'last_7_days':
                $start = $now->copy()->subDays(6)->startOfDay();
                $end = $now->copy()->endOfDay();
                break;
            case 'last_30_days':
                $start = $now->copy()->subDays(29)->startOfDay();
                $end = $now->copy()->endOfDay();
                break;
            case 'this_month':
                $start = $now->copy()->startOfMonth()->startOfDay();
                $end = $now->copy()->endOfDay();
                break;
            case 'last_month':
                $start = $now->copy()->subMonthNoOverflow()->startOfMonth()->startOfDay();
                $end = $now->copy()->subMonthNoOverflow()->endOfMonth()->endOfDay();
                break;
            case 'custom':
                $fromRaw = !empty($filters['date_from']) ? (string) $filters['date_from'] : $now->toDateString();
                $toRaw = !empty($filters['date_to']) ? (string) $filters['date_to'] : $fromRaw;
                $start = Carbon::parse($fromRaw, $tz)->startOfDay();
                $end = Carbon::parse($toRaw, $tz)->endOfDay();
                if ($end->lt($start)) {
                    [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
                }
                break;
            case 'today':
            default:
                $preset = 'today';
                $start = $now->copy()->startOfDay();
                $end = $now->copy()->endOfDay();
                break;
        }

        // Previous period of identical day length immediately preceding start_date
        $days = max(1, (int) $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1);
        $prevEnd = $start->copy()->subDay()->endOfDay();
        $prevStart = $prevEnd->copy()->subDays($days - 1)->startOfDay();

        return [
            'preset' => $preset,
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'start_at' => $start->format('Y-m-d H:i:s'),
            'end_at' => $end->format('Y-m-d H:i:s'),
            'prev_start_date' => $prevStart->toDateString(),
            'prev_end_date' => $prevEnd->toDateString(),
            'prev_start_at' => $prevStart->format('Y-m-d H:i:s'),
            'prev_end_at' => $prevEnd->format('Y-m-d H:i:s'),
            'timezone' => $tz,
        ];
    }

    /**
     * Resolve effective branch IDs under default-deny.
     * Returns empty array when user has no accessible branches.
     *
     * @param int[] $allowedBranchIds
     * @return int[]
     */
    public function resolveBranchFilter(?int $requestedBranchId, array $allowedBranchIds): array
    {
        if (empty($allowedBranchIds)) {
            return [];
        }
        if ($requestedBranchId !== null && $requestedBranchId > 0) {
            if (!in_array($requestedBranchId, $allowedBranchIds, true)) {
                abort(403, 'Anda tidak memiliki akses ke cabang yang dipilih.');
            }
            return [$requestedBranchId];
        }
        return array_values(array_unique(array_map('intval', $allowedBranchIds)));
    }

    /**
     * Resolve effective warehouse IDs under default-deny.
     *
     * @param int[] $allowedWarehouseIds
     * @return int[]
     */
    public function resolveWarehouseFilter(?int $requestedWarehouseId, array $allowedWarehouseIds): array
    {
        if (empty($allowedWarehouseIds)) {
            return [];
        }
        if ($requestedWarehouseId !== null && $requestedWarehouseId > 0) {
            if (!in_array($requestedWarehouseId, $allowedWarehouseIds, true)) {
                abort(403, 'Anda tidak memiliki akses ke gudang yang dipilih.');
            }
            return [$requestedWarehouseId];
        }
        return array_values(array_unique(array_map('intval', $allowedWarehouseIds)));
    }

    /**
     * Mathematically safe percentage delta.
     * Returns null when previous is 0 so UI displays "—" instead of misleading infinity/100%.
     *
     * @return array{current: float, previous: float, delta_amount: float, delta_percent: float|null, direction: string, sentiment: string}
     */
    public function compareMetric(float $current, float $previous, bool $higherIsBetter = true): array
    {
        $delta = round($current - $previous, 2);
        $direction = $delta > 0 ? 'up' : ($delta < 0 ? 'down' : 'flat');

        $pct = null;
        if (abs($previous) > 0.00001) {
            $pct = round((($current - $previous) / abs($previous)) * 100, 2);
        }

        if ($direction === 'flat') {
            $sentiment = 'neutral';
        } elseif ($higherIsBetter) {
            $sentiment = $direction === 'up' ? 'positive' : 'negative';
        } else {
            $sentiment = $direction === 'down' ? 'positive' : 'negative';
        }

        return [
            'current' => round($current, 2),
            'previous' => round($previous, 2),
            'delta_amount' => $delta,
            'delta_percent' => $pct,
            'direction' => $direction,
            'sentiment' => $sentiment,
        ];
    }

    /**
     * Protect CSV cells against spreadsheet formula injection (=, +, -, @, tab, CR).
     */
    public function sanitizeCsvCell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        $str = (string) $value;
        if ($str !== '' && preg_match('/^[=+\-@\t\r]/', $str)) {
            return "'" . $str;
        }
        return $str;
    }

    public function formatCsvRow(array $cells): string
    {
        $escaped = array_map(function ($cell) {
            $s = $this->sanitizeCsvCell($cell);
            return '"' . str_replace('"', '""', $s) . '"';
        }, $cells);

        return implode(',', $escaped) . "\r\n";
    }
}
