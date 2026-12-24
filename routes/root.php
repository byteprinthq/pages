<?php

use Illuminate\Support\Facades\Route;
use Pages\PublicController;

// /pages/...: open to everybody. The session is read, so that pages for people signed in open for them.
Route::get('/links.json', [PublicController::class, 'links']);
Route::get('/{slug}', [PublicController::class, 'show'])->where('slug', '[a-z0-9][a-z0-9-]{0,63}');
