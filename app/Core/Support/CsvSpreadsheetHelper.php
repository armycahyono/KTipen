<?php

namespace App\Core\Support;

use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CsvSpreadsheetHelper
{
    /**
     * Lindungi sel CSV/Excel dari serangan formula injection (DDE / CSV Injection).
     */
    public static function sanitizeCell(mixed $value): string
    {
        $str = (string) ($value ?? '');
        if ($str === '') {
            return '';
        }

        $firstChar = $str[0];
        if (!is_numeric($str) && in_array($firstChar, ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $str;
        }

        return $str;
    }

    /**
     * Stream CSV UTF-8 BOM yang aman untuk file besar tanpa membebani memori.
     *
     * @param array<int, string> $headers
     */
    public static function streamCsv(string $filename, array $headers, callable $writeRows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $writeRows) {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            // UTF-8 BOM agar Excel membuka karakter Indonesia dengan benar
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers);
            $writeRows($out);
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache',
        ]);
    }

    /**
     * Parse file CSV upload dengan deteksi pemisah (, atau ;) dan penghapusan BOM.
     *
     * @return array{headers: array<int, string>, rows: array<int, array<string, string>>}
     */
    public static function parseCsvUpload(UploadedFile $file): array
    {
        $path = $file->getRealPath();
        if (!$path || !is_readable($path)) {
            throw new \RuntimeException('File CSV tidak dapat dibaca.');
        }

        $content = file_get_contents($path);
        if ($content === false || trim($content) === '') {
            throw new \RuntimeException('File CSV kosong.');
        }

        // Hilangkan UTF-8 BOM
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        $lines = preg_split("/\r\n|\n|\r/", $content);
        if (!$lines || count($lines) < 1) {
            throw new \RuntimeException('Header CSV tidak ditemukan.');
        }

        $firstLine = $lines[0];
        $commaCount = substr_count($firstLine, ',');
        $semiCount = substr_count($firstLine, ';');
        $delimiter = $semiCount > $commaCount ? ';' : ',';

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $content);
        rewind($handle);

        $rawHeaders = fgetcsv($handle, 0, $delimiter);
        if (!$rawHeaders || count($rawHeaders) === 0) {
            fclose($handle);
            throw new \RuntimeException('Header CSV tidak valid.');
        }

        $headers = array_map(static function ($h): string {
            return strtolower(trim((string) $h));
        }, $rawHeaders);

        $rows = [];
        while (($data = fgetcsv($handle, 0, $delimiter)) !== false) {
            if (count($data) === 1 && trim((string) ($data[0] ?? '')) === '') {
                continue;
            }
            $assoc = [];
            foreach ($headers as $idx => $col) {
                if ($col === '') {
                    continue;
                }
                $val = trim((string) ($data[$idx] ?? ''));
                // Lepas awalan quote pelindung formula jika berasal dari export SalamPOS
                if (strlen($val) > 1 && $val[0] === "'" && in_array($val[1], ['=', '+', '-', '@'], true)) {
                    $val = substr($val, 1);
                }
                $assoc[$col] = $val;
            }
            if (!empty($assoc)) {
                $rows[] = $assoc;
            }
        }
        fclose($handle);

        return [
            'headers' => $headers,
            'rows' => $rows,
        ];
    }
}
