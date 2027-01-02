<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\WorkspaceInvitationController;
use App\Http\Controllers\BillingPlanController;
use App\Http\Controllers\PlatformTemplateController;
use App\Http\Controllers\TemplateCategoryController;
use App\Http\Controllers\HotelAdminController;
use App\Http\Controllers\PlatformShippingController;
use App\Http\Controllers\StoreShippingController;
use App\Http\Controllers\PlatformWebhookController;
use App\Http\Controllers\SiteEditorController;
use App\Http\Controllers\SiteCustomCodeController;
use App\Http\Controllers\SiteMediaController;
use App\Http\Controllers\SiteLeadController;
use App\Http\Controllers\SitePreviewController;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Controllers\SiteCategoryController;
use App\Http\Controllers\SiteCollectionController;
use App\Http\Controllers\SiteProductController;
use App\Http\Controllers\SiteProjectController;
use App\Http\Controllers\AccountSettingsController;
use App\Http\Controllers\WalletController;
use App\Http\Controllers\PlatformWalletController;
use App\Http\Controllers\SiteEmailSettingsController;
use App\Http\Controllers\EditorAiController;
use App\Http\Controllers\PlatformEditorAiController;
use App\Http\Controllers\StoreOrderController;
use App\Http\Controllers\StorePaymentSettingsController;
use App\Http\Controllers\TemplatePreviewController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

// Buying a plan before there is an account. Every customer's store has a /cart and a /checkout of its own (routes/tenant.php),
// so these two answer on the platform's own names only.
Route::domain('{platform}')->where(['platform' => implode('|', array_map(static fn (string $d): string => preg_quote($d), config('tenancy.central_domains')))])
    ->controller(\App\Http\Controllers\SalesCartController::class)->group(function () {
        Route::get('/cart', 'show')->middleware('throttle:120,1,sales-cart')->name('sales.cart');
        Route::post('/cart', 'update')->middleware('throttle:60,1,sales-cart-change')->name('sales.cart.update');
        Route::get('/checkout', 'checkout')->middleware('throttle:60,1,sales-checkout')->name('sales.checkout');
    });

