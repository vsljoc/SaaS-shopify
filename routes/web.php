<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\AuthController;

Route::get('/', function () {
    return view('welcome');
});

Route::prefix('auth')->name('auth.')->middleware(['guest'])->group(function () {
    Route::get('/register', [AuthController::class, 'normalUserRegisterShow'])->name('register.show');
    Route::post('/register', [AuthController::class, 'normalUserRegister'])->name('register');

    Route::get('/login', [AuthController::class, 'normalUserLoginShow'])->name('login.show');
    Route::post('/login', [AuthController::class, 'normalUserLogin'])->name('login');
});

Route::middleware(['auth'])->group(function () {

    // The main router: Determines where to send the user based on role
    Route::get('/dashboard', [AuthController::class, 'dashboard'])->name('dashboard');


    // ---------------------------------------------------------
    // SUPER ADMIN ONLY ROUTES
    // ---------------------------------------------------------
    Route::middleware([RoleMiddleware::class . ':super_admin'])->prefix('super-admin')->group(function () {

        Route::get('/dashboard', [SuperAdminController::class, 'dashboard'])->name('super_admin.dashboard');
        Route::get('/users', [SuperAdminController::class, 'manageUsers'])->name('super_admin.users');
        // Add routes here to change plans, revoke permissions, etc.

    });


    // ---------------------------------------------------------
    // ADMIN (STORE OWNER) ONLY ROUTES
    // ---------------------------------------------------------
    Route::middleware([RoleMiddleware::class . ':admin'])->prefix('admin')->group(function () {

        Route::get('/dashboard', [AdminController::class, 'dashboard'])->name('admin.dashboard');
        Route::get('/setup', [AdminController::class, 'setupStore'])->name('admin.setup');
        // Add routes here for managing their specific store's inventory, traffic, etc.

    });


    // ---------------------------------------------------------
    // GUEST (END USER) ONLY ROUTES
    // ---------------------------------------------------------
    Route::middleware([RoleMiddleware::class . ':guest'])->prefix('user')->group(function () {

        // This is the dashboard for the person buying from the ecom store
        // If they don't have a specific dashboard yet, you can leave this empty or route it to their order history
        // Route::get('/orders', [UserController::class, 'orders'])->name('guest.orders');

    });
});
Route::middleware(['auth'])->group(function () {
    Route::get('/dashboard', [AuthController::class, 'dashboard'])->name('dashboard');

    // Super Admin Only
    Route::middleware(['role:super_admin'])->group(function () {
        Route::get('/super-admin/settings', [SuperAdminController::class, 'index']);
    });

    // Admin Only
    Route::middleware(['role:admin'])->group(function () {
        Route::get('/admin/store', [AdminController::class, 'manage']);
    });
});

Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
Route::get('/ecom/create', function () {
    return "Ecommerce Create Page";
})->name('ecom.create');

Route::get('/dynamic/create', function () {
    return "Dynamic Create Page";
})->name('dynamic.create');
















// Super Admin Login:

// Email: super@test.com

// Password: password

// (Should redirect to the Red dashboard)

// Admin (Store Owner) Login:

// Email: admin@test.com

// Password: password

// (Should redirect to the Blue dashboard)

// Guest (End User) Login:

// Email: guest@test.com

// Password: password

// (Should redirect to the Green dashboard)