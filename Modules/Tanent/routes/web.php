<?php
declare(strict_types=1);
use Illuminate\Support\Facades\Route;
use Modules\Tanent\Http\Controllers\Tenant\TenantController;
Route::get('/make-commerce', [TenantController::class, 'makeCommerce'])->name('makecommerce');
Route::post('/build-ecommerce', [TenantController::class, 'buildEcommerce'])->name('buildecommerce');
Route::get('/make-website', [TenantController::class, 'makeWebsite'])->name('makewebsite');
Route::post('/build-website', [TenantController::class, 'buildDynamicWebsite'])->name('buildwebsite');
