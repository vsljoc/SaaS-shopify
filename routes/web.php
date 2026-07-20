<?php
declare(strict_types=1);
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\AuthController;

Route::get('/', function () {
    return view('home');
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
   //include modules routes
   require_once base_path('/Modules/Tanent/routes/web.php');
   Route::get('/dashboard', [AuthController::class, 'dashboard'])->name('dashboard');

});

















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
