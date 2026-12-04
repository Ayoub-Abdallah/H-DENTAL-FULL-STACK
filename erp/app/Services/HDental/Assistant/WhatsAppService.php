<?php

namespace App\Services\HDental\Assistant;

use App\Exceptions\NotAllowedException;
use App\Models\HDental\ChatConversation;
use App\Models\HDental\ChatMessage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * WhatsApp Business (Meta Cloud API) channel of the assistant.
 */
class WhatsAppService
{
    const GRAPH_URL = 'https://graph.facebook.com';

    public function __construct(
        protected AssistantSettings $settings,
        protected AssistantService $assistant,
    ) {
        // ...
    }

    public function isConfigured(): bool
    {
        return $this->settings->get( 'wa_phone_number_id' )
            && $this->settings->secret( 'wa_access_token' ) !== ''
            && $this->settings->secret( 'wa_app_secret' ) !== '';
    }

    public function isEnabled(): bool
    {
        return (bool) $this->settings->get( 'wa_enabled' ) && $this->isConfigured();
    }

    public function webhookUrl(): string
    {
        return ns()->url( '/api/hdental/public/whatsapp/webhook' );
    }

    /**
     * Meta webhook verification handshake.
     */
    public function verify( ?string $mode, ?string $token, ?string $challenge ): ?string
    {
        $expected = (string) $this->settings->get( 'wa_verify_token' );

        if ( $mode === 'subscribe' && $expected !== '' && $token !== null && hash_equals( $expected, $token ) ) {
            return (string) $challenge;
        }

        return null;
    }

    /**
     * X-Hub-Signature-256 check with the Meta app secret (required).
     */
    public function validSignature( string $body, ?string $signature ): bool
    {
        $secret = $this->settings->secret( 'wa_app_secret' );

        if ( $secret === '' || $signature === null ) {
            return false;
        }

        return hash_equals( 'sha256=' . hash_hmac( 'sha256', $body, $secret ), trim( $signature ) );
    }

    /**
     * Text messages and delivery statuses found in a webhook payload.
     *
     * @param  array<string, mixed>                                                   $payload
     * @return array{messages: array<int, array<string, mixed>>, statuses: array<int, array<string, mixed>>}
     */
    public function parse( array $payload ): array
    {
        $messages = [];
        $statuses = [];

        foreach ( $payload[ 'entry' ] ?? [] as $entry ) {
            foreach ( $entry[ 'changes' ] ?? [] as $change ) {
                $value = $change[ 'value' ] ?? [];
                $names = collect( $value[ 'contacts' ] ?? [] )->mapWithKeys( fn( $contact ) => [ $contact[ 'wa_id' ] ?? '' => $contact[ 'profile' ][ 'name' ] ?? null ] );

                foreach ( $value[ 'messages' ] ?? [] as $message ) {
                    $type = $message[ 'type' ] ?? 'text';
                    $text = match ( $type ) {
                        'text' => $message[ 'text' ][ 'body' ] ?? '',
                        'button' => $message[ 'button' ][ 'text' ] ?? '',
                        'interactive' => $message[ 'interactive' ][ 'button_reply' ][ 'title' ] ?? ( $message[ 'interactive' ][ 'list_reply' ][ 'title' ] ?? '' ),
                        default => '',
                    };

                    $messages[] = [
                        'id' => $message[ 'id' ] ?? null,
                        'from' => $message[ 'from' ] ?? null,
                        'name' => $names[ $message[ 'from' ] ?? '' ] ?? null,
                        'type' => $type,
                        'text' => trim( (string) $text ),
                    ];
                }

                foreach ( $value[ 'statuses' ] ?? [] as $status ) {
                    $statuses[] = [ 'id' => $status[ 'id' ] ?? null, 'status' => $status[ 'status' ] ?? null ];
                }
            }
        }

        return [ 'messages' => $messages, 'statuses' => $statuses ];
    }

    /**
     * Handles one incoming WhatsApp message end to end.
     *
     * @param array<string, mixed> $incoming
     */
    public function handleIncoming( array $incoming ): void
    {
        if ( empty( $incoming[ 'from' ] ) || empty( $incoming[ 'id' ] ) ) {
            return;
        }

        if ( ChatMessage::where( 'external_id', $incoming[ 'id' ] )->exists() ) {
            return;
        }

        $conversation = ChatConversation::where( 'channel', ChatConversation::CHANNEL_WHATSAPP )
            ->where( 'contact_id', $incoming[ 'from' ] )
            ->orderByDesc( 'id' )
            ->first()
            ?? $this->assistant->startConversation( ChatConversation::CHANNEL_WHATSAPP, $incoming[ 'from' ], [
                'contact_name' => $incoming[ 'name' ],
                'contact_phone' => '+' . ltrim( (string) $incoming[ 'from' ], '+' ),
            ] );

        if ( $incoming[ 'name' ] && ! $conversation->contact_name ) {
            $conversation->contact_name = $incoming[ 'name' ];
            $conversation->save();
        }

        $this->markRead( (string) $incoming[ 'id' ] );

        $text = $incoming[ 'text' ] !== '' ? $incoming[ 'text' ] : __( '[Message non textuel reçu : ' . $incoming[ 'type' ] . ']' );
        $reply = $this->assistant->reply( $conversation, $text, (string) $incoming[ 'id' ] );

        if ( $reply ) {
            $this->deliver( $reply, (string) $incoming[ 'from' ] );
        }
    }

