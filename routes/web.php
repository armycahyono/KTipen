<?php

use App\Core\Tenancy\EcosystemResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| KTipen Web Client Routes
|--------------------------------------------------------------------------
| 1. Platform Console : console.{base_domain} atau /platform
| 2. Aplikasi POS     : app.{base_domain} atau default path
*/

Route::get('/{any?}', function (Request $request, EcosystemResolver $resolver) {
    $resolved = $resolver->resolve($request);
    $ecosystem = $resolved['ecosystem'];

    if ($ecosystem === 'console') {
        return view('console', [
            'ecosystem' => $resolved,
        ]);
    }

    return view('pos', [
        'ecosystem' => $resolved,
    ]);
})->where('any', '^(?!api|up).*$');
