<?php

use Illuminate\Support\Facades\Route;

// Serve the Vue 3 SPA for all non-API routes
Route::view('/{any?}', 'app')->where('any', '^(?!api|uploads).*$');
