<!DOCTYPE html>
<html lang="id">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="theme-color" content="#115E59" />
    <meta name="description" content="KTipen Platform Console — Manajemen Tenant, Paket Langganan, Billing, dan Audit" />
    <link rel="icon" type="image/svg+xml" href="{{ request()->getBaseUrl() }}/favicon.svg" />
    <title>KTipen — Platform Console</title>

    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet" />

    <script>
      window.__KTIPEN_API_URL__ = '{{ request()->getBaseUrl() }}/api/v1';
      window.__KTIPEN_ECOSYSTEM__ = @json($ecosystem ?? null);
      window.__KTIPEN_TOKEN_KEY__ = 'ktipen_console_token';
      window.__KTIPEN_USER_KEY__ = 'ktipen_console_user';
    </script>
    {!! \App\Core\Support\ViteAssets::render('console.html', request()->getBaseUrl()) !!}
  </head>
  <body class="bg-slate-100 antialiased font-sans text-slate-900">
    <div id="root"></div>
  </body>
</html>
