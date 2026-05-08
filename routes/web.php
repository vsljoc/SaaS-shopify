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

Route::prefix('auth')->middleware(['guest'])->group(function () {
   Route::get('login', [AuthController::class, 'normalUserLoginShow'])->name('login');
});


// protected routes for authenticated users
Route::middleware(['auth'])->group(function () {
   Route::get('/dashboard', [AuthController::class, 'dashboard'])->name('dashboard');
});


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
