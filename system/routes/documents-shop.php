<?php

declare(strict_types=1);

use App\Documents\Shop\Http\GapController;
use App\Documents\Shop\Http\ProductLinkController;
use Illuminate\Support\Facades\Route;

// The documents of the products: only while the shop is on too (Documents\Shop\ShopDocuments).
Route::middleware('auth')->name('documents.')->group(function (): void {
    Route::controller(GapController::class)->prefix('document-gaps')->group(function (): void {
        Route::get('/', 'show')->middleware('can:entries.document.view')->name('gaps');
        Route::get('export', 'export')->middleware('can:entries.document.view')->name('gaps.export');
        Route::post('requirements', 'store')->middleware('can:entries.document.publish')->name('requirements.store');
        Route::delete('requirements/{requirement}', 'destroy')->middleware('can:entries.document.publish')->name('requirements.destroy');
    });

    Route::controller(ProductLinkController::class)->group(function (): void {
        Route::post('documents/{document}/products', 'store')->name('products.store');
        Route::delete('documents/{document}/products/{link}', 'destroy')->name('products.destroy');
        Route::post('documents/{document}/notices', 'notify')->middleware('throttle:10,1')->name('notices');
        Route::post('product-documents/{product}', 'storeFor')->name('products.store-for');
        Route::delete('product-documents/{product}/{link}', 'destroyFor')->name('products.destroy-for');
        Route::get('product-documents/{product}/qr', 'qr')->name('products.qr');
    });
});
