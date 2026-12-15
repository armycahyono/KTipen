<!DOCTYPE html>
<html lang="id">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="theme-color" content="#0D9488" />
    @php
      $storeTitle = !empty($storeMeta?->name)
        ? ($storeSubpage === 'reseller_register' ? 'Daftar Reseller — ' . $storeMeta->name : $storeMeta->name . ' — Toko Online SalamPOS')
        : ($storeSubpage === 'reseller_register' ? 'Pendaftaran Reseller — SalamPOS' : 'Toko Online — SalamPOS');
      $storeDesc = !empty($storeMeta?->tagline)
        ? $storeMeta->tagline
        : 'Belanja mudah dan cepat melalui Toko Online SalamPOS.';
    @endphp
    <meta name="description" content="{{ $storeDesc }}" />
    <link rel="icon" type="image/svg+xml" href="{{ request()->getBaseUrl() }}/favicon.svg" />
    <title>{{ $storeTitle }}</title>

    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet" />

    <script>
      window.__SALAMPOS_API_URL__ = '{{ request()->getBaseUrl() }}/api/v2';
      window.__SALAMPOS_ECOSYSTEM__ = @json($ecosystem ?? null);
    </script>
    {!! \App\Core\Support\ViteAssets::render('storefront.html', request()->getBaseUrl()) !!}
  </head>
  <body class="bg-slate-50 antialiased font-sans text-slate-900">
    <div id="root"></div>
  </body>
</html>
