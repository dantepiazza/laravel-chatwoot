<?php

use Illuminate\Support\Facades\Route;
use Dantepiazza\LaravelChatwoot\Http\Controllers\ChatwootWebhookController;

Route::post('v1/chatwoot/{flow}', ChatwootWebhookController::class);
