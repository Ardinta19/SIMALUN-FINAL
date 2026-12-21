<?php

use App\Http\Controllers\XenditWebhookController;
use Illuminate\Support\Facades\Route;

// Endpoint non-session untuk webhook server-to-server. Selalu tertutup secara
// default; belum boleh dikonfigurasi di dashboard Xendit untuk transaksi nyata.
Route::post('/webhooks/xendit', XenditWebhookController::class)->name('xendit.webhook');
