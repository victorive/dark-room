<?php

use App\Http\Controllers\Webhooks\PixelforgeWebhookController;
use Illuminate\Support\Facades\Route;

// Outside the `web` group: no session or CSRF. The HMAC signature is the authentication.
Route::post('webhooks/pixelforge', PixelforgeWebhookController::class)
    ->middleware('throttle:600,1')
    ->name('webhooks.pixelforge');