Route::middleware('central')->group(function () {
    Route::prefix('/widget')->withoutMiddleware([
        \Illuminate\Cookie\Middleware\EncryptCookies::class,
        \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        ValidateCsrfToken::class,
        \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class,
    ])->group(function () {
        Route::get('/{deployment}', [\App\Http\Controllers\AiWidgetController::class, 'frame'])->whereUuid('deployment')->middleware('throttle:60,1')->name('ai.widget.frame');
        Route::get('/{deployment}/launcher', [\App\Http\Controllers\AiWidgetController::class, 'launcher'])->whereUuid('deployment')->middleware('throttle:240,1,chat-launcher')->name('ai.widget.launcher');
        Route::middleware([\App\Http\Middleware\WidgetTransport::class])->group(function () {
            Route::post('/{deployment}/session', [\App\Http\Controllers\AiWidgetController::class, 'session'])->whereUuid('deployment')->middleware('throttle:20,1')->name('ai.widget.session');
            Route::post('/{deployment}/message', [\App\Http\Controllers\AiWidgetController::class, 'message'])->whereUuid('deployment')->middleware('throttle:20,1')->name('ai.widget.message');
            // Saved chats. Separate counters per action, per visitor address.
            Route::prefix('/{deployment}/chat')->whereUuid('deployment')->name('ai.widget.chat.')->group(function () {
                Route::post('/start', [\App\Http\Controllers\AiWidgetController::class, 'chatStart'])->middleware('throttle:12,1,chat-start')->name('start');
                Route::post('/poll', [\App\Http\Controllers\AiWidgetController::class, 'chatPoll'])->middleware('throttle:240,1,chat-read')->name('poll');
                Route::post('/send', [\App\Http\Controllers\AiWidgetController::class, 'chatSend'])->middleware('throttle:40,1,chat-send')->name('send');
                Route::post('/details', [\App\Http\Controllers\AiWidgetController::class, 'chatDetails'])->middleware('throttle:20,1,chat-other')->name('details');
                Route::post('/person', [\App\Http\Controllers\AiWidgetController::class, 'chatPerson'])->middleware('throttle:20,1,chat-other')->name('person');
                Route::post('/forget', [\App\Http\Controllers\AiWidgetController::class, 'chatForget'])->middleware('throttle:20,1,chat-other')->name('forget');
                Route::post('/booking', [\App\Http\Controllers\AiWidgetController::class, 'chatBooking'])->middleware('throttle:10,1,chat-booking')->name('booking');
            });
        });
    });

    // Booking API v1: a workspace key, no cookies or session. Each route needs its own right on the key.
    Route::prefix('/api/v1')->name('api.calendar.')->withoutMiddleware([
        \Illuminate\Cookie\Middleware\EncryptCookies::class,
        \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        ValidateCsrfToken::class,
        \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class,
    ])->middleware([ForceJsonResponse::class, 'throttle:600,1,cal-api-ip'])->group(function () {
        $api = \App\Http\Controllers\CalendarApiController::class;
        $key = \App\Http\Middleware\CalendarApiKey::class;
        Route::get('/event-types', [$api, 'eventTypes'])->middleware($key.':event_types:read')->name('event-types');
        Route::get('/event-types/{id}/slots', [$api, 'slots'])->whereNumber('id')->middleware($key.':event_types:read')->name('slots');
        Route::get('/bookings', [$api, 'index'])->middleware($key.':bookings:read')->name('bookings');
        Route::get('/bookings/{uid}', [$api, 'show'])->whereUuid('uid')->middleware($key.':bookings:read')->name('bookings.show');
        Route::post('/bookings', [$api, 'store'])->middleware($key.':bookings:write')->name('bookings.store');
        Route::post('/bookings/{uid}/cancel', [$api, 'cancel'])->whereUuid('uid')->middleware($key.':bookings:write')->name('bookings.cancel');
        Route::post('/bookings/{uid}/reschedule', [$api, 'reschedule'])->whereUuid('uid')->middleware($key.':bookings:write')->name('bookings.reschedule');
        Route::get('/analytics/calendar', [$api, 'analytics'])->middleware($key.':analytics:read')->name('analytics');
    });

    // A customer's own AI app builds their sites here (design/notes/MCP.md): their key or sign-in, no cookies or session.
    Route::withoutMiddleware([
        \Illuminate\Cookie\Middleware\EncryptCookies::class,
        \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        ValidateCsrfToken::class,
        \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class,
    ])->group(function () {
        // Wide limits for an address: hosted AI apps send the requests of all their users from a few of them.
        Route::middleware(['throttle:1200,1,mcp-ip', \App\Http\Middleware\McpKey::class])->group(function () {
            // McpKey says itself where to sign in; the package would replace that with an answer of its own.
            \Laravel\Mcp\Facades\Mcp::web('/mcp', \App\Mcp\SiteBuilderServer::class)->withoutMiddleware(\Laravel\Mcp\Server\Middleware\AddWwwAuthenticateHeader::class)->name('api.mcp');
        });
        // How an app finds out where to sign in, and trades the approval (mcp.authorize) for tokens.
        $signIn = \App\Http\Controllers\McpTokenController::class;
        Route::middleware('throttle:600,1,mcp-sign-in')->group(function () use ($signIn) {
            Route::get('/.well-known/oauth-protected-resource/mcp', [$signIn, 'resource'])->name('api.mcp.resource');
            Route::get('/.well-known/oauth-protected-resource', [$signIn, 'resource'])->name('api.mcp.resource.root');
            Route::get('/.well-known/oauth-authorization-server', [$signIn, 'server'])->name('api.mcp.server');
            Route::post('/oauth/token', [$signIn, 'token'])->name('api.mcp.token');
            Route::post('/oauth/revoke', [$signIn, 'revoke'])->name('api.mcp.revoke');
        });
        Route::post('/oauth/register', [$signIn, 'register'])->middleware('throttle:20,1,mcp-register')->name('api.mcp.register');
    });

    // eBay tells us here that somebody closed their account. Its signature is the credential; the GET proves that the address is ours.
    Route::match(['get', 'post'], '/webhooks/ebay-account-deletion', \App\Http\Controllers\EbayAccountDeletionController::class)
        ->withoutMiddleware([
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            ValidateCsrfToken::class,
            \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class,
        ])->middleware('throttle:1200,1,ebay-notices')->name('marketplaces.ebay.deletion');

    // Shopify's notices to our app: three about privacy, and one when a store removes the app. Its signature is the credential.
    Route::post('/webhooks/shopify', \App\Http\Controllers\ShopifyNoticeController::class)
        ->withoutMiddleware([
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            ValidateCsrfToken::class,
            \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class,
        ])->middleware('throttle:1200,1,shopify-notices')->name('marketplaces.shopify.notices');

    // A store comes from Shopify, and its owner may not be signed in here yet: Shopify wants its own "Agree" page first.
    Route::get('/inventory/shopify', [\App\Http\Controllers\ShopifySignInController::class, 'open'])->middleware('throttle:60,1,shopify-open')->name('inventory.shopify.open');
    Route::get('/inventory/shopify/back', [\App\Http\Controllers\ShopifySignInController::class, 'returned'])->middleware('throttle:60,1,shopify-back')->name('inventory.shopify.back');

    // Payment providers confirm paid bookings here. The signature (the workspace's own webhook secret) is the credential.
    Route::post('/webhooks/calendar-payments/{workspace}', \App\Http\Controllers\CalendarPaymentWebhookController::class)->whereUuid('workspace')
        ->withoutMiddleware([
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            ValidateCsrfToken::class,
            \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class,
        ])->middleware('throttle:300,1,cal-pay-hook')->name('calendar.payments.webhook');

    // Public booking: no sign-in. Pages and types are found by slug; a booking only by its secret key.
    Route::prefix('/book/{page}')->where(['page' => '[a-z0-9-]{3,60}', 'type' => '[a-z0-9-]{1,60}'])->group(function () {
        Route::get('/', [\App\Http\Controllers\PublicBookingController::class, 'page'])->middleware('throttle:120,1')->name('book.page');
        Route::get('/{type}', [\App\Http\Controllers\PublicBookingController::class, 'event'])->middleware('throttle:120,1')->name('book.event');
        Route::post('/{type}', [\App\Http\Controllers\PublicBookingController::class, 'store'])->middleware('throttle:10,1')->name('book.store');
    });
    Route::prefix('/booking/{key}')->where(['key' => '[a-f0-9]{48}'])->middleware('throttle:60,1')->group(function () {
        Route::get('/', [\App\Http\Controllers\BookingManageController::class, 'show'])->name('booking.manage');
        Route::post('/cancel', [\App\Http\Controllers\BookingManageController::class, 'cancel'])->middleware('throttle:10,1')->name('booking.cancel');
        Route::post('/pay', [\App\Http\Controllers\BookingManageController::class, 'pay'])->middleware('throttle:10,1')->name('booking.pay');
        Route::get('/calendar.ics', [\App\Http\Controllers\BookingManageController::class, 'calendar'])->name('booking.calendar');
        Route::get('/reschedule', [\App\Http\Controllers\BookingManageController::class, 'reschedule'])->name('booking.reschedule');
        Route::post('/reschedule', [\App\Http\Controllers\BookingManageController::class, 'rescheduleStore'])->middleware('throttle:10,1')->name('booking.reschedule.store');
    });

    // A host's private calendar feed, fetched by calendar apps without signing in. The key is the credential.
    Route::get('/calendar-feed/{key}.ics', [\App\Http\Controllers\CalendarFeedController::class, 'show'])->where('key', '[a-f0-9]{48}')->middleware('throttle:60,1')->name('calendar.feed');

    // Built-in video: the key in the link is the credential (host or one attendee).
    Route::prefix('/meet/{key}')->where(['key' => '[a-f0-9]{48}'])->group(function () {
        Route::get('/', [\App\Http\Controllers\MeetingController::class, 'show'])->middleware('throttle:60,1')->name('meet.show');
        Route::post('/token', [\App\Http\Controllers\MeetingController::class, 'token'])->middleware('throttle:30,1')->name('meet.token');
        Route::post('/end', [\App\Http\Controllers\MeetingController::class, 'end'])->middleware('throttle:10,1')->name('meet.end');
        Route::post('/remove', [\App\Http\Controllers\MeetingController::class, 'remove'])->middleware('throttle:20,1')->name('meet.remove');
    });
    Route::post('/webhooks/livekit', \App\Http\Controllers\VideoWebhookController::class)
        ->withoutMiddleware([ValidateCsrfToken::class, \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class])->middleware('throttle:600,1')->name('livekit.webhook');

    // A courier says there is news. The key in the address is the credential, and we then ask the courier ourselves.
    Route::post('/webhooks/parcels/{key}', \App\Http\Controllers\ParcelWebhookController::class)->where('key', '[a-f0-9]{40}')->middleware('throttle:600,1,parcel-webhooks')
        ->withoutMiddleware([ValidateCsrfToken::class, \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class])->name('parcels.webhook');

    Route::post('/webhooks/platform/{provider}', [PlatformWebhookController::class, 'receive'])
        ->whereIn('provider', array_keys(\App\Payments\Gateways::PROVIDERS))->middleware('throttle:600,1,platform-webhooks')
        ->withoutMiddleware([ValidateCsrfToken::class, \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class])
        ->name('platform.webhooks.receive');

    // Paytm sends buyers back with a form: no session or CSRF; its signature is checked instead.
    Route::post('/billing/payments/{deposit}/paytm', [\App\Http\Controllers\PlatformPaymentController::class, 'paytm'])->whereUuid('deposit')
        ->withoutMiddleware([\Illuminate\Session\Middleware\StartSession::class, \Illuminate\View\Middleware\ShareErrorsFromSession::class, ValidateCsrfToken::class, \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class])
        ->middleware('throttle:60,1,payments-paytm')->name('payments.paytm');

    Route::prefix('auth')->middleware('guest')->group(function () {
        Route::get('/register', [AuthController::class, 'normalUserRegisterShow'])->name('auth.register.show');
        Route::post('/register', [AuthController::class, 'normalUserRegister'])->middleware('throttle:5,1')->name('auth.register');
        Route::get('/login', [AuthController::class, 'normalUserLoginShow'])->name('login');
        Route::post('/login', [AuthController::class, 'normalUserLogin'])->middleware('throttle:central-login')->name('auth.login');
        Route::get('/google', [\App\Http\Controllers\Auth\GoogleSignInController::class, 'start'])->middleware('throttle:20,1,google-start')->name('auth.google');
        Route::get('/google/callback', [\App\Http\Controllers\Auth\GoogleSignInController::class, 'callback'])->middleware('throttle:20,1,google-back')->name('auth.google.callback');
        Route::get('/two-step', [\App\Http\Controllers\Auth\TwoStepController::class, 'show'])->name('auth.two-step');
        Route::post('/two-step', [\App\Http\Controllers\Auth\TwoStepController::class, 'signIn'])->middleware('throttle:10,1')->name('auth.two-step.check');
        Route::get('/forgot-password', [\App\Http\Controllers\Auth\PasswordResetController::class, 'request'])->name('password.request');
        Route::post('/forgot-password', [\App\Http\Controllers\Auth\PasswordResetController::class, 'email'])->middleware('throttle:5,1')->name('password.email');
        Route::get('/reset-password/{token}', [\App\Http\Controllers\Auth\PasswordResetController::class, 'edit'])->where('token', '[A-Za-z0-9]{20,200}')->name('password.reset');
        Route::post('/reset-password', [\App\Http\Controllers\Auth\PasswordResetController::class, 'update'])->middleware('throttle:5,1')->name('password.update');
    });

    // Home sends people who did not confirm their email yet to that step, so it has no 'verified' here.
    Route::get('/dashboard', [\App\Http\Controllers\HomeController::class, 'home'])->middleware('auth')->name('dashboard');
    Route::get('/sites', [\App\Http\Controllers\HomeController::class, 'sites'])->middleware(['auth', 'verified'])->name('sites.index');
    Route::get('/setup-guide', [\App\Http\Controllers\SetupGuideController::class, 'index'])->middleware(['auth', 'verified'])->name('guides.index');
    Route::get('/setup-guide/{guide}', [\App\Http\Controllers\SetupGuideController::class, 'show'])->middleware(['auth', 'verified'])->where('guide', '[a-z-]+')->name('guides.show');
    Route::get('/find', \App\Http\Controllers\FindController::class)->middleware(['auth', 'verified', 'throttle:120,1', 'session.readonly'])->name('find');
    Route::get('/templates/{key}/preview', TemplatePreviewController::class)
        ->middleware(['auth', 'verified'])->where('key', '[a-z0-9-]+')->name('templates.preview');
    Route::middleware('auth')->group(function () {
        Route::get('/email/verify', [AuthController::class, 'verificationNotice'])->name('verification.notice');
        Route::get('/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
            ->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
        Route::post('/email/verification-notification', [AuthController::class, 'resendVerification'])
            ->middleware('throttle:6,1')->name('verification.send');
        Route::post('/email/verify-local', [AuthController::class, 'verifyLocal'])
            ->middleware('throttle:6,1')->name('verification.local');
    });
    Route::post('/auth/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');
    Route::middleware(['auth', 'verified'])->group(function () {
        Route::prefix('/ai/assistants/{assistant}/deployments')->whereUuid('assistant')->name('ai.deployments.')->group(function () {
            Route::get('/', [\App\Http\Controllers\AiDeploymentController::class, 'index'])->name('index');
            Route::post('/', [\App\Http\Controllers\AiDeploymentController::class, 'save'])->middleware('throttle:10,1')->name('store');
            Route::put('/{deployment}', [\App\Http\Controllers\AiDeploymentController::class, 'save'])->whereUuid('deployment')->name('update');
            Route::post('/{deployment}/verify', [\App\Http\Controllers\AiDeploymentController::class, 'verify'])->whereUuid('deployment')->middleware('throttle:3,1')->name('verify');
            Route::delete('/{deployment}', [\App\Http\Controllers\AiDeploymentController::class, 'destroy'])->whereUuid('deployment')->name('destroy');
        });
        Route::prefix('/ai/inbox')->name('ai.inbox.')->group(function () {
            Route::get('/', [\App\Http\Controllers\AiInboxController::class, 'index'])->name('index');
            Route::get('/list', [\App\Http\Controllers\AiInboxController::class, 'listPartial'])->middleware(['throttle:60,1', 'session.readonly'])->name('list');
            Route::get('/count', [\App\Http\Controllers\AiInboxController::class, 'count'])->middleware(['throttle:60,1', 'session.readonly'])->name('count');
            Route::get('/settings', [\App\Http\Controllers\AiInboxController::class, 'settings'])->name('settings');
            Route::post('/teams', [\App\Http\Controllers\AiInboxController::class, 'saveTeam'])->middleware('throttle:20,1')->name('teams.store');
            Route::put('/teams/{team}', [\App\Http\Controllers\AiInboxController::class, 'saveTeam'])->whereUuid('team')->middleware('throttle:20,1')->name('teams.update');
            Route::delete('/teams/{team}', [\App\Http\Controllers\AiInboxController::class, 'deleteTeam'])->whereUuid('team')->name('teams.destroy');
            Route::put('/alerts', [\App\Http\Controllers\AiInboxController::class, 'saveAlerts'])->name('alerts');
            Route::post('/push', [\App\Http\Controllers\AiInboxController::class, 'subscribe'])->middleware('throttle:10,1')->name('push.subscribe');
            Route::delete('/push', [\App\Http\Controllers\AiInboxController::class, 'unsubscribe'])->middleware('throttle:10,1')->name('push.unsubscribe');
            Route::prefix('/chats/{chat}')->whereUuid('chat')->group(function () {
                Route::get('/poll', [\App\Http\Controllers\AiInboxController::class, 'poll'])->middleware(['throttle:120,1', 'session.readonly'])->name('poll');
                Route::post('/reply', [\App\Http\Controllers\AiInboxController::class, 'reply'])->middleware('throttle:60,1')->name('reply');
                Route::post('/mode', [\App\Http\Controllers\AiInboxController::class, 'mode'])->name('mode');
                Route::post('/assign', [\App\Http\Controllers\AiInboxController::class, 'assign'])->name('assign');
                Route::post('/team', [\App\Http\Controllers\AiInboxController::class, 'team'])->name('team');
                Route::post('/booking', [\App\Http\Controllers\AiInboxController::class, 'booking'])->middleware('throttle:10,1')->name('booking');
                Route::post('/status', [\App\Http\Controllers\AiInboxController::class, 'status'])->name('status');
                Route::delete('/', [\App\Http\Controllers\AiInboxController::class, 'destroy'])->name('destroy');
            });
        });
        Route::prefix('/ai/assistants/{assistant}/playground')->whereUuid('assistant')->name('ai.playground.')->group(function () {
            Route::get('/', [\App\Http\Controllers\AiPlaygroundController::class, 'index'])->name('index');
            Route::post('/quote', [\App\Http\Controllers\AiPlaygroundController::class, 'quote'])->middleware('throttle:20,1')->name('quote');
            Route::post('/answer', [\App\Http\Controllers\AiPlaygroundController::class, 'answer'])->middleware('throttle:10,1')->name('answer');
        });
        Route::prefix('/ai/assistants/{assistant}/knowledge')->whereUuid('assistant')->name('ai.knowledge.')->group(function () {
            Route::get('/', [\App\Http\Controllers\AiKnowledgeController::class, 'index'])->name('index');
            Route::post('/', [\App\Http\Controllers\AiKnowledgeController::class, 'store'])->middleware('throttle:10,1')->name('store');
            Route::post('/publish', [\App\Http\Controllers\AiKnowledgeController::class, 'publish'])->middleware('throttle:10,1')->name('publish');
            Route::get('/export', [\App\Http\Controllers\AiKnowledgeController::class, 'export'])->middleware('throttle:5,1')->name('export');
            Route::get('/sources/{source}', [\App\Http\Controllers\AiKnowledgeController::class, 'source'])->whereUuid('source')->name('source');
            Route::put('/sources/{source}', [\App\Http\Controllers\AiKnowledgeController::class, 'update'])->whereUuid('source')->middleware('throttle:10,1')->name('update');
            Route::post('/sources/{source}/review', [\App\Http\Controllers\AiKnowledgeController::class, 'review'])->whereUuid('source')->name('review');
            Route::post('/sources/{source}/refetch', [\App\Http\Controllers\AiKnowledgeController::class, 'refetch'])->whereUuid('source')->middleware('throttle:10,1')->name('refetch');
            Route::post('/sources/{source}/process', [\App\Http\Controllers\AiKnowledgeController::class, 'process'])->whereUuid('source')->middleware('throttle:3,1')->name('process');
            Route::delete('/sources/{source}', [\App\Http\Controllers\AiKnowledgeController::class, 'destroy'])->whereUuid('source')->name('destroy');
        });
        Route::prefix('/inventory')->name('inventory.')->group(function () {
            Route::get('/', [\App\Http\Controllers\InventoryController::class, 'index'])->name('stock');
            Route::post('/', [\App\Http\Controllers\InventoryController::class, 'store'])->middleware('throttle:60,1,inv-item')->name('items.store');
            Route::get('/orders', [\App\Http\Controllers\InventoryController::class, 'orders'])->name('orders');
            Route::get('/history', [\App\Http\Controllers\InventoryController::class, 'history'])->name('history');
            Route::get('/history/export', [\App\Http\Controllers\InventoryController::class, 'export'])->middleware('throttle:10,1,inv-history.export')->name('history.export');
            Route::get('/analytics', [\App\Http\Controllers\InventoryAnalyticsController::class, 'sales'])->name('analytics');
            Route::get('/analytics/export', [\App\Http\Controllers\InventoryAnalyticsController::class, 'salesFile'])->middleware('throttle:10,1,inv-analytics.export')->name('analytics.export');
            Route::get('/reorder', [\App\Http\Controllers\InventoryAnalyticsController::class, 'reorder'])->name('reorder');
            Route::get('/reorder/export', [\App\Http\Controllers\InventoryAnalyticsController::class, 'reorderFile'])->middleware('throttle:10,1,inv-reorder.export')->name('reorder.export');
            Route::put('/reorder/times', [\App\Http\Controllers\InventoryAnalyticsController::class, 'times'])->middleware('throttle:30,1,inv-reorder.times')->name('reorder.times');
            Route::put('/low-stock-email', [\App\Http\Controllers\InventoryController::class, 'lowMail'])->middleware('throttle:20,1,inv-low-mail')->name('low-mail');
            Route::prefix('/bundles')->name('bundles.')->group(function () {
                Route::get('/new', [\App\Http\Controllers\InventoryBundleController::class, 'create'])->name('create');
                Route::post('/', [\App\Http\Controllers\InventoryBundleController::class, 'store'])->middleware('throttle:60,1,inv-bundles.store')->name('store');
                Route::get('/{item}', [\App\Http\Controllers\InventoryBundleController::class, 'edit'])->whereNumber('item')->name('edit');
                Route::put('/{item}', [\App\Http\Controllers\InventoryBundleController::class, 'update'])->whereNumber('item')->middleware('throttle:60,1,inv-bundles.update')->name('update');
                Route::delete('/{item}', [\App\Http\Controllers\InventoryBundleController::class, 'destroy'])->whereNumber('item')->middleware('throttle:30,1,inv-bundles.destroy')->name('destroy');
            });
            Route::get('/prices', [\App\Http\Controllers\InventoryPriceController::class, 'index'])->name('prices');
            Route::prefix('/prices')->name('prices.')->group(function () {
                Route::get('/export', [\App\Http\Controllers\InventoryPriceController::class, 'export'])->middleware('throttle:10,1,inv-prices.export')->name('export');
                Route::post('/products/{item}', [\App\Http\Controllers\InventoryPriceController::class, 'item'])->whereNumber('item')->middleware('throttle:120,1,inv-prices.item')->name('item');
                Route::prefix('/{channel}')->whereNumber('channel')->group(function () {
                    Route::get('/', [\App\Http\Controllers\InventoryPriceController::class, 'show'])->name('show');
                    Route::put('/rule', [\App\Http\Controllers\InventoryPriceController::class, 'rule'])->middleware('throttle:30,1,inv-prices.rule')->name('rule');
                    Route::post('/read', [\App\Http\Controllers\InventoryPriceController::class, 'read'])->middleware('throttle:6,1,inv-prices.read')->name('read');
                    Route::post('/start', [\App\Http\Controllers\InventoryPriceController::class, 'start'])->middleware('throttle:20,1,inv-prices.start')->name('start');
                    Route::post('/stop', [\App\Http\Controllers\InventoryPriceController::class, 'stop'])->middleware('throttle:20,1,inv-prices.stop')->name('stop');
                    Route::post('/again', [\App\Http\Controllers\InventoryPriceController::class, 'again'])->middleware('throttle:10,1,inv-prices.again')->name('again');
                    Route::post('/take', [\App\Http\Controllers\InventoryPriceController::class, 'take'])->middleware('throttle:10,1,inv-prices.take')->name('take');
                    Route::post('/agree', [\App\Http\Controllers\InventoryPriceController::class, 'agreeAll'])->middleware('throttle:20,1,inv-prices.agree')->name('agree');
                    Route::post('/listings/{listing}', [\App\Http\Controllers\InventoryPriceController::class, 'listing'])->whereNumber('listing')->middleware('throttle:120,1,inv-prices.listing')->name('listing');
                    Route::get('/file', [\App\Http\Controllers\InventoryPriceController::class, 'file'])->middleware('throttle:20,1,inv-prices.file')->name('file');
                    Route::post('/sheet', [\App\Http\Controllers\InventoryPriceController::class, 'sheet'])->middleware('throttle:20,1,inv-prices.sheet')->name('sheet');
                });
            });
            Route::prefix('/places')->name('places.')->group(function () {
                Route::get('/', [\App\Http\Controllers\InventoryPlaceController::class, 'index'])->name('index');
                Route::post('/', [\App\Http\Controllers\InventoryPlaceController::class, 'store'])->middleware('throttle:20,1,inv-places.store')->name('store');
                Route::post('/move', [\App\Http\Controllers\InventoryPlaceController::class, 'carry'])->middleware('throttle:60,1,inv-places.carry')->name('carry');
                Route::get('/{place}', [\App\Http\Controllers\InventoryPlaceController::class, 'show'])->whereNumber('place')->name('show');
                Route::put('/{place}', [\App\Http\Controllers\InventoryPlaceController::class, 'update'])->whereNumber('place')->middleware('throttle:30,1,inv-places.update')->name('update');
                Route::post('/{place}/main', [\App\Http\Controllers\InventoryPlaceController::class, 'main'])->whereNumber('place')->middleware('throttle:20,1,inv-places.main')->name('main');
                Route::delete('/{place}', [\App\Http\Controllers\InventoryPlaceController::class, 'destroy'])->whereNumber('place')->middleware('throttle:20,1,inv-places.destroy')->name('destroy');
            });
            Route::prefix('/purchases')->name('purchases.')->group(function () {
                Route::get('/', [\App\Http\Controllers\InventoryPurchaseController::class, 'index'])->name('index');
                Route::get('/new', [\App\Http\Controllers\InventoryPurchaseController::class, 'create'])->name('create');
                Route::post('/', [\App\Http\Controllers\InventoryPurchaseController::class, 'store'])->middleware('throttle:30,1,inv-purchases.store')->name('store');
                Route::prefix('/{purchase}')->whereNumber('purchase')->group(function () {
                    Route::get('/', [\App\Http\Controllers\InventoryPurchaseController::class, 'show'])->name('show');
                    Route::get('/edit', [\App\Http\Controllers\InventoryPurchaseController::class, 'edit'])->name('edit');
                    Route::put('/', [\App\Http\Controllers\InventoryPurchaseController::class, 'update'])->middleware('throttle:60,1,inv-purchases.update')->name('update');
                    Route::post('/order', [\App\Http\Controllers\InventoryPurchaseController::class, 'order'])->middleware('throttle:30,1,inv-purchases.order')->name('order');
                    Route::post('/receive', [\App\Http\Controllers\InventoryPurchaseController::class, 'receive'])->middleware('throttle:60,1,inv-purchases.receive')->name('receive');
                    Route::post('/close', [\App\Http\Controllers\InventoryPurchaseController::class, 'close'])->middleware('throttle:30,1,inv-purchases.close')->name('close');
                    Route::get('/file', [\App\Http\Controllers\InventoryPurchaseController::class, 'file'])->middleware('throttle:20,1,inv-purchases.file')->name('file');
                    Route::delete('/', [\App\Http\Controllers\InventoryPurchaseController::class, 'destroy'])->middleware('throttle:30,1,inv-purchases.destroy')->name('destroy');
                });
            });
            Route::put('/suppliers/{supplier}', [\App\Http\Controllers\InventoryPurchaseController::class, 'updateSupplier'])->whereNumber('supplier')->middleware('throttle:30,1,inv-suppliers.update')->name('suppliers.update');
            Route::delete('/suppliers/{supplier}', [\App\Http\Controllers\InventoryPurchaseController::class, 'removeSupplier'])->whereNumber('supplier')->middleware('throttle:30,1,inv-suppliers.destroy')->name('suppliers.destroy');
            Route::prefix('/products/{item}')->whereNumber('item')->name('items.')->group(function () {
                Route::get('/', [\App\Http\Controllers\InventoryController::class, 'show'])->name('show');
                Route::put('/', [\App\Http\Controllers\InventoryController::class, 'update'])->middleware('throttle:60,1,inv-update')->name('update');
                Route::post('/stock', [\App\Http\Controllers\InventoryController::class, 'move'])->middleware('throttle:120,1,inv-move')->name('move');
                Route::post('/place', [\App\Http\Controllers\InventoryController::class, 'carry'])->middleware('throttle:120,1,inv-carry')->name('carry');
                Route::post('/cost', [\App\Http\Controllers\InventoryController::class, 'cost'])->middleware('throttle:120,1,inv-cost')->name('cost');
                Route::post('/archive', [\App\Http\Controllers\InventoryController::class, 'archive'])->middleware('throttle:60,1,inv-archive')->name('archive');
            });
            // The parts of connecting a Shopify store that need somebody signed in. The others are public, further up.
            Route::prefix('/shopify')->name('shopify.')->middleware('throttle:30,1,shopify-sign-in')->group(function () {
                Route::get('/connect', [\App\Http\Controllers\ShopifySignInController::class, 'choose'])->name('connect');
                Route::get('/app-store', [\App\Http\Controllers\ShopifySignInController::class, 'store'])->name('store');
                Route::get('/{channel}/sign-in', [\App\Http\Controllers\ShopifySignInController::class, 'again'])->whereNumber('channel')->name('again');
            });
            Route::prefix('/channels')->name('channels.')->group(function () {
                Route::get('/', [\App\Http\Controllers\InventoryChannelController::class, 'index'])->name('index');
                Route::post('/store', [\App\Http\Controllers\InventoryChannelController::class, 'connectStore'])->middleware('throttle:10,1,inv-connect')->name('store.connect');
                Route::get('/connect/{kind}', [\App\Http\Controllers\InventoryChannelController::class, 'create'])->where('kind', '[a-z]+')->name('create');
                Route::post('/connect/{kind}', [\App\Http\Controllers\InventoryChannelController::class, 'store'])->where('kind', '[a-z]+')->middleware('throttle:10,1,inv-store')->name('store');
                // The seller signs in at the marketplace and comes back to the second address.
                Route::get('/sign-in/{kind}/start', [\App\Http\Controllers\InventorySignInController::class, 'start'])->where('kind', '[a-z]+')->middleware('throttle:15,1,inv-sign-in')->name('sign-in');
                Route::get('/sign-in/{kind}', [\App\Http\Controllers\InventorySignInController::class, 'back'])->where('kind', '[a-z]+')->middleware('throttle:30,1,inv-sign-in.back')->name('sign-in.back');
                Route::prefix('/{channel}')->whereNumber('channel')->group(function () {
                    Route::get('/', [\App\Http\Controllers\InventoryChannelController::class, 'show'])->name('show');
                    Route::get('/sign-in', [\App\Http\Controllers\InventorySignInController::class, 'again'])->middleware('throttle:15,1,inv-sign-in.again')->name('sign-in.again');
                    Route::post('/keep-sold-out', [\App\Http\Controllers\InventoryChannelController::class, 'keepSoldOut'])->middleware('throttle:10,1,inv-keep-sold-out')->name('keep-sold-out');
                    Route::put('/keys', [\App\Http\Controllers\InventoryChannelController::class, 'keys'])->middleware('throttle:10,1,inv-keys')->name('keys');
                    Route::put('/place', [\App\Http\Controllers\InventoryChannelController::class, 'place'])->middleware('throttle:20,1,inv-channel.place')->name('place');
                    Route::post('/start', [\App\Http\Controllers\InventoryChannelController::class, 'start'])->middleware('throttle:10,1,inv-start')->name('start');
                    Route::post('/pause', [\App\Http\Controllers\InventoryChannelController::class, 'pause'])->middleware('throttle:20,1,inv-pause')->name('pause');
                    Route::post('/resume', [\App\Http\Controllers\InventoryChannelController::class, 'resume'])->middleware('throttle:10,1,inv-resume')->name('resume');
                    Route::post('/read', [\App\Http\Controllers\InventoryChannelController::class, 'read'])->middleware('throttle:6,1,inv-read')->name('read');
                    Route::post('/listings/add', [\App\Http\Controllers\InventoryChannelController::class, 'addAll'])->middleware('throttle:10,1,inv-listings.add')->name('listings.add');
                    Route::post('/listings/{listing}', [\App\Http\Controllers\InventoryChannelController::class, 'link'])->whereNumber('listing')->middleware('throttle:120,1,inv-listings.link')->name('listings.link');
                    Route::get('/stock-file', [\App\Http\Controllers\InventoryChannelController::class, 'stockFile'])->middleware('throttle:20,1,inv-stock-file')->name('stock-file');
                    Route::post('/stock-sheet', [\App\Http\Controllers\InventoryChannelController::class, 'stockSheet'])->middleware('throttle:20,1,inv-stock-sheet')->name('stock-sheet');
                    Route::post('/order-file', [\App\Http\Controllers\InventoryChannelController::class, 'orderFile'])->middleware('throttle:20,1,inv-order-file')->name('order-file');
                    Route::delete('/', [\App\Http\Controllers\InventoryChannelController::class, 'destroy'])->middleware('throttle:10,1,inv-destroy')->name('destroy');
                });
            });
        });
        Route::prefix('/calendar')->name('calendar.')->group(function () {
            Route::get('/', [\App\Http\Controllers\CalendarBookingController::class, 'index'])->name('bookings.index');
            Route::prefix('/bookings/{booking}')->whereNumber('booking')->name('bookings.')->group(function () {
                Route::get('/', [\App\Http\Controllers\CalendarBookingController::class, 'show'])->name('show');
                Route::post('/approve', [\App\Http\Controllers\CalendarBookingController::class, 'approve'])->name('approve');
                Route::post('/decline', [\App\Http\Controllers\CalendarBookingController::class, 'decline'])->name('decline');
                Route::post('/cancel', [\App\Http\Controllers\CalendarBookingController::class, 'cancel'])->name('cancel');
                Route::post('/outcome', [\App\Http\Controllers\CalendarBookingController::class, 'outcome'])->name('outcome');
                Route::get('/move', [\App\Http\Controllers\CalendarBookingController::class, 'move'])->name('move');
                Route::post('/move', [\App\Http\Controllers\CalendarBookingController::class, 'moveStore'])->name('move.store');
                Route::post('/host', [\App\Http\Controllers\CalendarBookingController::class, 'reassign'])->middleware('throttle:20,1')->name('reassign');
            });
            Route::get('/new', [\App\Http\Controllers\CalendarManualBookingController::class, 'create'])->name('bookings.create');
            Route::post('/new', [\App\Http\Controllers\CalendarManualBookingController::class, 'store'])->middleware('throttle:30,1')->name('bookings.store');
            Route::get('/contacts', [\App\Http\Controllers\CalendarContactController::class, 'index'])->name('contacts.index');
            Route::get('/contacts/export', [\App\Http\Controllers\CalendarContactController::class, 'export'])->middleware('throttle:10,1')->name('contacts.export');
            Route::get('/contacts/{contact}', [\App\Http\Controllers\CalendarContactController::class, 'show'])->whereNumber('contact')->name('contacts.show');
            Route::put('/contacts/{contact}', [\App\Http\Controllers\CalendarContactController::class, 'update'])->whereNumber('contact')->name('contacts.update');
            Route::delete('/contacts/{contact}', [\App\Http\Controllers\CalendarContactController::class, 'destroy'])->whereNumber('contact')->name('contacts.destroy');
            Route::get('/types', [\App\Http\Controllers\CalendarEventTypeController::class, 'index'])->name('event-types.index');
            Route::post('/types', [\App\Http\Controllers\CalendarEventTypeController::class, 'store'])->middleware('throttle:20,1')->name('event-types.store');
            Route::get('/types/{type}', [\App\Http\Controllers\CalendarEventTypeController::class, 'edit'])->whereNumber('type')->name('event-types.edit');
            Route::put('/types/{type}', [\App\Http\Controllers\CalendarEventTypeController::class, 'update'])->whereNumber('type')->name('event-types.update');
            Route::delete('/types/{type}', [\App\Http\Controllers\CalendarEventTypeController::class, 'destroy'])->whereNumber('type')->name('event-types.destroy');
            Route::get('/availability', [\App\Http\Controllers\CalendarAvailabilityController::class, 'edit'])->name('availability');
            Route::put('/availability', [\App\Http\Controllers\CalendarAvailabilityController::class, 'update'])->name('availability.update');
            Route::post('/availability/schedules', [\App\Http\Controllers\CalendarAvailabilityController::class, 'storeSchedule'])->middleware('throttle:20,1')->name('schedules.store');
            Route::post('/availability/schedules/{schedule}/default', [\App\Http\Controllers\CalendarAvailabilityController::class, 'makeDefault'])->whereNumber('schedule')->name('schedules.default');
            Route::delete('/availability/schedules/{schedule}', [\App\Http\Controllers\CalendarAvailabilityController::class, 'destroySchedule'])->whereNumber('schedule')->name('schedules.destroy');
            Route::post('/availability/schedules/{schedule}/dates', [\App\Http\Controllers\CalendarAvailabilityController::class, 'storeDate'])->whereNumber('schedule')->middleware('throttle:60,1')->name('schedules.dates.store');
            Route::delete('/availability/schedules/{schedule}/dates/{date}', [\App\Http\Controllers\CalendarAvailabilityController::class, 'destroyDate'])->whereNumber('schedule')->where('date', '\d{4}-\d{2}-\d{2}')->name('schedules.dates.destroy');
            Route::post('/availability/holidays', [\App\Http\Controllers\CalendarAvailabilityController::class, 'addHoliday'])->middleware('throttle:30,1')->name('holidays.store');
            Route::delete('/availability/holidays/{holiday}', [\App\Http\Controllers\CalendarAvailabilityController::class, 'removeHoliday'])->whereNumber('holiday')->name('holidays.destroy');
            Route::get('/connect/{provider}', [\App\Http\Controllers\CalendarConnectionController::class, 'connect'])->whereIn('provider', ['google', 'microsoft'])->middleware('throttle:10,1')->name('connect');
            Route::get('/connect/{provider}/callback', [\App\Http\Controllers\CalendarConnectionController::class, 'callback'])->whereIn('provider', ['google', 'microsoft'])->middleware('throttle:10,1')->name('connect.callback');
            Route::patch('/connections/{connection}', [\App\Http\Controllers\CalendarConnectionController::class, 'update'])->whereNumber('connection')->name('connections.update');
            Route::post('/connections/{connection}/sync', [\App\Http\Controllers\CalendarConnectionController::class, 'sync'])->whereNumber('connection')->middleware('throttle:6,1')->name('connections.sync');
            Route::delete('/connections/{connection}', [\App\Http\Controllers\CalendarConnectionController::class, 'destroy'])->whereNumber('connection')->name('connections.destroy');
            Route::post('/feed', [\App\Http\Controllers\CalendarFeedController::class, 'store'])->middleware('throttle:10,1')->name('feed.store');
            Route::delete('/feed', [\App\Http\Controllers\CalendarFeedController::class, 'destroy'])->name('feed.destroy');
            Route::get('/pages', [\App\Http\Controllers\CalendarPageController::class, 'index'])->name('pages.index');
            Route::post('/pages', [\App\Http\Controllers\CalendarPageController::class, 'store'])->middleware('throttle:20,1')->name('pages.store');
            Route::put('/pages/{page}', [\App\Http\Controllers\CalendarPageController::class, 'update'])->whereNumber('page')->name('pages.update');
            Route::delete('/pages/{page}', [\App\Http\Controllers\CalendarPageController::class, 'destroy'])->whereNumber('page')->name('pages.destroy');
            Route::get('/insights', [\App\Http\Controllers\CalendarInsightsController::class, 'index'])->name('insights');
            Route::get('/payments', [\App\Http\Controllers\CalendarPaymentsController::class, 'index'])->name('payments');
            Route::post('/payments', [\App\Http\Controllers\CalendarPaymentsController::class, 'connect'])->middleware('throttle:10,1')->name('payments.connect');
            Route::patch('/payments', [\App\Http\Controllers\CalendarPaymentsController::class, 'toggle'])->name('payments.toggle');
            Route::delete('/payments', [\App\Http\Controllers\CalendarPaymentsController::class, 'remove'])->name('payments.remove');
            Route::post('/payments/{payment}/retry-refund', [\App\Http\Controllers\CalendarPaymentsController::class, 'retryRefund'])->whereNumber('payment')->middleware('throttle:10,1')->name('payments.retry-refund');
            Route::get('/developers', [\App\Http\Controllers\CalendarDevelopersController::class, 'index'])->name('developers');
            Route::post('/developers/keys', [\App\Http\Controllers\CalendarDevelopersController::class, 'storeKey'])->middleware('throttle:10,1')->name('developers.keys.store');
            Route::delete('/developers/keys/{id}', [\App\Http\Controllers\CalendarDevelopersController::class, 'revokeKey'])->whereNumber('id')->name('developers.keys.destroy');
            Route::post('/developers/webhooks', [\App\Http\Controllers\CalendarDevelopersController::class, 'storeEndpoint'])->middleware('throttle:10,1')->name('developers.webhooks.store');
            Route::post('/developers/webhooks/{id}/secret', [\App\Http\Controllers\CalendarDevelopersController::class, 'rotateSecret'])->whereNumber('id')->middleware('throttle:10,1')->name('developers.webhooks.secret');
            Route::post('/developers/webhooks/{id}/ping', [\App\Http\Controllers\CalendarDevelopersController::class, 'ping'])->whereNumber('id')->middleware('throttle:6,1')->name('developers.webhooks.ping');
            Route::patch('/developers/webhooks/{id}', [\App\Http\Controllers\CalendarDevelopersController::class, 'toggleEndpoint'])->whereNumber('id')->name('developers.webhooks.toggle');
            Route::delete('/developers/webhooks/{id}', [\App\Http\Controllers\CalendarDevelopersController::class, 'destroyEndpoint'])->whereNumber('id')->name('developers.webhooks.destroy');
        });
        Route::get('/ai/assistants', [\App\Http\Controllers\AiAssistantController::class, 'index'])->name('ai.assistants.index');
        Route::post('/ai/assistants', [\App\Http\Controllers\AiAssistantController::class, 'save'])->middleware('throttle:10,1')->name('ai.assistants.store');
        Route::put('/ai/assistants/{id}', [\App\Http\Controllers\AiAssistantController::class, 'save'])->whereUuid('id')->name('ai.assistants.update');
        // Background refreshes read the session but never write it, so they cannot eat one-time messages.
        Route::get('/ai/balance', [\App\Http\Controllers\AiUsageController::class, 'balance'])->middleware('session.readonly')->name('ai.balance');
        Route::get('/ai/usage', [\App\Http\Controllers\AiUsageController::class, 'index'])->name('ai.usage');
        Route::post('/ai/purchase', [\App\Http\Controllers\AiUsageController::class, 'purchase'])->middleware('throttle:5,1')->name('ai.purchase');
        Route::get('/wallet/balance', [\App\Http\Controllers\WalletController::class, 'balance'])->middleware('session.readonly')->name('wallet.balance');
        Route::prefix('platform/ai')->name('platform.ai.')->middleware('can:manage-billing-catalog')->group(function () {
            Route::get('/', [\App\Http\Controllers\PlatformAiController::class, 'index'])->name('index');
            Route::post('/credentials', [\App\Http\Controllers\PlatformAiController::class, 'credential'])->name('credentials.store');
            Route::put('/credentials/{id}', [\App\Http\Controllers\PlatformAiController::class, 'credential'])->whereNumber('id')->name('credentials.update');
            Route::post('/models', [\App\Http\Controllers\PlatformAiController::class, 'model'])->name('models.store');
            Route::put('/models/{id}', [\App\Http\Controllers\PlatformAiController::class, 'model'])->whereNumber('id')->name('models.update');
            Route::post('/models/{id}/test', [\App\Http\Controllers\PlatformAiController::class, 'testModel'])->whereNumber('id')->middleware('throttle:3,1')->name('models.test');
            Route::post('/overrides', [\App\Http\Controllers\PlatformAiController::class, 'override'])->name('overrides.store');
            Route::delete('/overrides/{id}', [\App\Http\Controllers\PlatformAiController::class, 'removeOverride'])->whereNumber('id')->name('overrides.destroy');
            Route::post('/grants', [\App\Http\Controllers\PlatformAiController::class, 'grant'])->middleware('throttle:10,1')->name('grants');
            Route::put('/purchase-settings', [\App\Http\Controllers\PlatformAiController::class, 'purchaseSettings'])->name('purchase-settings');
            Route::post('/import', [\App\Http\Controllers\PlatformAiController::class, 'importLegacy'])->name('import');
            Route::get('/books', [\App\Http\Controllers\PlatformAiBooksController::class, 'show'])->name('books');
            Route::post('/books', [\App\Http\Controllers\PlatformAiBooksController::class, 'bill'])->name('books.bill');
            Route::put('/meaning', [\App\Http\Controllers\PlatformAiBooksController::class, 'meaning'])->name('meaning');
        });

        Route::get('/platform/editor-ai', [PlatformEditorAiController::class, 'edit'])->name('platform.editor-ai.edit');
        Route::put('/platform/editor-ai', [PlatformEditorAiController::class, 'update'])->middleware('throttle:5,1')->name('platform.editor-ai.update');
        Route::get('/sites/{tenantId}/email', [SiteEmailSettingsController::class, 'edit'])->whereUuid('tenantId')->name('sites.email.edit');
        Route::put('/sites/{tenantId}/email', [SiteEmailSettingsController::class, 'update'])->whereUuid('tenantId')->name('sites.email.update');
        Route::prefix('/sites/{tenantId}/booking-chat')->whereUuid('tenantId')->name('sites.connections.')->group(function () {
            Route::get('/', [\App\Http\Controllers\SiteConnectionsController::class, 'edit'])->name('edit');
            Route::put('/', [\App\Http\Controllers\SiteConnectionsController::class, 'update'])->middleware('throttle:30,1')->name('update');
            Route::delete('/chat', [\App\Http\Controllers\SiteConnectionsController::class, 'removeChat'])->middleware('throttle:10,1')->name('chat.destroy');
        });
        // "What do you want to make?" and the ready-made setups.
        Route::get('/dashboard/start', [\App\Http\Controllers\StartController::class, 'index'])->name('start');
        Route::get('/dashboard/start/{setup}', [\App\Http\Controllers\StartController::class, 'show'])->where('setup', '[a-z]+')->name('start.setup');
        Route::post('/dashboard/start/{setup}', [\App\Http\Controllers\StartController::class, 'store'])->where('setup', '[a-z]+')->middleware('throttle:10,1')->name('start.make');
        // Which chatbot, booking page and site work together, on one screen.
        Route::get('/dashboard/connect', [\App\Http\Controllers\ConnectController::class, 'index'])->name('connect.index');
        Route::put('/dashboard/connect/chatbots/{deployment}', [\App\Http\Controllers\ConnectController::class, 'chatbot'])->whereUuid('deployment')->middleware('throttle:30,1')->name('connect.chatbot');
        Route::put('/dashboard/connect/pages/{page}', [\App\Http\Controllers\ConnectController::class, 'page'])->whereNumber('page')->middleware('throttle:30,1')->name('connect.page');
        // A domain is connected once and then opens any site or booking page.
        Route::controller(\App\Http\Controllers\DomainsController::class)->prefix('/dashboard/domains')->name('domains.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->middleware('throttle:20,1')->name('store');
            Route::post('/{domain}/check', 'check')->whereNumber('domain')->middleware('throttle:20,1')->name('check');
            Route::delete('/{domain}', 'destroy')->whereNumber('domain')->name('destroy');
            Route::post('/{domain}/addresses', 'open')->whereNumber('domain')->middleware('throttle:30,1')->name('addresses.store');
            Route::put('/addresses/{address}/main', 'main')->whereNumber('address')->name('addresses.main');
            Route::delete('/addresses/{address}', 'close')->whereNumber('address')->name('addresses.destroy');
        });
        Route::get('/billing', [\App\Http\Controllers\BillingController::class, 'index'])->name('billing.index');
        // Plans, add-ons and paying on one page.
        Route::prefix('/billing/checkout')->name('billing.checkout')->group(function () {
            Route::post('/trial', [\App\Http\Controllers\BillingCheckoutController::class, 'trial'])->middleware('throttle:10,1,billing-trial')->name('.trial');
            Route::get('/', [\App\Http\Controllers\BillingCheckoutController::class, 'show']);
            Route::post('/', [\App\Http\Controllers\BillingCheckoutController::class, 'pay'])->middleware('throttle:15,1,billing-pay')->name('.pay');
            Route::get('/done/{invoice}', [\App\Http\Controllers\BillingCheckoutController::class, 'done'])->whereUuid('invoice')->name('.done');
            Route::post('/{id}/paid', [\App\Http\Controllers\BillingCheckoutController::class, 'paid'])->whereUuid('id')->middleware('throttle:20,1,billing-paid')->name('.paid');
            Route::get('/{id}/status', [\App\Http\Controllers\BillingCheckoutController::class, 'status'])->whereUuid('id')->middleware('throttle:60,1,billing-status')->name('.status');
        });
        Route::patch('/billing/add-ons/{id}', [\App\Http\Controllers\BillingController::class, 'addon'])->whereUuid('id')->middleware('throttle:20,1,billing-addon')->name('billing.addon');
        Route::patch('/billing/renewal', [\App\Http\Controllers\BillingController::class, 'renewal'])->middleware('throttle:10,1')->name('billing.renewal');
        Route::get('/billing/invoices/{id}', [\App\Http\Controllers\BillingController::class, 'invoice'])->whereUuid('id')->name('billing.invoice');
        Route::get('/billing/payments/{deposit}/go', [\App\Http\Controllers\PlatformPaymentController::class, 'go'])->whereUuid('deposit')->middleware('throttle:30,1,payments-go')->name('payments.go');
        Route::get('/billing/payments/{deposit}/back', [\App\Http\Controllers\PlatformPaymentController::class, 'back'])->whereUuid('deposit')->middleware('throttle:30,1,payments-back')->name('payments.back');
        Route::get('/wallet', [WalletController::class, 'index'])->name('wallet.index');
        Route::post('/wallet/deposits', [WalletController::class, 'deposit'])->middleware('throttle:5,1')->name('wallet.deposit');
        Route::post('/wallet/withdrawals', [WalletController::class, 'withdraw'])->middleware('throttle:5,1')->name('wallet.withdraw');
        Route::prefix('/sites/{tenantId}/hotels')->whereUuid('tenantId')->name('sites.hotels.')->group(function () {
            Route::get('/', [HotelAdminController::class, 'index'])->name('index');
            Route::put('/palette', [HotelAdminController::class, 'palette'])->name('palette');
            Route::put('/home', [HotelAdminController::class, 'home'])->name('home');
            Route::post('/locations', [HotelAdminController::class, 'location'])->name('locations.store');
            Route::put('/locations/{locationId}', [HotelAdminController::class, 'location'])->whereNumber('locationId')->name('locations.update');
            Route::post('/rooms', [HotelAdminController::class, 'room'])->name('rooms.store');
            Route::put('/rooms/{roomId}', [HotelAdminController::class, 'room'])->whereNumber('roomId')->name('rooms.update');
            Route::post('/rooms/{roomId}/inventory', [HotelAdminController::class, 'inventory'])->whereNumber('roomId')->name('rooms.inventory');
            Route::post('/bookings/{bookingId}/decision', [HotelAdminController::class, 'decision'])->whereNumber('bookingId')->name('bookings.decision');
        });
        // An AI app asks to be connected by sign-in: the person approves here.
        Route::get('/oauth/authorize', [\App\Http\Controllers\McpSignInController::class, 'show'])->middleware('throttle:30,1,mcp-approve-page')->name('mcp.authorize');
        Route::post('/oauth/authorize', [\App\Http\Controllers\McpSignInController::class, 'decide'])->middleware('throttle:10,1,mcp-approve')->name('mcp.authorize.decide');
        // Connect AI: a person's connected apps, own keys for POST /mcp above, and own templates.
        Route::prefix('/connect-ai')->name('mcp.')->group(function () {
            Route::get('/', [\App\Http\Controllers\McpController::class, 'index'])->name('index');
            Route::post('/keys', [\App\Http\Controllers\McpController::class, 'store'])->middleware('throttle:10,1,mcp-keys')->name('keys.store');
            Route::delete('/keys/{id}', [\App\Http\Controllers\McpController::class, 'destroy'])->whereNumber('id')->name('keys.destroy');
            Route::get('/templates/{id}', [\App\Http\Controllers\McpController::class, 'preview'])->whereUuid('id')->name('templates.preview');
            Route::delete('/templates/{id}', [\App\Http\Controllers\McpController::class, 'destroyTemplate'])->whereUuid('id')->name('templates.destroy');
        });
        Route::get('/settings', [AccountSettingsController::class, 'edit'])->name('settings.edit');
        Route::put('/settings/profile', [AccountSettingsController::class, 'update'])->name('settings.profile');
        // Notifications on this person's devices (App\Services\Push\Alerts).
        Route::put('/settings/notifications', [\App\Http\Controllers\PushController::class, 'update'])->name('settings.notifications');
        Route::post('/settings/push', [\App\Http\Controllers\PushController::class, 'store'])->middleware('throttle:20,1,push-on')->name('settings.push');
        Route::delete('/settings/push', [\App\Http\Controllers\PushController::class, 'destroy'])->middleware('throttle:20,1,push-off')->name('settings.push.off');
        Route::post('/settings/push/test', [\App\Http\Controllers\PushController::class, 'test'])->middleware('throttle:5,1,push-test')->name('settings.push.test');
        Route::put('/settings/password', [AccountSettingsController::class, 'password'])->name('settings.password');
        Route::post('/settings/two-step', [\App\Http\Controllers\Auth\TwoStepController::class, 'begin'])->middleware('throttle:10,1')->name('settings.two-step');
        Route::put('/settings/two-step', [\App\Http\Controllers\Auth\TwoStepController::class, 'confirm'])->middleware('throttle:10,1')->name('settings.two-step.confirm');
        Route::post('/settings/two-step/codes', [\App\Http\Controllers\Auth\TwoStepController::class, 'codes'])->middleware('throttle:10,1')->name('settings.two-step.codes');
        Route::delete('/settings/two-step', [\App\Http\Controllers\Auth\TwoStepController::class, 'destroy'])->middleware('throttle:10,1')->name('settings.two-step.destroy');
    });
    Route::middleware(['auth', 'verified', 'can:manage-billing-catalog'])
        ->prefix('platform/plans')->name('platform.plans.')->group(function () {
            Route::get('/', [BillingPlanController::class, 'index'])->name('index');
            Route::get('/create', [BillingPlanController::class, 'create'])->name('create');
            Route::post('/', [BillingPlanController::class, 'store'])->name('store');
            Route::post('/suggested', [BillingPlanController::class, 'suggested'])->name('suggested');
            Route::get('/costs', [\App\Http\Controllers\PlatformCostsController::class, 'edit'])->name('costs');
            Route::put('/costs', [\App\Http\Controllers\PlatformCostsController::class, 'costs'])->middleware('throttle:20,1,platform-costs')->name('costs.update');
            Route::put('/trial', [\App\Http\Controllers\PlatformCostsController::class, 'trial'])->middleware('throttle:20,1,platform-trial')->name('trial.update');
            Route::patch('/to-do/{held}', [\App\Http\Controllers\BillingAddonController::class, 'done'])->whereUuid('held')->name('done');
            Route::prefix('/add-ons')->name('addons.')->whereUuid('addon')->group(function () {
                Route::get('/create', [\App\Http\Controllers\BillingAddonController::class, 'create'])->name('create');
                Route::post('/', [\App\Http\Controllers\BillingAddonController::class, 'store'])->name('store');
                Route::get('/{addon}/edit', [\App\Http\Controllers\BillingAddonController::class, 'edit'])->name('edit');
                Route::put('/{addon}', [\App\Http\Controllers\BillingAddonController::class, 'update'])->name('update');
                Route::post('/{addon}/copy', [\App\Http\Controllers\BillingAddonController::class, 'copy'])->name('copy');
                Route::patch('/{addon}/active', [\App\Http\Controllers\BillingAddonController::class, 'active'])->name('active');
                Route::delete('/{addon}', [\App\Http\Controllers\BillingAddonController::class, 'destroy'])->name('destroy');
            });
            Route::whereUuid('plan')->group(function () {
                Route::get('/{plan}/edit', [BillingPlanController::class, 'edit'])->name('edit');
                Route::put('/{plan}', [BillingPlanController::class, 'update'])->name('update');
                Route::post('/{plan}/copy', [BillingPlanController::class, 'copy'])->name('copy');
                Route::patch('/{plan}/active', [BillingPlanController::class, 'active'])->name('active');
                Route::delete('/{plan}', [BillingPlanController::class, 'destroy'])->name('destroy');
            });
        });
    Route::middleware(['auth', 'verified', 'can:manage-billing-catalog'])->prefix('platform/wallet')->name('platform.wallet.')->group(function () {
        Route::get('/', [PlatformWalletController::class, 'index'])->name('index');
        Route::put('/users/{userId}/fee', [PlatformWalletController::class, 'fee'])->whereNumber('userId')->name('fee');
        Route::post('/withdrawals/{withdrawalId}', [PlatformWalletController::class, 'review'])->whereUuid('withdrawalId')->name('review');
    });
    // Reminders that go out by themselves, and the mail server.
    Route::middleware(['auth', 'verified', 'can:manage-billing-catalog'])->prefix('platform/mail')->name('platform.mail')->controller(\App\Http\Controllers\PlatformMailController::class)->group(function () {
        Route::get('/', 'index');
        Route::put('/reminders/{rule}', 'rule')->whereIn('rule', array_keys(\App\Services\Platform\DripMails::RULES))->middleware('throttle:30,1,platform-mail-rule')->name('.rule');
        Route::post('/reminders/{rule}/example', 'example')->whereIn('rule', array_keys(\App\Services\Platform\DripMails::RULES))->middleware('throttle:10,1,platform-mail-example')->name('.example');
        Route::put('/server', 'server')->middleware('throttle:10,1,platform-mail-server')->name('.server');
        Route::post('/test', 'test')->middleware('throttle:5,1,platform-mail-test')->name('.test');
    });
    // Our app at Google: signing in with Google, calendars and Meet links.
    Route::middleware(['auth', 'verified', 'can:manage-billing-catalog'])->prefix('platform/google')->name('platform.google')->controller(\App\Http\Controllers\PlatformGoogleController::class)->group(function () {
        Route::get('/', 'edit');
        Route::put('/', 'update')->middleware('throttle:20,1,platform-google')->name('.update');
    });
    // Every menu item and its options, on or off for everybody (App\Platform\ToolCatalog).
    Route::middleware(['auth', 'verified', 'can:manage-billing-catalog'])->group(function () {
        Route::get('/platform/tools', [\App\Http\Controllers\PlatformToolsController::class, 'edit'])->name('platform.tools');
        Route::put('/platform/tools', [\App\Http\Controllers\PlatformToolsController::class, 'update'])->middleware('throttle:30,1')->name('platform.tools.update');
    });
    // Which marketplaces customers can connect, and our own apps there: their keys, and what to enter there.
    Route::middleware(['auth', 'verified', 'can:manage-billing-catalog'])->prefix('platform/people')->name('platform.people')->controller(\App\Http\Controllers\PlatformPeopleController::class)->group(function () {
        Route::get('/', 'index');
        Route::get('/sites', 'sites')->name('.sites');
        Route::post('/sites/{tenantId}/offline', 'suspendSite')->whereUuid('tenantId')->name('.sites.suspend');
        Route::post('/sites/{tenantId}/online', 'resumeSite')->whereUuid('tenantId')->name('.sites.resume');
        Route::get('/{person}', 'show')->whereNumber('person')->name('.show');
        Route::post('/{person}/lock', 'suspend')->whereNumber('person')->name('.suspend');
        Route::post('/{person}/unlock', 'resume')->whereNumber('person')->name('.resume');
    });
    Route::get('/platform/activity', [\App\Http\Controllers\ActivityController::class, 'platform'])->middleware(['auth', 'verified', 'can:manage-billing-catalog'])->name('platform.activity');
    Route::get('/sites/{tenantId}/activity', [\App\Http\Controllers\ActivityController::class, 'site'])->middleware(['auth', 'verified'])->whereUuid('tenantId')->name('sites.activity');
    Route::middleware(['auth', 'verified', 'can:manage-billing-catalog'])->prefix('platform/gateways')->name('platform.gateways')->group(function () {
        Route::get('/', [\App\Http\Controllers\PlatformGatewaysController::class, 'index']);
        Route::put('/company', [\App\Http\Controllers\PlatformGatewaysController::class, 'company'])->middleware('throttle:20,1,platform-company')->name('.company');
        Route::put('/{provider}', [\App\Http\Controllers\PlatformGatewaysController::class, 'update'])->whereIn('provider', array_keys(\App\Payments\Gateways::PROVIDERS))->middleware('throttle:20,1,platform-gateways')->name('.update');
        Route::post('/{provider}/check', [\App\Http\Controllers\PlatformGatewaysController::class, 'check'])->whereIn('provider', array_keys(\App\Payments\Gateways::PROVIDERS))->middleware('throttle:10,1,platform-gateways-check')->name('.check');
    });

    Route::middleware(['auth', 'verified', 'can:manage-billing-catalog'])->group(function () {
        Route::get('/platform/marketplaces', [\App\Http\Controllers\PlatformMarketplacesController::class, 'index'])->name('platform.marketplaces');
        Route::put('/platform/marketplaces', [\App\Http\Controllers\PlatformMarketplacesController::class, 'open'])->middleware('throttle:30,1,market-open')->name('platform.marketplaces.open');
        Route::put('/platform/marketplaces/{kind}', [\App\Http\Controllers\PlatformMarketplacesController::class, 'update'])->where('kind', '[a-z]+')->middleware('throttle:20,1,market-apps')->name('platform.marketplaces.update');
        Route::delete('/platform/marketplaces/{kind}', [\App\Http\Controllers\PlatformMarketplacesController::class, 'destroy'])->where('kind', '[a-z]+')->middleware('throttle:10,1,market-apps.destroy')->name('platform.marketplaces.destroy');
    });
    // Parcels sellers send with their own couriers: numbers, every parcel, people and their fees, and which couriers are open.
    Route::middleware(['auth', 'verified', 'can:manage-billing-catalog'])->prefix('platform/parcels')->name('platform.parcels')->controller(\App\Http\Controllers\PlatformParcelsController::class)->group(function () {
        Route::get('/', 'overview');
        Route::get('/all', 'index')->name('.all');
        Route::get('/people', 'people')->name('.people');
        Route::get('/people/{person}', 'person')->whereNumber('person')->name('.person');
        Route::put('/people/{person}', 'savePerson')->whereNumber('person')->middleware('throttle:30,1,parcel-terms')->name('.person.update');
        Route::get('/fees', 'fees')->name('.fees');
        Route::put('/fees', 'saveFees')->middleware('throttle:20,1,parcel-fees')->name('.fees.update');
        Route::get('/couriers', 'couriers')->name('.couriers');
        Route::put('/couriers', 'saveCouriers')->middleware('throttle:20,1,parcel-couriers')->name('.couriers.update');
        Route::get('/{parcel}', 'show')->whereUuid('parcel')->name('.show');
        // The platform's own courier, BharatShip (App\Services\Shipping\OwnCourier).
        Route::controller(\App\Http\Controllers\PlatformOwnCourierController::class)->group(function () {
            Route::get('/bharatship', 'edit')->name('.bharatship');
            Route::put('/bharatship', 'connect')->middleware('throttle:6,1,own-courier')->name('.bharatship.connect');
            Route::put('/bharatship/prices', 'prices')->middleware('throttle:20,1,own-courier-prices')->name('.bharatship.prices');
            Route::get('/cash', 'cash')->name('.cash');
            Route::post('/cash', 'payCash')->middleware('throttle:20,1,own-courier-cash')->name('.cash.pay');
            Route::post('/{parcel}/settle', 'settle')->whereUuid('parcel')->middleware('throttle:20,1,own-courier-settle')->name('.settle');
            Route::post('/{parcel}/correct', 'correct')->whereUuid('parcel')->middleware('throttle:20,1,own-courier-correct')->name('.correct');
        });
    });
    // Studio shipping rate card (stores that choose Studio shipping charge these rates).
    Route::middleware(['auth', 'verified', 'can:manage-templates'])->group(function () {
        Route::get('/platform/shipping', [PlatformShippingController::class, 'edit'])->name('platform.shipping');
        Route::put('/platform/shipping', [PlatformShippingController::class, 'update'])->name('platform.shipping.update');
    });
    // The platform's own sales and landing pages (App\Services\OwnSite): drafts are looked at and put live here.
    Route::middleware(['auth', 'verified', 'can:manage-templates'])->prefix('platform/website')->group(function () {
        Route::get('/', [\App\Http\Controllers\PlatformWebsiteController::class, 'show'])->name('platform.website');
        Route::post('/', [\App\Http\Controllers\PlatformWebsiteController::class, 'store'])->middleware('throttle:5,1')->name('platform.website.store');
        Route::put('/home', [\App\Http\Controllers\PlatformWebsiteController::class, 'home'])->middleware('throttle:20,1')->name('platform.website.home');
        Route::post('/publish', [\App\Http\Controllers\PlatformWebsiteController::class, 'publish'])->middleware('throttle:20,1')->name('platform.website.publish');
    });
    // Site templates: authored in a workspace with the editor, released to the gallery.
    Route::middleware(['auth', 'verified', 'can:manage-templates'])
        ->prefix('platform/templates')->name('platform.templates.')->group(function () {
            Route::get('/', [PlatformTemplateController::class, 'index'])->name('index');
            Route::get('/create', [PlatformTemplateController::class, 'create'])->name('create');
            Route::post('/', [PlatformTemplateController::class, 'store'])->middleware('throttle:20,1')->name('store');
            Route::post('/categories', [TemplateCategoryController::class, 'store'])->middleware('throttle:20,1')->name('categories.store');
            Route::delete('/categories/{category}', [TemplateCategoryController::class, 'destroy'])->whereNumber('category')->name('categories.destroy');
            Route::prefix('/{template}')->where(['template' => '[a-z][a-z0-9-]{2,39}'])->group(function () {
                Route::get('/', [PlatformTemplateController::class, 'show'])->name('show');
                Route::put('/', [PlatformTemplateController::class, 'update'])->name('update');
                Route::post('/workspace', [PlatformTemplateController::class, 'workspace'])->middleware('throttle:10,1')->name('workspace');
                Route::post('/release', [PlatformTemplateController::class, 'release'])->middleware('throttle:20,1')->name('release');
                Route::post('/visibility', [PlatformTemplateController::class, 'visibility'])->name('visibility');
                Route::post('/versions/{version}/restore', [PlatformTemplateController::class, 'restore'])
                    ->whereNumber('version')->name('versions.restore');
            });
        });
    Route::middleware(['auth', 'verified'])->group(function () {
        Route::get('/sites/{tenantId}/projects', [SiteProjectController::class, 'index'])
            ->whereUuid('tenantId')->name('sites.projects');
        Route::get('/sites/{tenantId}/projects/create', [SiteProjectController::class, 'create'])
            ->whereUuid('tenantId')->name('sites.projects.create');
        Route::post('/sites/{tenantId}/projects', [SiteProjectController::class, 'store'])
            ->whereUuid('tenantId')->name('sites.projects.store');
        Route::get('/sites/{tenantId}/projects/{projectId}/edit', [SiteProjectController::class, 'edit'])
            ->whereUuid('tenantId')->whereNumber('projectId')->name('sites.projects.edit');
        Route::put('/sites/{tenantId}/projects/{projectId}', [SiteProjectController::class, 'update'])
            ->whereUuid('tenantId')->whereNumber('projectId')->name('sites.projects.update');
        Route::delete('/sites/{tenantId}/projects/{projectId}', [SiteProjectController::class, 'destroy'])
            ->whereUuid('tenantId')->whereNumber('projectId')->name('sites.projects.destroy');
        Route::get('/sites/{tenantId}/products', [SiteProductController::class, 'index'])
            ->whereUuid('tenantId')->name('sites.products');
        Route::get('/sites/{tenantId}/products/create', [SiteProductController::class, 'create'])
            ->whereUuid('tenantId')->name('sites.products.create');
        Route::post('/sites/{tenantId}/products', [SiteProductController::class, 'store'])
            ->whereUuid('tenantId')->name('sites.products.store');
        Route::get('/sites/{tenantId}/products/{productId}/edit', [SiteProductController::class, 'edit'])
            ->whereUuid('tenantId')->whereNumber('productId')->name('sites.products.edit');
        Route::put('/sites/{tenantId}/products/{productId}', [SiteProductController::class, 'update'])
            ->whereUuid('tenantId')->whereNumber('productId')->name('sites.products.update');
        Route::delete('/sites/{tenantId}/products/{productId}', [SiteProductController::class, 'destroy'])
            ->whereUuid('tenantId')->whereNumber('productId')->name('sites.products.destroy');
        // Catalogue: the category tree and collections of a store.
        Route::prefix('/sites/{tenantId}')->whereUuid('tenantId')->group(function () {
            Route::get('/categories', [SiteCategoryController::class, 'index'])->name('sites.categories');
            Route::get('/categories/create', [SiteCategoryController::class, 'create'])->name('sites.categories.create');
            Route::post('/categories', [SiteCategoryController::class, 'store'])->name('sites.categories.store');
            Route::get('/categories/{categoryId}/edit', [SiteCategoryController::class, 'edit'])
                ->whereNumber('categoryId')->name('sites.categories.edit');
            Route::put('/categories/{categoryId}', [SiteCategoryController::class, 'update'])
                ->whereNumber('categoryId')->name('sites.categories.update');
            Route::post('/categories/{categoryId}/move', [SiteCategoryController::class, 'move'])
                ->whereNumber('categoryId')->name('sites.categories.move');
            Route::delete('/categories/{categoryId}', [SiteCategoryController::class, 'destroy'])
                ->whereNumber('categoryId')->name('sites.categories.destroy');
            Route::get('/collections', [SiteCollectionController::class, 'index'])->name('sites.collections');
            Route::get('/collections/create', [SiteCollectionController::class, 'create'])->name('sites.collections.create');
            Route::post('/collections', [SiteCollectionController::class, 'store'])->name('sites.collections.store');
            Route::get('/collections/{collectionId}/edit', [SiteCollectionController::class, 'edit'])
                ->whereNumber('collectionId')->name('sites.collections.edit');
            Route::put('/collections/{collectionId}', [SiteCollectionController::class, 'update'])
                ->whereNumber('collectionId')->name('sites.collections.update');
            Route::delete('/collections/{collectionId}', [SiteCollectionController::class, 'destroy'])
                ->whereNumber('collectionId')->name('sites.collections.destroy');
        });
        // The sample products or projects a new site started with (StarterContent).
        Route::delete('/sites/{tenantId}/samples', [\App\Http\Controllers\SiteSampleController::class, 'destroy'])
            ->whereUuid('tenantId')->name('sites.samples.destroy');
        // Leads: messages visitors send through the site's forms (design/notes/LEADS.md).
        Route::prefix('/sites/{tenantId}/leads')->whereUuid('tenantId')->group(function () {
            Route::get('/', [SiteLeadController::class, 'index'])->name('sites.leads');
            Route::get('/export', [SiteLeadController::class, 'export'])->middleware('throttle:10,1')->name('sites.leads.export');
            Route::get('/{leadId}', [SiteLeadController::class, 'show'])->whereNumber('leadId')->name('sites.leads.show');
            Route::get('/{leadId}/photo', [SiteLeadController::class, 'attachment'])->whereNumber('leadId')->name('sites.leads.attachment');
            Route::patch('/{leadId}/status', [SiteLeadController::class, 'status'])->whereNumber('leadId')->name('sites.leads.status');
            Route::delete('/{leadId}', [SiteLeadController::class, 'destroy'])->whereNumber('leadId')->name('sites.leads.destroy');
        });
        // The old design screen's address now opens the page builder.
        Route::get('/sites/{tenantId}/design', [SiteEditorController::class, 'design'])
            ->whereUuid('tenantId')->name('sites.design');

        // Page builder: editor screen, draft preview and the editor's JSON API.
        Route::get('/sites/{tenantId}/editor', [SiteEditorController::class, 'show'])
            ->whereUuid('tenantId')->name('sites.editor');
        Route::get('/sites/{tenantId}/editor/custom-code', [SiteCustomCodeController::class, 'edit'])
            ->whereUuid('tenantId')->name('sites.editor.custom-code');
        Route::put('/sites/{tenantId}/editor/custom-code', [SiteCustomCodeController::class, 'update'])
            ->whereUuid('tenantId')->name('sites.editor.custom-code.update');
        Route::post('/sites/{tenantId}/editor/custom-code/publish', [SiteCustomCodeController::class, 'publish'])
            ->whereUuid('tenantId')->name('sites.editor.custom-code.publish');
        Route::get('/sites/{tenantId}/preview/{pageId?}', SitePreviewController::class)
            ->whereUuid('tenantId')->whereNumber('pageId')->name('sites.preview');
        Route::middleware(ForceJsonResponse::class)->prefix('/sites/{tenantId}')->whereUuid('tenantId')->group(function () {
            Route::get('/editor/state', [SiteEditorController::class, 'state'])->name('sites.editor.state');
            Route::get('/editor/products', [SiteEditorController::class, 'products'])->name('sites.editor.products');
            Route::post('/editor/pages', [SiteEditorController::class, 'storePage'])->name('sites.editor.pages.store');
            Route::post('/editor/ai/plan', [EditorAiController::class, 'plan'])->middleware('throttle:10,1')->name('sites.editor.ai.plan');
            Route::get('/editor/pages/{pageId}', [SiteEditorController::class, 'page'])
                ->whereNumber('pageId')->name('sites.editor.pages.show');
            Route::put('/editor/pages/{pageId}', [SiteEditorController::class, 'updatePage'])
                ->whereNumber('pageId')->name('sites.editor.pages.update');
            Route::delete('/editor/pages/{pageId}', [SiteEditorController::class, 'destroyPage'])
                ->whereNumber('pageId')->name('sites.editor.pages.destroy');
            Route::put('/editor/theme', [SiteEditorController::class, 'updateTheme'])->name('sites.editor.theme');
            Route::post('/editor/template', [SiteEditorController::class, 'applyTemplate'])->middleware('throttle:10,1')->name('sites.editor.template');
            Route::post('/editor/template/undo', [SiteEditorController::class, 'undoTemplate'])->middleware('throttle:10,1')->name('sites.editor.template.undo');
            Route::post('/editor/publish', [SiteEditorController::class, 'publish'])->name('sites.editor.publish');
            Route::get('/editor/revisions', [SiteEditorController::class, 'revisions'])->name('sites.editor.revisions');
            Route::post('/editor/revisions/{revisionId}/restore', [SiteEditorController::class, 'restore'])
                ->whereNumber('revisionId')->name('sites.editor.revisions.restore');
            Route::get('/media', [SiteMediaController::class, 'index'])->name('sites.media.index');
            Route::post('/media', [SiteMediaController::class, 'store'])->middleware('throttle:60,1')->name('sites.media.store');
            Route::patch('/media/{mediaId}', [SiteMediaController::class, 'update'])
                ->whereNumber('mediaId')->name('sites.media.update');
            Route::delete('/media/{mediaId}', [SiteMediaController::class, 'destroy'])
                ->whereNumber('mediaId')->name('sites.media.destroy');
        });
        Route::get('/sites/{tenantId}/team', [WorkspaceInvitationController::class, 'team'])
            ->whereUuid('tenantId')->name('sites.team');
        Route::post('/sites/{tenantId}/invitations', [WorkspaceInvitationController::class, 'store'])
            ->middleware('throttle:10,1')->whereUuid('tenantId')->name('sites.invitations.store');
        Route::post('/sites/{tenantId}/invitations/{invitationId}/revoke', [WorkspaceInvitationController::class, 'revoke'])
            ->whereUuid('tenantId')->whereNumber('invitationId')->name('sites.invitations.revoke');
        Route::post('/sites/{tenantId}/team/{memberId}/remove', [WorkspaceInvitationController::class, 'remove'])
            ->whereUuid('tenantId')->whereNumber('memberId')->name('sites.team.remove');
        Route::post('/sites/{tenantId}/team/{memberId}/account', [WorkspaceInvitationController::class, 'account'])
            ->whereUuid('tenantId')->whereNumber('memberId')->name('sites.team.account');
        Route::prefix('/sites/{tenantId}')->whereUuid('tenantId')->controller(\App\Http\Controllers\StoreCustomerController::class)->group(function () {
            Route::get('/customers', 'index')->name('sites.customers');
            Route::get('/customers/export', 'export')->middleware('throttle:10,1')->name('sites.customers.export');
            Route::get('/customers/{customer}', 'show')->whereNumber('customer')->name('sites.customers.show');
            Route::get('/carts', 'carts')->name('sites.carts');
            Route::put('/carts/reminders', 'reminders')->name('sites.carts.reminders');
            Route::post('/carts/{cart}/remind', 'remind')->whereNumber('cart')->middleware('throttle:30,1')->name('sites.carts.remind');
        });
        Route::prefix('/sites/{tenantId}/products-import')->whereUuid('tenantId')->name('sites.products.import')->controller(\App\Http\Controllers\ProductImportController::class)->group(function () {
            Route::get('/', 'create');
            Route::get('/sample', 'sample')->name('.sample');
            Route::post('/', 'run')->middleware('throttle:10,1')->name('.run');
        });
        Route::prefix('/sites/{tenantId}/posts')->whereUuid('tenantId')->name('sites.posts')->controller(\App\Http\Controllers\SitePostController::class)->group(function () {
            Route::get('/', 'index');
            Route::get('/new', 'create')->name('.create');
            Route::post('/', 'store')->middleware('throttle:30,1')->name('.store');
            Route::get('/{post}', 'edit')->whereNumber('post')->name('.edit');
            Route::put('/{post}', 'update')->whereNumber('post')->middleware('throttle:60,1')->name('.update');
            Route::delete('/{post}', 'destroy')->whereNumber('post')->name('.destroy');
        });
        Route::prefix('/sites/{tenantId}')->whereUuid('tenantId')->controller(\App\Http\Controllers\SiteLiveController::class)->group(function () {
            Route::get('/visitors', 'visits')->name('sites.visits');
            Route::get('/live', 'show')->name('sites.live');
            Route::post('/live/plan', 'plan')->name('sites.live.plan');
            Route::delete('/live/plan', 'unplan')->name('sites.live.unplan');
            Route::post('/live/redirects', 'addRedirect')->name('sites.live.redirects.store');
            Route::delete('/live/redirects/{redirect}', 'removeRedirect')->whereNumber('redirect')->name('sites.live.redirects.destroy');
            Route::post('/live/domains', 'addDomain')->middleware('throttle:20,1')->name('sites.live.domains.store');
            Route::put('/live/domains/main', 'mainDomain')->name('sites.live.domains.main');
            Route::post('/live/domains/{domain}/check', 'checkDomain')->whereNumber('domain')->middleware('throttle:20,1')->name('sites.live.domains.check');
            Route::delete('/live/domains/{domain}', 'removeDomain')->whereNumber('domain')->name('sites.live.domains.destroy');
        });
        Route::prefix('/sites/{tenantId}/ownership')->whereUuid('tenantId')->name('sites.ownership')->controller(\App\Http\Controllers\SiteOwnershipController::class)->group(function () {
            Route::get('/', 'show');
            Route::post('/offer', 'offer')->middleware('throttle:10,1')->name('.offer');
            Route::delete('/offer', 'withdraw')->name('.withdraw');
            Route::delete('/', 'destroy')->middleware('throttle:10,1')->name('.destroy');
            Route::post('/restore', 'restore')->middleware('throttle:10,1')->name('.restore');
        });
        Route::get('/handover/{token}', [\App\Http\Controllers\SiteOwnershipController::class, 'showOffer'])->where('token', '[a-f0-9]{64}')->name('handover.show');
        Route::post('/handover/{token}', [\App\Http\Controllers\SiteOwnershipController::class, 'accept'])->middleware('throttle:10,1')->where('token', '[a-f0-9]{64}')->name('handover.accept');
        Route::get('/invitations/{token}', [WorkspaceInvitationController::class, 'showAccept'])
            ->where('token', '[a-fA-F0-9]{64}')->name('invitations.show');
        Route::post('/invitations/{token}', [WorkspaceInvitationController::class, 'accept'])
            ->middleware('throttle:10,1')->where('token', '[a-fA-F0-9]{64}')->name('invitations.accept');

        Route::get('/sites/{tenantId}/orders', [StoreOrderController::class, 'index'])
            ->whereUuid('tenantId')->name('admin.orders.index');
        Route::get('/sites/{tenantId}/orders/{orderId}', [StoreOrderController::class, 'show'])
            ->whereUuid('tenantId')->whereNumber('orderId')->name('admin.orders.show');
        Route::patch('/sites/{tenantId}/orders/{orderId}/status', [StoreOrderController::class, 'updateStatus'])
            ->whereUuid('tenantId')->whereNumber('orderId')->name('admin.orders.update-status');
        Route::patch('/sites/{tenantId}/orders/{orderId}/paid', [StoreOrderController::class, 'markPaid'])
            ->whereUuid('tenantId')->whereNumber('orderId')->name('admin.orders.mark-paid');
        Route::post('/sites/{tenantId}/orders/{orderId}/refund', [StoreOrderController::class, 'refund'])
            ->whereUuid('tenantId')->whereNumber('orderId')->middleware('throttle:10,1,order-refund')->name('admin.orders.refund');
        Route::post('/sites/{tenantId}/payment-settings/{provider}/check', [StorePaymentSettingsController::class, 'check'])
            ->whereUuid('tenantId')->whereIn('provider', array_keys(\App\Payments\Gateways::PROVIDERS))->middleware('throttle:10,1,gateway-check')->name('admin.payment-settings.check');
        Route::get('/sites/{tenantId}/orders/{orderId}/invoice', [StoreOrderController::class, 'invoice'])->whereUuid('tenantId')->whereNumber('orderId')->name('admin.orders.invoice');
        Route::get('/sites/{tenantId}/business', [\App\Http\Controllers\SiteBusinessController::class, 'edit'])->whereUuid('tenantId')->name('sites.business');
        Route::put('/sites/{tenantId}/business', [\App\Http\Controllers\SiteBusinessController::class, 'update'])->whereUuid('tenantId')->name('sites.business.update');
        Route::prefix('/sites/{tenantId}/coupons')->whereUuid('tenantId')->whereNumber('coupon')->name('admin.coupons.')->group(function () {
            Route::get('/', [\App\Http\Controllers\StoreCouponController::class, 'index'])->name('index');
            Route::post('/', [\App\Http\Controllers\StoreCouponController::class, 'store'])->name('store');
            Route::put('/{coupon}', [\App\Http\Controllers\StoreCouponController::class, 'update'])->name('update');
            Route::delete('/{coupon}', [\App\Http\Controllers\StoreCouponController::class, 'destroy'])->name('destroy');
        });
        // Parcels with the seller's own couriers (App\Services\Shipping).
        Route::prefix('/sites/{tenantId}')->whereUuid(['tenantId', 'parcel'])->whereNumber(['orderId', 'account'])->group(function () {
            Route::controller(\App\Http\Controllers\StoreParcelController::class)->name('admin.parcels.')->group(function () {
                Route::get('/parcels', 'index')->name('index');
                Route::post('/parcels/refresh', 'refreshAll')->middleware('throttle:3,10,parcels-all')->name('refresh-all');
                Route::get('/parcels/send', 'bulk')->name('bulk');
                Route::post('/parcels/send', 'storeBulk')->middleware('throttle:10,1,parcels-bulk')->name('bulk.store');
                Route::get('/parcels/{parcel}', 'show')->name('show');
                Route::post('/parcels/{parcel}/refresh', 'refresh')->middleware('throttle:30,1,parcels-refresh')->name('refresh');
                Route::post('/parcels/{parcel}/cancel', 'cancel')->middleware('throttle:20,1,parcels-cancel')->name('cancel');
                Route::post('/parcels/{parcel}/settle', 'settle')->middleware('throttle:20,1,parcels-settle')->name('settle');
                Route::get('/parcels/{parcel}/label', 'label')->middleware('throttle:60,1,parcels-label')->name('label');
                Route::get('/orders/{orderId}/send', 'create')->name('create');
                Route::post('/orders/{orderId}/send', 'store')->middleware('throttle:30,1,parcels-send')->name('store');
                Route::post('/orders/{orderId}/quote', 'quote')->middleware('throttle:20,1,parcels-quote')->name('quote');
            });
            Route::controller(\App\Http\Controllers\StoreCourierController::class)->prefix('/couriers')->name('admin.couriers.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/connect/{courier}', 'create')->whereIn('courier', array_keys(\App\Platform\CourierCatalog::all()))->name('create');
                Route::post('/connect/{courier}', 'store')->whereIn('courier', array_keys(\App\Platform\CourierCatalog::all()))->middleware('throttle:10,1,couriers-connect')->name('store');
                Route::get('/{account}', 'edit')->name('edit');
                Route::put('/{account}', 'update')->middleware('throttle:10,1,couriers-connect')->name('update');
                Route::put('/{account}/place', 'place')->middleware('throttle:10,1,couriers-place')->name('place');
                Route::patch('/{account}/pause', 'pause')->name('pause');
                Route::delete('/{account}', 'destroy')->name('destroy');
            });
        });
        Route::get('/sites/{tenantId}/payment-settings', [StorePaymentSettingsController::class, 'edit'])
            ->whereUuid('tenantId')->name('admin.payment-settings');
        Route::put('/sites/{tenantId}/payment-settings', [StorePaymentSettingsController::class, 'update'])
            ->whereUuid('tenantId')->name('admin.payment-settings.update');
        Route::put('/sites/{tenantId}/payment-settings/cod', [StorePaymentSettingsController::class, 'updateCod'])
            ->whereUuid('tenantId')->name('admin.payment-settings.cod');
        Route::get('/sites/{tenantId}/shipping', [StoreShippingController::class, 'edit'])
            ->whereUuid('tenantId')->name('admin.shipping-settings');
        Route::put('/sites/{tenantId}/shipping', [StoreShippingController::class, 'update'])
            ->whereUuid('tenantId')->name('admin.shipping-settings.update');
        Route::post('/sites/{tenantId}/orders/{orderId}/ship', [StoreOrderController::class, 'ship'])
            ->whereUuid('tenantId')->whereNumber('orderId')->name('admin.orders.ship');
    });
});
