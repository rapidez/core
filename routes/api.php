<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Rapidez\Core\Http\Controllers\GetSignedCheckoutController;
use Rapidez\Core\Http\Controllers\IndexController;
use Rapidez\Core\Http\Controllers\OrderController;
use Rapidez\Core\Http\Controllers\SearchController;
use Rapidez\Core\Http\Middleware\VerifyAdminToken;

Route::middleware('api')->prefix('api')->group(function () {
    Route::get('customer', fn () => auth('magento-customer')->user());

    Route::post('search', [SearchController::class, 'store'])
        ->middleware([
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
            'throttle:search-analytics',
        ]);

    Route::post('search/_msearch', [SearchController::class, 'customer'])->middleware('auth:magento-customer');

    Route::get('order', OrderController::class);

    Route::post('track/product/{productId}', [config('rapidez.routing.controllers.product'), 'track']);

    Route::get('product/{productId}/prices', [config('rapidez.routing.controllers.product'), 'prices'])->middleware('auth:magento-customer');

    Route::post('get-checkout-url', GetSignedCheckoutController::class)->middleware(VerifyAdminToken::class);

    Route::prefix('admin')->middleware(VerifyAdminToken::class)->group(function () {
        Route::match(['get', 'post'], 'cache/clear', fn () => Artisan::call('cache:clear'));
        Route::match(['get', 'post'], 'index/products', function (Request $request) {
            fastcgi_finish_request();
            Artisan::call('rapidez:index', [
                '--store' => $request->store ?: false,
            ]);
        });

        Route::post('index/{model}', [IndexController::class, 'store'])
            ->where('model', '[a-zA-Z0-9_]+');

        Route::delete('index/{model}', [IndexController::class, 'destroy'])
            ->where('model', '[a-zA-Z0-9_]+');
    });
});
