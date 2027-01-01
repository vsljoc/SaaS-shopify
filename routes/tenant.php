<?php

declare(strict_types=1);

use App\Http\Controllers\Storefront\AccountController;
use App\Http\Controllers\Storefront\AuthController as StorefrontAuthController;
use App\Http\Controllers\Storefront\PasswordResetController;
use App\Http\Controllers\Storefront\CartController;
use App\Http\Controllers\Storefront\CheckoutController;
use App\Http\Controllers\Storefront\LeadController;
use App\Http\Controllers\Storefront\OrderController;
use App\Http\Controllers\Storefront\PaymentController;
use App\Http\Controllers\Storefront\PaymentWebhookController;
use App\Http\Middleware\InitializeActiveTenant;
use App\Http\Controllers\PublicSiteController;
use App\Http\Controllers\HotelPublicController;
use App\Http\Controllers\PublicCustomCodeController;
use App\Http\Controllers\StorefrontCatalogueController;
use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Controllers\TenantAssetsController;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

Route::middlewareGroup('tenant.runtime', [
    PreventAccessFromCentralDomains::class,
    InitializeActiveTenant::class,
    \App\Http\Middleware\StorefrontSessionGuard::class,
]);

TenantAssetsController::$tenancyMiddleware = 'tenant.runtime';

Route::get('/', [PublicSiteController::class, 'home'])->middleware('web')->name('public.home');
Route::get('/stays', [HotelPublicController::class, 'home'])->middleware(['web', 'tenant.runtime'])->name('hotel.stays');
Route::get('/_custom-code/{kind}/{pageId?}', PublicCustomCodeController::class)
    ->whereIn('kind', ['css', 'js'])->whereNumber('pageId')
    ->middleware(['web', 'tenant.runtime'])->name('public.custom-code');
Route::post('/booking-requests', [HotelPublicController::class, 'booking'])
    ->middleware(['web', 'tenant.runtime', 'throttle:8,1'])->name('hotel.bookings.store');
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
    // Saved addresses, settings, deleting the account (design/notes/ACCOUNT.md).
    Route::get('/saved', [\App\Http\Controllers\Storefront\WishlistController::class, 'index'])->name('storefront.wishlist');
    Route::post('/saved', [\App\Http\Controllers\Storefront\WishlistController::class, 'store'])->middleware('throttle:60,1')->name('storefront.wishlist.store');
    Route::delete('/saved/{productId}', [\App\Http\Controllers\Storefront\WishlistController::class, 'destroy'])->whereNumber('productId')->name('storefront.wishlist.destroy');
    Route::get('/addresses', [AccountController::class, 'addresses'])->name('storefront.addresses');
    Route::get('/addresses/new', [AccountController::class, 'create'])->name('storefront.addresses.create');
    Route::post('/addresses', [AccountController::class, 'store'])->middleware('throttle:30,1')->name('storefront.addresses.store');
    Route::get('/addresses/{addressId}/edit', [AccountController::class, 'edit'])->whereNumber('addressId')->name('storefront.addresses.edit');
    Route::put('/addresses/{addressId}', [AccountController::class, 'update'])->whereNumber('addressId')->middleware('throttle:30,1')->name('storefront.addresses.update');
    Route::delete('/addresses/{addressId}', [AccountController::class, 'destroy'])->whereNumber('addressId')->name('storefront.addresses.destroy');
    Route::post('/addresses/{addressId}/default', [AccountController::class, 'makeDefault'])->whereNumber('addressId')->name('storefront.addresses.default');
    Route::get('/settings', [AccountController::class, 'settings'])->name('storefront.settings');
    Route::put('/settings/profile', [AccountController::class, 'updateProfile'])->middleware('throttle:20,1')->name('storefront.settings.profile');
    Route::put('/settings/email', [AccountController::class, 'updateEmail'])->middleware('throttle:10,1')->name('storefront.settings.email');
    Route::put('/settings/password', [AccountController::class, 'updatePassword'])->middleware('throttle:10,1')->name('storefront.settings.password');
    Route::delete('/', [AccountController::class, 'destroyAccount'])->middleware('throttle:5,1')->name('storefront.account.destroy');
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('storefront.password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:5,1')->name('storefront.password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->where('token', '[A-Za-z0-9]{20,100}')->name('storefront.password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:10,1')->name('storefront.password.update');
    Route::get('/orders/{orderNumber}', [OrderController::class, 'show'])->name('storefront.order.show');
    Route::get('/orders/{orderNumber}/invoice', [OrderController::class, 'invoice'])->name('storefront.order.invoice');
    Route::post('/orders/{orderNumber}/review', [OrderController::class, 'submitReview'])->name('storefront.order.review');
});

