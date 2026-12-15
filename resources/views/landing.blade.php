<!DOCTYPE html>
<html lang="id">
  <head>
    @php
      $seoId = $landingPayload['seo']['id'] ?? [];
      $pageTitle = $seoId['page_title'] ?? 'SalamPOS — Kasir & Akuntansi SAK EMKM untuk UMKM';
      $metaDesc = $seoId['meta_description'] ?? 'SalamPOS — Aplikasi Kasir POS Offline-First, Multi-Gudang FIFO, Pembukuan SAK EMKM, dan Toko Online Tenant.';
      $metaKeywords = $seoId['meta_keywords'] ?? 'SalamPOS, kasir POS, aplikasi kasir UMKM, akuntansi SAK EMKM';
      $ogTitle = $seoId['og_title'] ?? $pageTitle;
      $ogDesc = $seoId['og_description'] ?? $metaDesc;
      $ogImage = $seoId['og_image'] ?? null;
    @endphp
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="theme-color" content="#0D9488" />
    <meta name="description" content="{{ $metaDesc }}" />
    @if(!empty($metaKeywords))
      <meta name="keywords" content="{{ $metaKeywords }}" />
    @endif
    <meta property="og:type" content="website" />
    <meta property="og:title" content="{{ $ogTitle }}" />
    <meta property="og:description" content="{{ $ogDesc }}" />
    @if(!empty($ogImage))
      <meta property="og:image" content="{{ str_starts_with($ogImage, 'http') ? $ogImage : request()->getBaseUrl() . $ogImage }}" />
    @endif
    <link rel="icon" type="image/svg+xml" href="{{ request()->getBaseUrl() }}/favicon.svg" />
    <title>{{ $pageTitle }}</title>

    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet" />

    @php
      $urls = $ecosystem['urls'] ?? [];
      $appUrl = $urls['app'] ?? url('/app');
      $consoleUrl = $urls['console'] ?? url('/platform');
      $landingUrl = $urls['landing'] ?? url('/');
      $landingUrls = [
        'app' => $appUrl,
        'onboarding' => $appUrl . '/#/onboarding',
        'console' => $consoleUrl,
        'landing' => $landingUrl,
      ];
    @endphp
    <script>
      window.__SALAMPOS_API_URL__ = '{{ request()->getBaseUrl() }}/api/v2';
      window.__SALAMPOS_ECOSYSTEM__ = @json($ecosystem ?? null);
      window.__SALAMPOS_LANDING_URLS__ = @json($landingUrls);
      window.__SALAMPOS_PLANS__ = @json($plans ?? []);
      window.__SALAMPOS_LANDING__ = @json($landingPayload ?? null);
    </script>
    {!! \App\Core\Support\ViteAssets::render('landing.html', request()->getBaseUrl()) !!}
  </head>
  <body class="bg-[#F8FAFC] antialiased font-sans text-slate-900">
    <div id="root"></div>
  </body>
</html>
