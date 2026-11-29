<?php

use App\Http\Controllers\Auth\AccountController;
use App\Http\Controllers\Auth\InvitationController;
use App\Http\Controllers\Auth\RecoveryController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\OtpController;
use App\Http\Controllers\Platform\ShopController;
use App\Http\Controllers\ProductMediaController;
use App\Http\Controllers\Shop\CatalogController;
use App\Http\Controllers\Shop\CatalogImportController;
use App\Http\Controllers\Shop\DirectoryResourceController;
use App\Http\Controllers\Shop\InventoryController;
use App\Http\Controllers\Shop\PortalController;
use App\Http\Controllers\Shop\ReceiptController;
use App\Http\Controllers\Shop\ReturnsController;
use App\Http\Controllers\Shop\SalesController;
use App\Http\Controllers\Shop\ShopRecordsController;
use App\Http\Controllers\Shop\StaffController;
use App\Http\Controllers\Shop\StockCountController;
use Illuminate\Support\Facades\Route;

Route::get('/media/products/{id}', [ProductMediaController::class, 'publicImage'])->whereNumber('id')->name('public.product-image');

Route::get('/', [HomeController::class, 'index'])->name('home');

Route::get('/shops/{shop}', [HomeController::class, 'profile'])->whereNumber('shop')->name('directory.shop');
Route::get('/shops/{shop}/products/{item}', [HomeController::class, 'profile'])->whereNumber(['shop', 'item'])->name('directory.product');

Route::post('/otp/send', [OtpController::class, 'send'])->middleware('throttle:otp.send')->name('otp.send');
Route::post('/otp/verify', [OtpController::class, 'verify'])->middleware('throttle:otp.verify')->name('otp.verify');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [SessionController::class, 'create'])->name('login');
    Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:account.login');
    Route::get('/forgot-password', [RecoveryController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [RecoveryController::class, 'store'])->middleware('throttle:account.recovery');
    Route::get('/reset-password', [RecoveryController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [RecoveryController::class, 'update'])->middleware('throttle:account.reset');
});
Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');
    Route::get('/account/verify-email', [AccountController::class, 'verification'])->name('verification.notice');
    Route::post('/account/verification-code', [AccountController::class, 'send'])->middleware('throttle:otp.send')->name('verification.send');
    Route::post('/account/verify-email', [AccountController::class, 'verify'])->middleware('throttle:otp.verify')->name('verification.verify');
    Route::get('/account', [AccountController::class, 'show'])->middleware('verified')->name('account.show');
});

Route::middleware('guest')->group(function (): void {
    Route::get('/invitation', [InvitationController::class, 'show'])->name('invitation.show');
    Route::post('/invitation', [InvitationController::class, 'store'])->middleware('throttle:account.reset')->name('invitation.accept');
});
Route::middleware(['auth', 'verified', 'platform', 'can:platform.tenants.manage'])->prefix('platform')->name('platform.')->group(function (): void {
    Route::get('/', [ShopController::class, 'overview'])->name('overview');
    Route::get('/plans', [ShopController::class, 'tiers'])->name('plans');
    Route::get('/activity', [ShopController::class, 'activity'])->name('activity');
});