// Payment provider webhooks: no session or CSRF; the store's webhook secret signs them.
Route::post('/webhooks/payments/{provider}', PaymentWebhookController::class)
    ->middleware(['tenant.runtime', 'throttle:120,1'])->whereIn('provider', \App\Models\Tenant\Order::ONLINE_METHODS)->name('storefront.webhooks.payments');
// Paytm sends the shopper back with a form: no session or CSRF; Paytm's signature is checked instead.
Route::post('/order/{orderNumber}/pay/paytm', [PaymentController::class, 'paytm'])
    ->middleware(['tenant.runtime', 'throttle:60,1'])->name('storefront.order.pay.paytm');

Route::middleware(['web', 'tenant.runtime'])->group(function () {
    Route::get('/cart', [CartController::class, 'index'])->name('storefront.cart');
    Route::post('/cart/add', [CartController::class, 'add'])->name('storefront.cart.add');
    Route::patch('/cart/items/{itemId}', [CartController::class, 'update'])->whereNumber('itemId')->name('storefront.cart.update');
    Route::delete('/cart/items/{itemId}', [CartController::class, 'remove'])->whereNumber('itemId')->name('storefront.cart.remove');
    Route::get('/checkout', [CheckoutController::class, 'show'])->name('storefront.checkout');
    Route::post('/checkout', [CheckoutController::class, 'placeOrder'])->name('storefront.checkout.place');
    Route::get('/order/{orderNumber}/confirmation', [OrderController::class, 'confirmation'])->name('storefront.order.confirmation');
    // Pricing and online payment (design/notes/PAYMENTS.md).
    Route::get('/checkout/quote', [CheckoutController::class, 'quote'])->middleware('throttle:120,1')->name('storefront.checkout.quote');
    Route::get('/order/{orderNumber}/pay', [PaymentController::class, 'show'])->name('storefront.order.pay');
    Route::post('/order/{orderNumber}/pay/start', [PaymentController::class, 'start'])->middleware('throttle:20,1')->name('storefront.order.pay.start');
    Route::post('/order/{orderNumber}/pay/razorpay', [PaymentController::class, 'razorpay'])->middleware('throttle:20,1')->name('storefront.order.pay.razorpay');
    Route::get('/order/{orderNumber}/pay/stripe', [PaymentController::class, 'stripe'])->middleware('throttle:20,1')->name('storefront.order.pay.stripe');
    Route::get('/order/{orderNumber}/pay/phonepe', [PaymentController::class, 'phonepe'])->middleware('throttle:20,1')->name('storefront.order.pay.phonepe');
    Route::get('/order/{orderNumber}/pay/paytm', [PaymentController::class, 'paytmBack'])->middleware('throttle:20,1')->name('storefront.order.pay.paytm.back');
    Route::post('/order/{orderNumber}/pay/switch', [PaymentController::class, 'switch'])->middleware('throttle:20,1')->name('storefront.order.pay.switch');
    Route::post('/order/{orderNumber}/cancel', [PaymentController::class, 'cancel'])->middleware('throttle:10,1')->name('storefront.order.cancel');
});

// Site forms (Contact, Sign-up, Stay enquiry): design/notes/LEADS.md. The page and section ids name
// the form; LeadService reads everything else from that published section.
// Also on the platform's own address, for the forms of its own website (App\Services\OwnSite).
Route::post('/forms/{pageId}/{sectionId}', [LeadController::class, 'store'])
    ->middleware(['web', \App\Http\Middleware\InitializeSiteOrOwn::class, \App\Http\Middleware\StorefrontSessionGuard::class, 'throttle:5,1'])
    ->whereNumber('pageId')->where('sectionId', '[A-Za-z0-9_-]{1,40}')
    ->name('tenant.leads.store');

// The blog of a site, and of the platform's own website.
Route::middleware(['web', \App\Http\Middleware\InitializeSiteOrOwn::class])->controller(\App\Http\Controllers\Storefront\BlogController::class)->group(function () {
    Route::get('/blog', 'index')->name('tenant.blog');
    Route::get('/blog/{slug}', 'show')->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')->name('tenant.blog.show');
});

// Every page visitors can open, for search engines. Answers on every host.
Route::get('/sitemap.xml', \App\Http\Controllers\SitemapController::class)->middleware('throttle:60,1')->name('public.sitemap');

// Page-builder pages. Keep this last: every fixed path above (and every central route, which is
// registered earlier) wins over a page slug; App\Site\PageSlugs reserves those words.
Route::get('/{slug}', [PublicSiteController::class, 'page'])
    ->where('slug', \App\Site\PageSlugs::PATTERN)
    ->middleware('web')->name('public.page');

// Longer addresses nothing answers to, from a site somebody had before: it may have moved.
Route::fallback([PublicSiteController::class, 'lost'])->middleware('web')->name('public.lost');
