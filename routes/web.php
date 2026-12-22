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

Route::middleware('central')->group(function () {
    Route::post('/webhooks/platform/{provider}', [PlatformWebhookController::class, 'receive'])
        ->whereIn('provider', ['stripe', 'razorpay'])
        ->withoutMiddleware(ValidateCsrfToken::class)
        ->name('platform.webhooks.receive');

    Route::prefix('auth')->middleware('guest')->group(function () {
        Route::get('/register', [AuthController::class, 'normalUserRegisterShow'])->name('auth.register.show');
        Route::post('/register', [AuthController::class, 'normalUserRegister'])->middleware('throttle:5,1')->name('auth.register');
        Route::get('/login', [AuthController::class, 'normalUserLoginShow'])->name('login');
        Route::post('/login', [AuthController::class, 'normalUserLogin'])->middleware('throttle:central-login')->name('auth.login');
    });

    Route::get('/dashboard', [AuthController::class, 'dashboard'])->middleware('auth')->name('dashboard');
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
        Route::get('/platform/editor-ai', [PlatformEditorAiController::class, 'edit'])->name('platform.editor-ai.edit');
        Route::put('/platform/editor-ai', [PlatformEditorAiController::class, 'update'])->middleware('throttle:5,1')->name('platform.editor-ai.update');
        Route::get('/sites/{tenantId}/email', [SiteEmailSettingsController::class, 'edit'])->whereUuid('tenantId')->name('sites.email.edit');
        Route::put('/sites/{tenantId}/email', [SiteEmailSettingsController::class, 'update'])->whereUuid('tenantId')->name('sites.email.update');
        Route::get('/wallet', [WalletController::class, 'index'])->name('wallet.index');
        Route::post('/wallet/deposits', [WalletController::class, 'deposit'])->middleware('throttle:5,1')->name('wallet.deposit');
        Route::post('/wallet/withdrawals', [WalletController::class, 'withdraw'])->middleware('throttle:5,1')->name('wallet.withdraw');
        Route::prefix('/sites/{tenantId}/hotels')->whereUuid('tenantId')->name('sites.hotels.')->group(function () {
            Route::get('/', [HotelAdminController::class, 'index'])->name('index');
            Route::put('/palette', [HotelAdminController::class, 'palette'])->name('palette');
            Route::post('/locations', [HotelAdminController::class, 'location'])->name('locations.store');
            Route::put('/locations/{locationId}', [HotelAdminController::class, 'location'])->whereNumber('locationId')->name('locations.update');
            Route::post('/rooms', [HotelAdminController::class, 'room'])->name('rooms.store');
            Route::put('/rooms/{roomId}', [HotelAdminController::class, 'room'])->whereNumber('roomId')->name('rooms.update');
            Route::post('/rooms/{roomId}/inventory', [HotelAdminController::class, 'inventory'])->whereNumber('roomId')->name('rooms.inventory');
            Route::post('/bookings/{bookingId}/decision', [HotelAdminController::class, 'decision'])->whereNumber('bookingId')->name('bookings.decision');
        });
        Route::get('/settings', [AccountSettingsController::class, 'edit'])->name('settings.edit');
        Route::put('/settings/profile', [AccountSettingsController::class, 'update'])->name('settings.profile');
        Route::put('/settings/password', [AccountSettingsController::class, 'password'])->name('settings.password');
    });
    Route::middleware(['auth', 'verified', 'can:manage-billing-catalog'])
        ->prefix('platform/plans')->name('platform.plans.')->group(function () {
            Route::get('/', [BillingPlanController::class, 'index'])->name('index');
            Route::get('/create', [BillingPlanController::class, 'create'])->name('create');
            Route::post('/', [BillingPlanController::class, 'store'])->name('store');
        });
    Route::middleware(['auth', 'verified', 'can:manage-billing-catalog'])->prefix('platform/wallet')->name('platform.wallet.')->group(function () {
        Route::get('/', [PlatformWalletController::class, 'index'])->name('index');
        Route::put('/users/{userId}/fee', [PlatformWalletController::class, 'fee'])->whereNumber('userId')->name('fee');
        Route::post('/withdrawals/{withdrawalId}', [PlatformWalletController::class, 'review'])->whereUuid('withdrawalId')->name('review');
    });
    // Studio shipping rate card (stores that choose Studio shipping charge these rates).
    Route::middleware(['auth', 'verified', 'can:manage-templates'])->group(function () {
        Route::get('/platform/shipping', [PlatformShippingController::class, 'edit'])->name('platform.shipping');
        Route::put('/platform/shipping', [PlatformShippingController::class, 'update'])->name('platform.shipping.update');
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
