<?php

use App\Http\Controllers\Dashboard\HDental\PublicChatController;
use App\Http\Controllers\Dashboard\HDental\WebhooksController;
use Illuminate\Support\Facades\Route;

/**
 * H Dental Products — public endpoints (no session): chat widget of the
 * online shop and signed webhooks (online shop, WhatsApp Cloud API).
 */
Route::prefix( 'hdental/public' )->group( function () {
    Route::get( 'chat/config', [ PublicChatController::class, 'config' ] );
    Route::post( 'chat/session', [ PublicChatController::class, 'session' ] );
    Route::post( 'chat/message', [ PublicChatController::class, 'message' ] );
    Route::get( 'chat/messages', [ PublicChatController::class, 'messages' ] );

    Route::post( 'webshop/webhook', [ WebhooksController::class, 'webShop' ] );
    Route::get( 'whatsapp/webhook', [ WebhooksController::class, 'whatsAppVerify' ] );
    Route::post( 'whatsapp/webhook', [ WebhooksController::class, 'whatsApp' ] );
} );
