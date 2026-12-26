<?php

use Illuminate\Support\Facades\Route;
use Pages\AdminController;

// /api/admin/extensions/pages: administrators only, the panel sees to it.
Route::get('/pages', [AdminController::class, 'index']);
Route::post('/pages', [AdminController::class, 'store']);
Route::put('/order', [AdminController::class, 'order']);
Route::post('/links', [Pages\LinksController::class, 'store']);
Route::put('/links/{link}', [Pages\LinksController::class, 'update'])->where('link', '[0-9]{1,9}');
Route::delete('/links/{link}', [Pages\LinksController::class, 'destroy'])->where('link', '[0-9]{1,9}');
Route::post('/preview', [AdminController::class, 'preview']);
Route::get('/outline', [AdminController::class, 'outline']);
Route::get('/agreements.csv', [AdminController::class, 'export']);
Route::get('/pages/{entry}', [AdminController::class, 'show'])->where('entry', '[0-9]{1,9}');
Route::put('/pages/{entry}', [AdminController::class, 'update'])->where('entry', '[0-9]{1,9}');
Route::delete('/pages/{entry}', [AdminController::class, 'destroy'])->where('entry', '[0-9]{1,9}');
Route::post('/pages/{entry}/publish', [AdminController::class, 'publish'])->where('entry', '[0-9]{1,9}');
Route::post('/pages/{entry}/withdraw', [AdminController::class, 'withdraw'])->where('entry', '[0-9]{1,9}');
Route::get('/pages/{entry}/versions/{number}', [AdminController::class, 'version'])->where(['entry' => '[0-9]{1,9}', 'number' => '[0-9]{1,9}']);
Route::post('/pages/{entry}/versions/{number}/restore', [AdminController::class, 'restore'])->where(['entry' => '[0-9]{1,9}', 'number' => '[0-9]{1,9}']);
Route::get('/pages/{entry}/agreements', [AdminController::class, 'agreements'])->where('entry', '[0-9]{1,9}');
