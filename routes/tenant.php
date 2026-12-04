<?php

declare(strict_types=1);

use App\Http\Controllers\Storefront\AuthController as StorefrontAuthController;
use App\Http\Controllers\Storefront\CartController;
use App\Http\Controllers\Storefront\CheckoutController;
use App\Http\Controllers\Storefront\OrderController;
use App\Http\Middleware\InitializeActiveTenant;
use App\Http\Controllers\PublicSiteController;
use App\Http\Controllers\StorefrontCatalogueController;
use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Controllers\TenantAssetsController;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

Route::middlewareGroup('tenant.runtime', [
    PreventAccessFromCentralDomains::class,
    InitializeActiveTenant::class,
]);

TenantAssetsController::$tenancyMiddleware = 'tenant.runtime';

Route::get('/', [PublicSiteController::class, 'home'])->middleware('web')->name('public.home');
Route::get('/products/{slug}', [PublicSiteController::class, 'product'])
    ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')
    ->middleware('web')->name('tenant.products.show');
// The catalogue (STORE.md §2). Like the product page, the controller starts tenancy itself so a
// missing category or collection renders the store-styled 404.
Route::get('/shop', [StorefrontCatalogueController::class, 'shop'])->middleware('web')->name('tenant.shop');
Route::get('/shop/{path}', [StorefrontCatalogueController::class, 'category'])
    ->where('path', '[a-z0-9]+(?:-[a-z0-9]+)*(?:/[a-z0-9]+(?:-[a-z0-9]+)*){0,3}')
    ->middleware('web')->name('tenant.shop.category');
Route::get('/collections/{slug}', [StorefrontCatalogueController::class, 'collection'])
    ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')
    ->middleware('web')->name('tenant.collections.show');
Route::get('/search', [StorefrontCatalogueController::class, 'search'])->middleware('web')->name('tenant.search');
Route::get('/work/{slug}', [PublicSiteController::class, 'project'])
    ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')
    ->middleware('web')->name('tenant.projects.show');

Route::middleware(['web', 'tenant.runtime'])->prefix('account')->group(function () {
    Route::get('/login', [StorefrontAuthController::class, 'showLogin'])->name('storefront.login');
    Route::post('/login', [StorefrontAuthController::class, 'login']);
    Route::get('/register', [StorefrontAuthController::class, 'showRegister'])->name('storefront.register');
    Route::post('/register', [StorefrontAuthController::class, 'register']);
    Route::post('/logout', [StorefrontAuthController::class, 'logout'])->name('storefront.logout');
    Route::get('/', [StorefrontAuthController::class, 'account'])->name('storefront.account');
    Route::get('/orders', [OrderController::class, 'index'])->name('storefront.orders');
    Route::get('/orders/{orderNumber}', [OrderController::class, 'show'])->name('storefront.order.show');
    Route::post('/orders/{orderNumber}/review', [OrderController::class, 'submitReview'])->name('storefront.order.review');
});

Route::middleware(['web', 'tenant.runtime'])->group(function () {
    Route::get('/cart', [CartController::class, 'index'])->name('storefront.cart');
    Route::post('/cart/add', [CartController::class, 'add'])->name('storefront.cart.add');
    Route::patch('/cart/items/{itemId}', [CartController::class, 'update'])->whereNumber('itemId')->name('storefront.cart.update');
    Route::delete('/cart/items/{itemId}', [CartController::class, 'remove'])->whereNumber('itemId')->name('storefront.cart.remove');
    Route::get('/checkout', [CheckoutController::class, 'show'])->name('storefront.checkout');
    Route::post('/checkout', [CheckoutController::class, 'placeOrder'])->name('storefront.checkout.place');
    Route::get('/order/{orderNumber}/confirmation', [OrderController::class, 'confirmation'])->name('storefront.order.confirmation');
});

// Page-builder pages. Keep this last: every fixed path above (and every central route, which is
// registered earlier) wins over a page slug; App\Site\PageSlugs reserves those words.
Route::get('/{slug}', [PublicSiteController::class, 'page'])
    ->where('slug', \App\Site\PageSlugs::PATTERN)
    ->middleware('web')->name('public.page');
