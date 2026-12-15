<?php

use App\Core\Api\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $trustedProxies = env('TRUSTED_PROXIES');
        $middleware->trustProxies(
            at: $trustedProxies
                ? array_map('trim', explode(',', (string) $trustedProxies))
                : null
        );
        $middleware->redirectGuestsTo(fn (Request $request) => null);
        $middleware->alias([
            'tenant' => \App\Core\Tenancy\IdentifyTenant::class,
            'branch' => \App\Core\Tenancy\EnforceBranchScope::class,
            'role' => \App\Core\Authorization\EnsureTenantRole::class,
            'feature' => \App\Core\Authorization\EnsureTenantFeature::class,
        ]);

        // Tolak header X-Tenant-ID yang menunjuk tenant di luar keanggotaan user
        $middleware->api(prepend: [
            \App\Core\Tenancy\ValidateTenantHeader::class,
        ]);
        $middleware->append(\App\Core\Http\Middleware\SecurityHeaders::class);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return ApiResponse::error(
                    title: 'Validasi Data Gagal',
                    message: 'Beberapa parameter yang diberikan tidak valid.',
                    statusCode: 422,
                    errorCode: 'ERR_VALIDATION_FAILED',
                    errors: $e->errors()
                );
            }
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return ApiResponse::error(
                    title: 'Otentikasi Diperlukan',
                    message: 'Sesi login tidak valid atau token otentikasi telah kadaluarsa.',
                    statusCode: 401,
                    errorCode: 'ERR_UNAUTHENTICATED'
                );
            }
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return ApiResponse::error(
                    title: 'Sumber Daya Tidak Ditemukan',
                    message: 'Endpoint atau data yang diminta tidak ditemukan.',
                    statusCode: 404,
                    errorCode: 'ERR_NOT_FOUND'
                );
            }
        });

        $exceptions->render(function (Throwable $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                $statusCode = ($e instanceof HttpExceptionInterface) ? $e->getStatusCode() : 500;
                $message = config('app.debug') ? $e->getMessage() : 'Terjadi kesalahan sistem internal.';

                return ApiResponse::error(
                    title: ($statusCode >= 500) ? 'Kesalahan Server Internal' : 'Permintaan Gagal',
                    message: $message,
                    statusCode: $statusCode,
                    errorCode: ($statusCode >= 500) ? 'ERR_INTERNAL_SERVER' : 'ERR_REQUEST_FAILED'
                );
            }
        });
    })->create();
