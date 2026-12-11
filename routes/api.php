<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CheckInController;
use App\Http\Controllers\PartyConfigController;
use App\Http\Controllers\PassController;
use App\Http\Controllers\RsvpController;
use App\Http\Controllers\RsvpReviewController;
use App\Http\Controllers\WahaWebhookController;
use App\Http\Controllers\WhatsappConnectionController;
use App\Http\Controllers\WhatsappMessageController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('v1.')->group(function () {
    Route::get('/party', [PartyConfigController::class, 'show'])->name('party.show');
    Route::post('/rsvps', [RsvpController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('rsvps.store');

    Route::get('/passes/{token}', [PassController::class, 'show'])
        ->middleware('throttle:30,1')
        ->name('passes.show');

    // Delivery reports from the WAHA server, signed with WAHA_WEBHOOK_SECRET
    Route::post('/webhooks/waha', WahaWebhookController::class)->name('webhooks.waha');

    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:5,1')
        ->name('login');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/account', [AccountController::class, 'show'])->name('account.show');
        Route::put('/account', [AccountController::class, 'update'])
            ->middleware('throttle:10,1')
            ->name('account.update');
        Route::put('/party', [PartyConfigController::class, 'update'])->name('party.update');
        Route::get('/rsvps', [RsvpController::class, 'index'])->name('rsvps.index');
        Route::delete('/rsvps/{rsvp}', [RsvpController::class, 'destroy'])->name('rsvps.destroy');
        Route::put('/rsvps/{rsvp}/review', [RsvpReviewController::class, 'update'])->name('rsvps.review.update');
        Route::post('/check-in', [CheckInController::class, 'scan'])->name('check-in.scan');
        Route::post('/rsvps/{rsvp}/check-in', [CheckInController::class, 'store'])->name('rsvps.check-in.store');
        Route::delete('/rsvps/{rsvp}/check-in', [CheckInController::class, 'destroy'])->name('rsvps.check-in.destroy');

        Route::prefix('whatsapp')->name('whatsapp.')->group(function () {
            Route::get('/connections', [WhatsappConnectionController::class, 'index'])->name('connections.index');
            Route::post('/connections', [WhatsappConnectionController::class, 'store'])->name('connections.store');
            Route::get('/connections/{connection}', [WhatsappConnectionController::class, 'show'])->name('connections.show');
            Route::get('/connections/{connection}/qr', [WhatsappConnectionController::class, 'qr'])->name('connections.qr');
            Route::post('/connections/{connection}/connect', [WhatsappConnectionController::class, 'connect'])->name('connections.connect');
            Route::post('/connections/{connection}/disconnect', [WhatsappConnectionController::class, 'disconnect'])->name('connections.disconnect');
            Route::delete('/connections/{connection}', [WhatsappConnectionController::class, 'destroy'])->name('connections.destroy');

            Route::get('/messages', [WhatsappMessageController::class, 'index'])->name('messages.index');
            Route::post('/messages', [WhatsappMessageController::class, 'store'])->name('messages.store');
            Route::post('/messages/{message}/retry', [WhatsappMessageController::class, 'retry'])->name('messages.retry');
            Route::delete('/messages/{message}', [WhatsappMessageController::class, 'destroy'])->name('messages.destroy');
        });
    });
});
