<?php

namespace App\Core\Support;

class ViteAssets
{
    /**
     * Render tag CSS & JS Vite dari manifest.json untuk entry HTML tertentu
     * (index.html, console.html, storefront.html), dengan fallback glob jika manifest belum ada.
     */
    public static function render(string $entry, string $baseUrl = ''): string
    {
        $prefix = rtrim($baseUrl, '/');
        $manifestPath = public_path('assets/.vite/manifest.json');

        if (is_file($manifestPath)) {
            $decoded = json_decode((string) file_get_contents($manifestPath), true);
            if (is_array($decoded) && isset($decoded[$entry])) {
                $tags = [];
                $visitedCss = [];
                $visitedPreloads = [];

                $collectImports = function (string $key) use (&$collectImports, $decoded, &$tags, &$visitedCss, &$visitedPreloads, $prefix): void {
                    $chunk = $decoded[$key] ?? null;
                    if (!is_array($chunk)) {
                        return;
                    }

                    if (!empty($chunk['imports']) && is_array($chunk['imports'])) {
                        foreach ($chunk['imports'] as $imp) {
                            if (!isset($visitedPreloads[$imp]) && isset($decoded[$imp]['file'])) {
                                $visitedPreloads[$imp] = true;
                                $tags[] = '<link rel="modulepreload" crossorigin href="' . e($prefix . '/' . ltrim($decoded[$imp]['file'], '/')) . '">';
                            }
                            $collectImports($imp);
                        }
                    }

                    if (!empty($chunk['css']) && is_array($chunk['css'])) {
                        foreach ($chunk['css'] as $cssFile) {
                            if (!isset($visitedCss[$cssFile])) {
                                $visitedCss[$cssFile] = true;
                                $tags[] = '<link rel="stylesheet" crossorigin href="' . e($prefix . '/' . ltrim($cssFile, '/')) . '">';
                            }
                        }
                    }
                };

                $collectImports($entry);

                if (!empty($decoded[$entry]['file'])) {
                    $mainJs = $prefix . '/' . ltrim($decoded[$entry]['file'], '/');
                    $tags[] = '<script type="module" crossorigin src="' . e($mainJs) . '"></script>';
                }

                return implode("\n    ", $tags);
            }
        }

        // Fallback untuk bundle single-entry lama
        $cssFiles = glob(public_path('assets/*.css')) ?: [];
        $jsFiles = glob(public_path('assets/*.js')) ?: [];
        $cssFile = !empty($cssFiles) ? basename(end($cssFiles)) : 'index.css';
        $jsFile = !empty($jsFiles) ? basename(end($jsFiles)) : 'index.js';

        return '<script type="module" crossorigin src="' . e($prefix . '/assets/' . $jsFile) . '"></script>'
            . "\n    "
            . '<link rel="stylesheet" crossorigin href="' . e($prefix . '/assets/' . $cssFile) . '">';
    }
}
