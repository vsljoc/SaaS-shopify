<?php

use Illuminate\Support\Facades\Route;
use Modules\Tanent\Http\Controllers\TanentController;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::resource('tanents', TanentController::class)->names('tanent');
});
