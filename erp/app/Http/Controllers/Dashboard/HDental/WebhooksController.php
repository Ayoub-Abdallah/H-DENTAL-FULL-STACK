<?php

namespace App\Http\Controllers\Dashboard\HDental;

use App\Http\Controllers\Controller;
use App\Models\HDental\ChatMessage;
use App\Services\HDental\Assistant\WhatsAppService;
use App\Services\HDental\WebShopService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Signed webhooks received from the online shop and from WhatsApp (Meta).
 */
class WebhooksController extends Controller
{
    public function webShop( Request $request, WebShopService $webShop ): JsonResponse
    {
        $order = $webShop->handleWebhook( $request->getContent(), $request->header( 'X-HDental-Signature' ) );

        if ( ! $order ) {
            return response()->json( [ 'received' => false, 'message' => 'Invalid signature or payload.' ], 401 );
        }

        return response()->json( [ 'received' => true, 'number' => $order->number ] );
    }

    public function whatsAppVerify( Request $request, WhatsAppService $whatsApp ): Response
    {
        $challenge = $whatsApp->verify(
            $request->query( 'hub_mode', $request->query( 'hub.mode' ) ),
            $request->query( 'hub_verify_token', $request->query( 'hub.verify_token' ) ),
            $request->query( 'hub_challenge', $request->query( 'hub.challenge' ) ),
        );

        return $challenge === null
            ? response( 'Forbidden', 403 )
            : response( $challenge, 200 )->header( 'Content-Type', 'text/plain' );
    }

    public function whatsApp( Request $request, WhatsAppService $whatsApp ): JsonResponse
    {
        if ( ! $whatsApp->validSignature( $request->getContent(), $request->header( 'X-Hub-Signature-256' ) ) ) {
            return response()->json( [ 'received' => false ], 401 );
        }

        $parsed = $whatsApp->parse( (array) json_decode( $request->getContent(), true ) );
        $whatsApp->updateStatuses( $parsed[ 'statuses' ] );

        if ( ! $whatsApp->isEnabled() ) {
            return response()->json( [ 'received' => true, 'handled' => 0 ] );
        }

        $incoming = collect( $parsed[ 'messages' ] )
            ->filter( fn( $message ) => ! empty( $message[ 'id' ] ) && ! ChatMessage::where( 'external_id', $message[ 'id' ] )->exists() )
            ->values();

        /**
         * Meta expects a fast 200: the assistant answers after the response is sent.
         */
        foreach ( $incoming as $message ) {
            dispatch( function () use ( $message ) {
                try {
                    app( WhatsAppService::class )->handleIncoming( $message );
                } catch ( Throwable $exception ) {
                    Log::error( 'WhatsApp message handling failed: ' . $exception->getMessage() );
                }
            } )->afterResponse();
        }

        return response()->json( [ 'received' => true, 'handled' => $incoming->count() ] );
    }
}