Route::prefix('platform/shops')->name('platform.shops.')->middleware(['auth', 'verified', 'platform', 'can:platform.tenants.manage'])->group(function (): void {
    Route::get('/', [ShopController::class, 'index'])->name('index');
    Route::get('/create', [ShopController::class, 'create'])->name('create');
    Route::post('/', [ShopController::class, 'store'])->name('store')->middleware('throttle:administration.write');
    Route::get('/{tenant}', [ShopController::class, 'show'])->name('show');
    Route::post('/{tenant}/status', [ShopController::class, 'status'])->name('status')->middleware('throttle:administration.write');
    Route::post('/{tenant}/plan', [ShopController::class, 'plan'])->name('plan')->middleware('throttle:administration.write');
    Route::post('/{tenant}/owner-invitation', [ShopController::class, 'invitation'])->name('invitation')->middleware('throttle:administration.write');
});
Route::prefix('shop')->name('shop.')->middleware(['auth', 'verified', 'tenant'])->group(function (): void {
    Route::get('/', [PortalController::class, 'index'])->name('home');
    Route::get('/settings/returns', [ReturnsController::class, 'settings'])->name('returns.settings');
    Route::post('/settings/returns', [ReturnsController::class, 'save']);
    Route::get('/returns', [ReturnsController::class, 'index'])->name('returns.index');
    Route::post('/returns/{action}/{id}', [ReturnsController::class, 'act'])->whereIn('action', ['request', 'edit', 'approve', 'post'])->whereNumber('id');
    Route::controller(ShopRecordsController::class)->group(function (): void {
        Route::get('/customers', 'customers')->name('customers.index');
        Route::get('/customers/lookup', 'customers')->name('customers.lookup');
        Route::get('/customers/export', 'customers')->name('customers.export');
        Route::post('/customers/{id?}', 'customer')->whereNumber('id');
        Route::get('/expenses', 'expenses')->name('expenses.index');
        Route::post('/expenses/{id?}', 'expense')->whereNumber('id');
        Route::get('/reports', 'reports')->name('reports.index');
        Route::get('/reports/export', 'reports')->name('reports.export');
    });
    Route::prefix('sales')->name('sales.')->controller(SalesController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/lookup', 'lookup')->name('lookup');
        Route::post('/quote', 'quote')->name('quote');
        Route::post('/checkout', 'post')->name('post');
        Route::get('/drawer/{id}', 'entries')->whereNumber('id')->name('entries');
        Route::post('/drawer/{action}', 'drawer')->whereIn('action', ['till.create', 'cash.open', 'cash.close', 'cash.review', 'cash.in', 'cash.out'])->name('drawer');
        Route::get('/{id}', 'receipt')->whereNumber('id')->name('receipt');
    });
    Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
    Route::get('/inventory/{product}', [InventoryController::class, 'show'])->name('inventory.show');
    Route::get('/stock-movements', [InventoryController::class, 'movements'])->name('movements.index');
    Route::get('/receipts', [ReceiptController::class, 'index'])->name('receipts.index');
    Route::get('/receipts/create', [ReceiptController::class, 'create'])->name('receipts.create');
    Route::post('/receipts', [ReceiptController::class, 'store'])->name('receipts.store')->middleware('throttle:administration.write');
    Route::get('/receipts/lookup/{kind}', [ReceiptController::class, 'lookup'])->whereIn('kind', ['products', 'suppliers'])->name('receipts.lookup');
    Route::get('/receipts/{receipt}/edit', [ReceiptController::class, 'edit'])->name('receipts.edit');
    Route::patch('/receipts/{receipt}', [ReceiptController::class, 'update'])->name('receipts.update')->middleware('throttle:administration.write');
    Route::post('/receipts/{receipt}/cancel', [ReceiptController::class, 'cancel'])->name('receipts.cancel')->middleware('throttle:administration.write');
    Route::get('/receipts/{receipt}', [ReceiptController::class, 'show'])->name('receipts.show');
    Route::post('/receipts/{receipt}/post', [ReceiptController::class, 'post'])->name('receipts.post')->middleware('throttle:administration.write');
    Route::get('/stock-counts', [StockCountController::class, 'index'])->name('counts.index');
    Route::post('/stock-counts', [StockCountController::class, 'store'])->name('counts.store')->middleware('throttle:administration.write');
    Route::get('/stock-counts/{count}', [StockCountController::class, 'show'])->name('counts.show');
    Route::post('/stock-counts/{count}/submit', [StockCountController::class, 'submit'])->name('counts.submit')->middleware('throttle:administration.write');
    Route::post('/stock-counts/{count}/review', [StockCountController::class, 'review'])->name('counts.review')->middleware('throttle:administration.write');
    Route::get('/settings', [PortalController::class, 'edit'])->name('settings');
    Route::patch('/settings', [PortalController::class, 'update'])->name('settings.update')->middleware('throttle:administration.write');
    Route::get('/staff', [StaffController::class, 'index'])->name('staff.index');
    Route::post('/staff', [StaffController::class, 'store'])->name('staff.store')->middleware('throttle:administration.write');
    Route::patch('/staff/{staff}', [StaffController::class, 'update'])->name('staff.update')->middleware('throttle:administration.write');
    Route::post('/staff/{staff}/invitation', [StaffController::class, 'invitation'])->name('staff.invitation')->middleware('throttle:administration.write');
    Route::prefix('products')->name('products.')->controller(CatalogController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store')->middleware('throttle:administration.write');
        Route::get('/{product}', 'show')->name('show');
        Route::get('/{product}/label', 'label')->name('label');
        Route::get('/{product}/preview', 'preview')->name('preview');
        Route::patch('/{product}/publication', 'publication')->name('publication')->middleware('throttle:administration.write');
        Route::get('/{product}/edit', 'edit')->name('edit');
        Route::patch('/{product}', 'update')->name('update')->middleware('throttle:administration.write');
        Route::post('/{product}/lifecycle', 'lifecycle')->name('lifecycle')->middleware('throttle:administration.write');
        Route::get('/{product}/image', [ProductMediaController::class, 'show'])->name('image');
        Route::post('/{product}/image', [ProductMediaController::class, 'store'])->name('image.store')->middleware('throttle:administration.write');
        Route::delete('/{product}/image', [ProductMediaController::class, 'destroy'])->name('image.delete')->middleware('throttle:administration.write');
    });
    foreach (['categories' => 'category', 'suppliers' => 'supplier'] as $path => $parameter) {
        Route::prefix($path)->name($path.'.')->controller(DirectoryResourceController::class)->group(function () use ($parameter): void {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store')->middleware('throttle:administration.write');
            Route::patch('/{'.$parameter.'}', 'update')->name('update')->middleware('throttle:administration.write');
            Route::post('/{'.$parameter.'}/lifecycle', 'lifecycle')->name('lifecycle')->middleware('throttle:administration.write');
        });
    }
    Route::prefix('catalog-imports')->name('imports.')->controller(CatalogImportController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/template', 'download')->name('template');
        Route::get('/export', 'download')->name('export');
        Route::post('/preview', 'preview')->name('preview')->middleware('throttle:administration.write');
        Route::post('/{preview}/commit', 'commit')->name('commit')->middleware('throttle:administration.write');
    });

});
