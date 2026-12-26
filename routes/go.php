<?php

use Illuminate\Support\Facades\Route;
use Pages\LinksController;

// /go/...: short links, open to everybody. They ask nobody who they are, so they start no session and leave no cookie.
Route::get('/{name}', [LinksController::class, 'go'])->where('name', '[a-z0-9][a-z0-9-]{0,63}')->withoutMiddleware('web');
