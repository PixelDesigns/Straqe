<?php

declare(strict_types=1);

use App\Shop\Http\Controllers\CheckoutSettingsController;
use App\Shop\Http\Controllers\CouponController;
use App\Shop\Http\Controllers\CourierSettingsController;
use App\Shop\Http\Controllers\CustomerController;
use App\Shop\Http\Controllers\ImportController;
use App\Shop\Http\Controllers\InvoiceController;
use App\Shop\Http\Controllers\InvoicingSettingsController;
use App\Shop\Http\Controllers\OrderController;
use App\Shop\Http\Controllers\ParcelController;
use App\Shop\Http\Controllers\ProductController;
use App\Shop\Http\Controllers\ReviewController;
use App\Shop\Http\Controllers\ShopPagesController;
use App\Shop\Http\Controllers\ShopSettingsController;
use App\Shop\Http\Controllers\WithdrawalController;
use App\Shop\Shipping\DpdLists;
use App\Shop\Shipping\PickupPoints;
use Illuminate\Support\Facades\Route;

// Prefixed with config('cms.admin_path') by the Shop module's provider.
Route::middleware('auth')->prefix('shop')->name('shop.')->group(function (): void {
    Route::put('products/{product}', [ProductController::class, 'update'])->middleware('can:shop.products')->name('products.update');

    Route::middleware('can:shop.orders')->controller(OrderController::class)->prefix('orders')->name('orders.')->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('export/{carrier}', 'export')->whereIn('carrier', PickupPoints::CARRIERS)->name('export');
        Route::get('{order}', 'show')->name('show');
        Route::put('{order}', 'update')->name('update');
        Route::post('{order}/downloads', 'renewDownloads')->name('downloads');
    });

    Route::middleware('can:shop.orders')->controller(InvoiceController::class)->group(function (): void {
        Route::post('orders/{order}/invoice', 'issue')->name('invoices.issue');
        Route::post('invoices/{invoice}/cancel', 'cancel')->name('invoices.cancel');
        Route::post('invoices/{invoice}/pay', 'pay')->name('invoices.pay');
        Route::get('invoices/{invoice}/pdf', 'pdf')->name('invoices.pdf');
    });

    Route::middleware('can:shop.orders')->controller(ParcelController::class)->group(function (): void {
        Route::post('orders/{order}/parcels', 'store')->middleware('throttle:60,1')->name('parcels.store');
        Route::get('parcels/{parcel}/label', 'label')->name('parcels.label');
        Route::post('posting-lists', 'close')->middleware('throttle:10,1')->name('parcels.close');
        Route::get('posting-lists/{name}', 'list')->where('name', '[a-z]+-[0-9-]+\.pdf')->name('parcels.list');
    });

    Route::middleware('can:shop.settings')->controller(CourierSettingsController::class)->group(function (): void {
        Route::get('couriers', 'show')->name('couriers');
        Route::put('couriers', 'update')->name('couriers.update');
        Route::post('couriers/points/{country}', 'addPoints')->whereIn('country', DpdLists::LARGE)->middleware('throttle:20,1')->name('couriers.points.add');
        Route::delete('couriers/points/{country}', 'removePoints')->whereIn('country', DpdLists::LARGE)->name('couriers.points.remove');
    });

    Route::middleware('can:shop.settings')->controller(InvoicingSettingsController::class)->group(function (): void {
        Route::get('invoicing', 'show')->name('invoicing');
        Route::put('invoicing', 'update')->name('invoicing.update');
    });

    Route::middleware('can:shop.orders')->get('uploads/{upload}', [OrderController::class, 'upload'])->name('uploads.show');
    Route::middleware('can:shop.orders')->get('customers', [CustomerController::class, 'index'])->name('customers.index');

    Route::middleware('can:shop.orders')->controller(WithdrawalController::class)->group(function (): void {
        Route::get('withdrawals', 'index')->name('withdrawals.index');
        Route::put('withdrawals/{withdrawal}', 'update')->name('withdrawals.update');
    });

    Route::middleware('can:shop.settings')->controller(CheckoutSettingsController::class)->group(function (): void {
        Route::get('checkout', 'show')->name('checkout');
        Route::put('checkout', 'update')->name('checkout.update');
    });

    Route::middleware('can:shop.settings')->get('pages', [ShopPagesController::class, 'index'])->name('pages');

    Route::middleware('can:shop.products')->controller(ImportController::class)->group(function (): void {
        Route::get('import', 'index')->name('import.index');
        Route::post('import', 'store')->middleware('throttle:10,1')->name('import.store');
        Route::get('import/export', 'export')->name('import.export');
        Route::get('import/{import}', 'show')->name('import.show');
    });

    Route::middleware('can:shop.products')->controller(ReviewController::class)->prefix('reviews')->name('reviews.')->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('photos/{photo}', 'photo')->name('photo');
        Route::put('{review}/status', 'status')->name('status');
        Route::put('{review}/reply', 'reply')->name('reply');
        Route::delete('{review}', 'destroy')->name('destroy');
    });

    Route::middleware('can:shop.products')->controller(CouponController::class)->group(function (): void {
        Route::get('coupons', 'index')->name('coupons.index');
        Route::post('coupons', 'store')->name('coupons.store');
        Route::put('coupons/{coupon}', 'update')->name('coupons.update');
        Route::delete('coupons/{coupon}', 'destroy')->name('coupons.destroy');
    });

    Route::middleware('can:shop.settings')->controller(ShopSettingsController::class)->group(function (): void {
        Route::get('settings', 'show')->name('settings');
        Route::put('settings', 'update')->name('settings.update');
    });
});
