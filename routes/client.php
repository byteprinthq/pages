<?php

use Illuminate\Support\Facades\Route;
use Pages\AgreeController;

// /api/client/extensions/pages: agreeing, for oneself only.
Route::post('/agree', [AgreeController::class, 'store']);
