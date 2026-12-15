<?php

namespace App\Core\Tenancy;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EcosystemResolver
{
    public function detectBaseDomain(Request $request): ?string
    {
        $host = strtolower($request->getHost());
        $candidates = array_values(array_unique(array_filter([
            strtolower((string) config('app.base_domain', 'salampos.my.id')),
            'salampos.my.id',
            'salampos.test',
        ])));

        usort($candidates, fn (string $a, string $b) => strlen($b) <=> strlen($a));

        foreach ($candidates as $base) {
            if ($host === $base || str_ends_with($host, '.' . $base)) {
                return $base;
            }
        }

        return null;
    }

    public function resolve(Request $request): array
    {
        $host = strtolower($request->getHost());
        $baseDomain = $this->detectBaseDomain($request);
        $configuredMode = strtolower((string) config('app.ecosystem_mode', 'auto'));
        $reserved = config('app.reserved_subdomains', [
            'www', 'api', 'app', 'console', 'toko', 'admin', 'mail', 'cdn', 'static', 'assets', 'support', 'billing',
        ]);

        $path = $this->normalizedPath($request);
        $scheme = $request->getScheme();
        $port = $request->getPort();
        $portSuffix = (($scheme === 'http' && $port !== 80) || ($scheme === 'https' && $port !== 443))
            ? ':' . $port
            : '';
        $baseUrlPath = rtrim($request->getBaseUrl(), '/');
        $origin = $request->getSchemeAndHttpHost();

        if ($configuredMode === 'path') {
            $isMultiHost = false;
        } elseif ($configuredMode === 'subdomain') {
            $isMultiHost = $baseDomain !== null;
        } else {
            // 'auto': salampos.my.id -> subdomain; salampos.test / localhost -> path
            $isMultiHost = $baseDomain !== null && $baseDomain !== 'salampos.test';
        }
        $effectiveBase = $baseDomain ?? strtolower((string) config('app.base_domain', 'salampos.my.id'));

        $urls = $isMultiHost
            ? [
                'is_multi_host' => true,
                'base_domain' => $effectiveBase,
                'scheme' => $scheme,
                'port_suffix' => $portSuffix,
                'base_path' => $baseUrlPath,
                'landing' => "{$scheme}://{$effectiveBase}{$portSuffix}{$baseUrlPath}",
                'console' => "{$scheme}://console.{$effectiveBase}{$portSuffix}{$baseUrlPath}",
                'app' => "{$scheme}://app.{$effectiveBase}{$portSuffix}{$baseUrlPath}",
                'storefront_template' => "{$scheme}://{slug}.{$effectiveBase}{$portSuffix}{$baseUrlPath}",
            ]
            : [
                'is_multi_host' => false,
                'base_domain' => $effectiveBase,
                'scheme' => $scheme,
                'port_suffix' => $portSuffix,
                'base_path' => $baseUrlPath,
                'landing' => "{$origin}{$baseUrlPath}",
                'console' => "{$origin}{$baseUrlPath}/platform",
                'app' => "{$origin}{$baseUrlPath}/app",
                'storefront_template' => "{$origin}{$baseUrlPath}/toko/{slug}",
            ];

        $ecosystem = 'app';
        $storeSlug = null;
        $storefrontSubpage = null;

        // Cek apakah hostname merupakan custom domain terdaftar di tenant_domains
        if ($baseDomain === null && $host !== '' && $host !== 'localhost' && !filter_var($host, FILTER_VALIDATE_IP)) {
            $customMatch = $this->resolveCustomDomain($host);
            if ($customMatch) {
                return [
                    'ecosystem' => 'storefront',
                    'base_domain' => $effectiveBase,
                    'is_multi_host' => false,
                    'store_slug' => $customMatch,
                    'storefront_subpage' => preg_match('#^daftar-reseller(?:/|$)#', $path) ? 'reseller_register' : 'store',
                    'urls' => $urls,
                ];
            }
        }

        if ($isMultiHost) {
            $subdomain = $host === $baseDomain
                ? ''
                : substr($host, 0, -strlen('.' . $baseDomain));

            if ($subdomain === '' || $subdomain === 'www') {
                if (preg_match('#^(?:platform|console)(?:/|$)#', $path)) {
                    $ecosystem = 'console';
                } elseif (preg_match('#^daftar-reseller/([^/]+)#', $path, $m)) {
                    $ecosystem = 'storefront';
                    $storeSlug = $m[1];
                    $storefrontSubpage = 'reseller_register';
                } elseif (preg_match('#^toko/([^/]+)#', $path, $m)) {
                    $ecosystem = 'storefront';
                    $storeSlug = $m[1];
                    $storefrontSubpage = 'store';
                } elseif ($path === 'app' || str_starts_with($path, 'app/')) {
                    $ecosystem = 'app';
                } else {
                    $ecosystem = 'landing';
                }
            } elseif ($subdomain === 'console') {
                $ecosystem = 'console';
            } elseif ($subdomain === 'app') {
                if (preg_match('#^daftar-reseller/([^/]+)#', $path, $m)) {
                    $ecosystem = 'storefront';
                    $storeSlug = $m[1];
                    $storefrontSubpage = 'reseller_register';
                } elseif (preg_match('#^toko/([^/]+)#', $path, $m)) {
                    $ecosystem = 'storefront';
                    $storeSlug = $m[1];
                    $storefrontSubpage = 'store';
                } else {
                    $ecosystem = 'app';
                }
            } elseif ($subdomain === 'toko') {
                if (preg_match('#^daftar-reseller/([^/]+)#', $path, $m)) {
                    $ecosystem = 'storefront';
                    $storeSlug = $m[1];
                    $storefrontSubpage = 'reseller_register';
                } elseif (preg_match('#^([^/]+)/daftar-reseller#', $path, $m)) {
                    $ecosystem = 'storefront';
                    $storeSlug = $m[1];
                    $storefrontSubpage = 'reseller_register';
                } elseif (preg_match('#^([^/]+)#', $path, $m)) {
                    $ecosystem = 'storefront';
                    $storeSlug = $m[1];
                    $storefrontSubpage = 'store';
                } else {
                    $ecosystem = 'landing';
                }
            } elseif (!str_contains($subdomain, '.') && !in_array($subdomain, $reserved, true)) {
                $ecosystem = 'storefront';
                $storeSlug = $subdomain;
                $storefrontSubpage = preg_match('#^daftar-reseller(?:/|$)#', $path)
                    ? 'reseller_register'
                    : 'store';
            }
        } else {
            if (preg_match('#^(?:platform|console)(?:/|$)#', $path)) {
                $ecosystem = 'console';
            } elseif (preg_match('#^daftar-reseller/([^/]+)#', $path, $m)) {
                $ecosystem = 'storefront';
                $storeSlug = $m[1];
                $storefrontSubpage = 'reseller_register';
            } elseif (preg_match('#^toko/([^/]+)#', $path, $m)) {
                $ecosystem = 'storefront';
                $storeSlug = $m[1];
                $storefrontSubpage = 'store';
            } elseif ($path === 'app' || str_starts_with($path, 'app/')) {
                $ecosystem = 'app';
            } else {
                $ecosystem = 'landing';
            }
        }

        return [
            'ecosystem' => $ecosystem,
            'base_domain' => $effectiveBase,
            'is_multi_host' => $isMultiHost,
            'store_slug' => $storeSlug,
            'storefront_subpage' => $storefrontSubpage,
            'urls' => $urls,
        ];
    }

    protected function normalizedPath(Request $request): string
    {
        return trim($request->path(), '/');
    }

    protected function resolveCustomDomain(string $host): ?string
    {
        try {
            $candidates = [$host];
            if (str_starts_with($host, 'www.')) {
                $candidates[] = substr($host, 4);
            }

            $match = DB::table('tenant_domains as td')
                ->join('tenants as t', 't.id', '=', 'td.tenant_id')
                ->leftJoin('online_stores as os', 'os.tenant_id', '=', 't.id')
                ->whereIn('td.domain', $candidates)
                ->where('td.is_verified', true)
                ->where('t.status', '!=', 'suspended')
                ->select('os.slug as store_slug', 't.slug as tenant_slug')
                ->first();

            if ($match) {
                return $match->store_slug ?: $match->tenant_slug;
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }
}
