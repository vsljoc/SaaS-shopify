<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\AuthController;
Route::get('/', function () {
    return view('welcome');
});

Route::prefix('auth')->name('auth.')->middleware(['guest'])->group(function () {
    Route::get('/register', [AuthController::class, 'normalUserRegisterShow'])->name('register.show');
    Route::post('/register', [AuthController::class, 'normalUserRegister'])->name('register');
});

