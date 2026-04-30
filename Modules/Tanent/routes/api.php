<?php

use Illuminate\Support\Facades\Route;
use Modules\Tanent\Http\Controllers\TanentController;

Route::middleware(['auth:sanctum'])->prefix('v1')->group(function () {
    Route::apiResource('tanents', TanentController::class)->names('tanent');
});