    /**
     * Sends a stored message to WhatsApp and records the result on it.
     */
    public function deliver( ChatMessage $message, string $to ): ChatMessage
    {
        try {
            $body = $this->format( (string) $message->content, $message->products ?? [] );
            $message->external_id = $this->send( $to, $body );
            $message->delivery_status = 'sent';
            $message->error = null;
        } catch ( Throwable $exception ) {
            Log::warning( 'WhatsApp send failed: ' . $exception->getMessage() );
            $message->delivery_status = 'failed';
            $message->error = Str::limit( $exception->getMessage(), 500 );
        }

        $message->save();

        return $message;
    }

    /**
     * @return string WhatsApp message id
     */
    public function send( string $to, string $text ): string
    {
        if ( ! $this->isConfigured() ) {
            throw new NotAllowedException( __( 'WhatsApp n\'est pas configuré.' ) );
        }

        $response = Http::withToken( $this->settings->secret( 'wa_access_token' ) )
            ->acceptJson()
            ->asJson()
            ->timeout( 20 )
            ->post( $this->endpoint( 'messages' ), [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => preg_replace( '/\D/', '', $to ),
                'type' => 'text',
                'text' => [ 'preview_url' => false, 'body' => Str::limit( $text, 4000 ) ],
            ] );

        if ( $response->failed() ) {
            $error = (string) $response->json( 'error.message', $response->body() );
            $code = (int) $response->json( 'error.code', 0 );

            throw new NotAllowedException( $code === 131047
                ? __( 'Plus de 24 h depuis le dernier message du client : WhatsApp n\'autorise qu\'un modèle de message approuvé.' )
                : sprintf( __( 'WhatsApp a refusé l\'envoi : %s' ), $error ) );
        }

        return (string) $response->json( 'messages.0.id', '' );
    }

    public function markRead( string $messageId ): void
    {
        if ( ! $this->isConfigured() ) {
            return;
        }

        try {
            Http::withToken( $this->settings->secret( 'wa_access_token' ) )->timeout( 8 )->post( $this->endpoint( 'messages' ), [
                'messaging_product' => 'whatsapp',
                'status' => 'read',
                'message_id' => $messageId,
            ] );
        } catch ( Throwable ) {
            // Read receipts are best effort.
        }
    }

    /**
     * @param array<int, array{id: ?string, status: ?string}> $statuses
     */
    public function updateStatuses( array $statuses ): void
    {
        foreach ( $statuses as $status ) {
            if ( $status[ 'id' ] && $status[ 'status' ] ) {
                ChatMessage::where( 'external_id', $status[ 'id' ] )->update( [ 'delivery_status' => $status[ 'status' ] ] );
            }
        }
    }

    /**
     * Phone number details: used by "Tester la connexion".
     *
     * @return array<string, mixed>
     */
    public function check(): array
    {
        if ( ! $this->isConfigured() ) {
            throw new NotAllowedException( __( 'Renseignez l\'identifiant du numéro, le jeton d\'accès et la clé secrète de l\'application WhatsApp.' ) );
        }

        $response = Http::withToken( $this->settings->secret( 'wa_access_token' ) )
            ->acceptJson()
            ->timeout( 15 )
            ->get( $this->endpoint( '' ), [ 'fields' => 'display_phone_number,verified_name,quality_rating' ] );

        if ( $response->failed() ) {
            throw new NotAllowedException( sprintf( __( 'WhatsApp : %s' ), $response->json( 'error.message', $response->body() ) ) );
        }

        return $response->json();
    }

    /**
     * Markdown from the assistant → WhatsApp formatting, plus product lines.
     *
     * @param array<int, array<string, mixed>> $products
     */
    public function format( string $text, array $products = [] ): string
    {
        $text = preg_replace( '/\*\*(.+?)\*\*/s', '*$1*', $text );
        $text = preg_replace( '/^#+\s*/m', '', $text );
        $text = preg_replace( '/\[(.+?)\]\((.+?)\)/', '$1 ($2)', $text );

        $links = collect( $products )
            ->filter( fn( $product ) => ! empty( $product[ 'url' ] ) && ! str_contains( (string) $text, (string) $product[ 'url' ] ) )
            ->take( 3 )
            ->map( fn( $product ) => '🔗 ' . $product[ 'name' ] . ' : ' . $product[ 'url' ] );

        if ( $links->isNotEmpty() ) {
            $text = trim( (string) $text ) . "\n\n" . $links->implode( "\n" );
        }

        return trim( (string) $text );
    }

    protected function endpoint( string $path ): string
    {
        $version = (string) ( $this->settings->get( 'wa_graph_version' ) ?: 'v21.0' );

        return rtrim( self::GRAPH_URL . '/' . $version . '/' . $this->settings->get( 'wa_phone_number_id' ) . '/' . $path, '/' );
    }
}
