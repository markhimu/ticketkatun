<?php

use Illuminate\Support\Facades\Route;

// The API host serves no pages. Send humans to the public site.
Route::get('/', fn () => redirect()->away(config('ticketkatun.frontend_url')));
