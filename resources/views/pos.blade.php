<!DOCTYPE html>
<html lang="id">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover" />
    <meta name="theme-color" content="#0F766E" />
    <meta name="apple-mobile-web-app-capable" content="yes" />
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent" />
    <meta name="apple-mobile-web-app-title" content="KTipen" />
    <meta name="description" content="KTipen — Kasir Titik Penjualan, Aplikasi Kasir & Manajemen Usaha Multi-Tenant" />
    <link rel="icon" type="image/svg+xml" href="{{ request()->getBaseUrl() }}/favicon.svg" />
    <link rel="manifest" href="{{ request()->getBaseUrl() }}/manifest.json" />
    <title>KTipen — Kasir Titik Penjualan</title>

    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet" />

    <script>
      window.__KTIPEN_API_URL__ = '{{ request()->getBaseUrl() }}/api/v1';
      window.__KTIPEN_ECOSYSTEM__ = @json($ecosystem ?? null);
    </script>
    {!! \App\Core\Support\ViteAssets::render('index.html', request()->getBaseUrl()) !!}
  </head>
  <body class="bg-slate-50 antialiased font-sans select-none text-slate-900">
    <div id="root"></div>
  </body>
</html>
