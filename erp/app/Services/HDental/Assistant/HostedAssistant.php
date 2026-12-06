<?php

namespace App\Services\HDental\Assistant;

use App\Exceptions\NotAllowedException;
use App\Models\HDental\ChatConversation;
use App\Models\HDental\ChatDemand;
use App\Models\HDental\ChatMessage;
use App\Models\HDental\KbArticle;
use App\Models\Product;
use App\Services\HDental\CompanyService;
use App\Services\HDental\WebShopService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * The assistant runs with the online shop (site chat and WhatsApp, available 24/7).
 * The POS manages and consults it: settings and knowledge base are pushed to the shop,
 * conversations, messages and demands are mirrored in the POS inbox and analytics,
 * and the team's replies go through the shop.
 */
class HostedAssistant
{
    /**
     * Settings sent to the shop (the widget key and allowed sites are not needed there).
     */
    const PUSHED = [
        'enabled', 'model', 'temperature', 'max_tokens', 'history_size', 'name', 'role', 'tone', 'greeting', 'instructions',
        'shop_info', 'forbidden_topics', 'handoff_message', 'offline_message', 'allow_orders', 'show_prices', 'show_stock',
        'widget_enabled', 'widget_color', 'widget_position', 'widget_title', 'widget_subtitle',
        'wa_enabled', 'wa_phone_number_id', 'wa_business_account_id', 'wa_verify_token', 'wa_graph_version', 'wa_display_phone',
    ];

    public function __construct(
        protected WebShopService $shop,
        protected AssistantSettings $settings,
        protected CompanyService $company,
    ) {
        // ...
    }

    /**
     * The assistant is hosted as soon as the shop is connected.
     */
    public function isActive(): bool
    {
        return $this->shop->isConfigured();
    }

    public function shopUrl(): string
    {
        return rtrim( $this->shop->shopUrl(), '/' );
    }

    public function whatsappWebhookUrl(): string
    {
        return $this->shopUrl() . '/api/whatsapp/webhook';
    }

    /**
     * Minute synchronisation: pending pushes, then the new conversations.
     *
     * @return array{settings: bool, knowledge: bool, conversations: int, messages: int}
     */
    public function sync(): array
    {
        $summary = [ 'settings' => false, 'knowledge' => false, 'conversations' => 0, 'messages' => 0 ];

        try {
            $summary[ 'settings' ] = $this->pushSettings();
            $summary[ 'knowledge' ] = $this->pushKnowledge();
            [ $summary[ 'conversations' ], $summary[ 'messages' ] ] = $this->pull();
            ns()->option->set( 'hd_ai_hosted_error', '' );
        } catch ( Throwable $exception ) {
            ns()->option->set( 'hd_ai_hosted_error', Str::limit( $this->shop->explain( $exception ), 300 ) );

            throw $exception;
        }

        return $summary;
    }

    /**
     * Pulls new conversations at most every few seconds (the inbox calls it on each refresh).
     */
    public function pullThrottled( int $seconds = 4 ): void
    {
        if ( ! $this->isActive() || ! Cache::add( 'hd-ai-hosted-pull', 1, $seconds ) ) {
            return;
        }

        try {
            $this->pull();
            ns()->option->set( 'hd_ai_hosted_error', '' );
        } catch ( Throwable $exception ) {
            ns()->option->set( 'hd_ai_hosted_error', Str::limit( $this->shop->explain( $exception ), 300 ) );
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function settingsPayload(): array
    {
        $values = collect( $this->settings->all() )->only( self::PUSHED )->toArray();
        $identity = $this->company->identity();
        $values[ 'company' ] = json_encode( array_filter( [
            'name' => $identity[ 'name' ] ?? null,
            'activity' => $identity[ 'activity' ] ?? null,
            'address' => $identity[ 'address' ] ?? null,
            'city' => $identity[ 'city' ] ?? null,
            'phone' => $identity[ 'phone' ] ?? null,
            'email' => $identity[ 'email' ] ?? null,
            'website' => $identity[ 'website' ] ?? null,
        ] ), JSON_UNESCAPED_UNICODE );

        foreach ( [ 'api_key', 'wa_access_token', 'wa_app_secret' ] as $secret ) {
            $values[ $secret ] = $this->settings->secret( $secret );
        }

        return $values;
    }

    /**
     * Sends the settings when they changed since the last successful push (or when forced).
     */
    public function pushSettings( bool $force = false ): bool
    {
        $payload = $this->settingsPayload();
        $hash = sha1( json_encode( $payload ) );

        if ( ! $force && $hash === ns()->option->get( 'hd_ai_pushed_settings' ) ) {
            return false;
        }

        $clear = collect( [ 'api_key', 'wa_access_token', 'wa_app_secret' ] )->filter( fn( $key ) => $payload[ $key ] === '' )->values()->toArray();

        $this->shop->client()->post( 'assistant/settings', [
            'settings' => collect( $payload )->map( fn( $value ) => is_array( $value ) ? json_encode( $value ) : $value )->toArray(),
            'clear' => $clear,
        ] )->throw();

        ns()->option->set( 'hd_ai_pushed_settings', $hash );

        return true;
    }

    public function pushKnowledge( bool $force = false ): bool
    {
        $articles = KbArticle::orderBy( 'id' )->get()->map( fn( KbArticle $article ) => [
            'pos_id' => $article->id,
            'title' => Str::limit( (string) $article->title, 300, '' ),
            'content' => Str::limit( (string) $article->content, 20000, '' ),
            'category' => $article->category ? Str::limit( $article->category, 100, '' ) : null,
            'tags' => $article->tags ? Str::limit( $article->tags, 500, '' ) : null,
            'is_active' => (bool) $article->is_active,
        ] )->values();

        $hash = sha1( $articles->toJson() );

        if ( ! $force && $hash === ns()->option->get( 'hd_ai_pushed_knowledge' ) ) {
            return false;
        }

        $this->shop->client()->post( 'assistant/knowledge', [ 'articles' => $articles->toArray() ] )->throw();
        ns()->option->set( 'hd_ai_pushed_knowledge', $hash );

        return true;
    }

    /**
     * Mirrors the conversations, messages and demands created on the shop since the last pull.
     *
     * @return array{0: int, 1: int} [conversations, messages]
     */
    public function pull(): array
    {
        $conversations = 0;
        $messages = 0;

        for ( $page = 0; $page < 10; $page++ ) {
            $feed = $this->shop->client()->get( 'assistant/feed', [
                'since' => (string) ns()->option->get( 'hd_ai_feed_since', '1970-01-01 00:00:00' ),
                'after_message' => (int) ns()->option->get( 'hd_ai_feed_message', 0 ),
                'after_demand' => (int) ns()->option->get( 'hd_ai_feed_demand', 0 ),
            ] )->throw()->json();

            DB::transaction( function () use ( $feed, &$conversations, &$messages ) {
                foreach ( $feed[ 'conversations' ] ?? [] as $remote ) {
                    $this->mirrorConversation( $remote );
                    $conversations++;
                }

                foreach ( $feed[ 'messages' ] ?? [] as $remote ) {
                    $messages += $this->mirrorMessage( $remote ) ? 1 : 0;
                }

                foreach ( $feed[ 'deliveries' ] ?? [] as $remote ) {
                    ChatMessage::where( 'remote_id', $remote[ 'id' ] )->update( [
                        'delivery_status' => $remote[ 'delivery_status' ],
                        'error' => $remote[ 'error' ],
                        'external_id' => $remote[ 'external_id' ],
                    ] );
                }

                foreach ( $feed[ 'demands' ] ?? [] as $remote ) {
                    $this->mirrorDemand( $remote );
                }

                ns()->option->set( 'hd_ai_feed_since', $feed[ 'cursor' ][ 'since' ] ?? '1970-01-01 00:00:00' );
                ns()->option->set( 'hd_ai_feed_message', (int) ( $feed[ 'cursor' ][ 'after_message' ] ?? 0 ) );
                ns()->option->set( 'hd_ai_feed_demand', (int) ( $feed[ 'cursor' ][ 'after_demand' ] ?? 0 ) );
            } );

            if ( empty( $feed[ 'more' ] ) ) {
                break;
            }
        }

        return [ $conversations, $messages ];
    }

    /**
     * @param array<string, mixed> $remote
     */
    public function mirrorConversation( array $remote ): ChatConversation
    {
        $conversation = ChatConversation::firstOrNew( [ 'token' => $remote[ 'token' ] ] );
        $conversation->channel = $remote[ 'channel' ];
        $conversation->contact_id = $remote[ 'contact_id' ] ?? null;
        $conversation->contact_name = $remote[ 'contact_name' ] ?? $conversation->contact_name;
        $conversation->contact_phone = $remote[ 'contact_phone' ] ?? $conversation->contact_phone;
        $conversation->status = $remote[ 'status' ];
        $conversation->needs_attention = (bool) ( $remote[ 'needs_attention' ] ?? false );
        $conversation->language = $remote[ 'language' ] ?? null;
        $conversation->messages_count = (int) ( $remote[ 'messages_count' ] ?? 0 );
        $conversation->last_message = isset( $remote[ 'last_message' ] ) ? Str::limit( (string) $remote[ 'last_message' ], 250, '' ) : null;
        $conversation->last_message_at = $this->time( $remote[ 'last_message_at' ] ?? null );
        $conversation->last_customer_message_at = $this->time( $remote[ 'last_customer_message_at' ] ?? null );
        $conversation->page_url = isset( $remote[ 'page_url' ] ) ? Str::limit( (string) $remote[ 'page_url' ], 250, '' ) : null;
        $conversation->ip_address = $remote[ 'ip_address' ] ?? null;
        $conversation->meta = array_merge( $conversation->meta ?? [], (array) ( $remote[ 'meta' ] ?? [] ) );

        if ( ! $conversation->exists && ! empty( $remote[ 'created_at' ] ) ) {
            $conversation->created_at = $this->time( $remote[ 'created_at' ] );
        }

        if ( $conversation->status !== ChatConversation::STATUS_HUMAN ) {
            $conversation->assigned_to = null;
        }

        $conversation->save();

        return $conversation;
    }

    /**
     * @param array<string, mixed> $remote
     */
    protected function mirrorMessage( array $remote ): bool
    {
        if ( ChatMessage::where( 'remote_id', $remote[ 'id' ] )->exists() ) {
            return false;
        }

        $conversation = ChatConversation::where( 'token', $remote[ 'token' ] )->first()
            ?? $this->mirrorConversation( [ 'token' => $remote[ 'token' ], 'channel' => ChatConversation::CHANNEL_WEB, 'status' => ChatConversation::STATUS_BOT ] );

        $message = new ChatMessage;
        $message->conversation_id = $conversation->id;
        $message->remote_id = $remote[ 'id' ];
        $message->role = $remote[ 'role' ];
        $message->content = (string) $remote[ 'content' ];
        $message->products = $remote[ 'products' ] ?? [];
        $message->tokens_in = (int) ( $remote[ 'tokens_in' ] ?? 0 );
        $message->tokens_out = (int) ( $remote[ 'tokens_out' ] ?? 0 );
        $message->latency_ms = (int) ( $remote[ 'latency_ms' ] ?? 0 );
        $message->external_id = $remote[ 'external_id' ] ?? null;
        $message->delivery_status = $remote[ 'delivery_status' ] ?? null;
        $message->error = $remote[ 'error' ] ?? null;
        $message->author_name = $remote[ 'author' ] ?? null;

        if ( ! empty( $remote[ 'tools' ] ) ) {
            $message->parts = [ [ 'role' => 'model', 'parts' => collect( $remote[ 'tools' ] )->map( fn( $tool ) => [ 'functionCall' => [ 'name' => $tool[ 'name' ], 'args' => $tool[ 'args' ] ?? [] ] ] )->values()->toArray() ] ];
        }
        $message->created_at = $this->time( $remote[ 'created_at' ] ?? null ) ?? now();
        $message->updated_at = $message->created_at;
        $message->save();

        return true;
    }

    /**
     * @param array<string, mixed> $remote
     */
    protected function mirrorDemand( array $remote ): void
    {
        if ( ChatDemand::where( 'remote_id', $remote[ 'id' ] )->exists() ) {
            return;
        }

        $conversation = ChatConversation::where( 'token', $remote[ 'token' ] )->first();

        if ( ! $conversation ) {
            return;
        }

        $sku = $remote[ 'product_sku' ] ?? null;

        ChatDemand::create( [
            'remote_id' => $remote[ 'id' ],
            'conversation_id' => $conversation->id,
            'channel' => $remote[ 'channel' ] ?? $conversation->channel,
            'type' => $remote[ 'type' ],
            'query' => isset( $remote[ 'query' ] ) ? Str::limit( (string) $remote[ 'query' ], 190, '' ) : null,
            'product_id' => $sku ? Product::where( 'hd_web_sku', $sku )->orWhere( 'sku', $sku )->value( 'id' ) : null,
            'results_count' => (int) ( $remote[ 'results_count' ] ?? 0 ),
            'created_at' => $this->time( $remote[ 'created_at' ] ?? null ) ?? now(),
        ] );
    }

    /**
     * Reply written in the POS inbox, sent to the customer by the shop (widget or WhatsApp).
     */
    public function reply( ChatConversation $conversation, string $text, int $authorId, ?string $authorName ): ChatMessage
    {
        $response = $this->shop->client()->post( 'assistant/conversations/' . rawurlencode( $conversation->token ) . '/reply', [
            'message' => $text,
            'author' => $authorName,
        ] );

        if ( $response->status() === 400 ) {
            throw new NotAllowedException( (string) $response->json( 'message', __( 'Réponse refusée par la boutique.' ) ) );
        }

        $response->throw();
        $remote = $response->json( 'message' );

        $message = ChatMessage::firstOrNew( [ 'remote_id' => $remote[ 'id' ] ] );
        $message->conversation_id = $conversation->id;
        $message->role = ChatMessage::ROLE_AGENT;
        $message->content = (string) $remote[ 'content' ];
        $message->author_id = $authorId;
        $message->author_name = $authorName;
        $message->delivery_status = $remote[ 'delivery_status' ] ?? null;
        $message->error = $remote[ 'error' ] ?? null;
        $message->save();

        $conversation->status = ChatConversation::STATUS_HUMAN;
        $conversation->needs_attention = false;
        $conversation->assigned_to = $conversation->assigned_to ?: $authorId;
        $conversation->messages_count = (int) $conversation->messages_count + 1;
        $conversation->last_message = Str::limit( preg_replace( '/\s+/', ' ', $message->content ), 180, '…' );
        $conversation->last_message_at = now();
        $conversation->save();

        return $message;
    }

    /**
     * Deletes the conversation on the shop (already gone there is fine).
     */
    public function deleteConversation( ChatConversation $conversation ): void
    {
        $response = $this->shop->client()->delete( 'assistant/conversations/' . rawurlencode( $conversation->token ) );

        if ( $response->status() !== 404 ) {
            $response->throw();
        }
    }

    public function setStatus( ChatConversation $conversation, ?string $status, ?bool $needsAttention ): void
    {
        $this->shop->client()->post( 'assistant/conversations/' . rawurlencode( $conversation->token ) . '/status', array_filter( [
            'status' => $status,
            'needs_attention' => $needsAttention,
        ], fn( $value ) => $value !== null ) )->throw();
    }

    /**
     * Test conversation of the settings page, answered by the hosted assistant.
     *
     * @return array<string, mixed>
     */
    public function playground( string $message, ?string $token ): array
    {
        $this->pushSettings();
        $this->pushKnowledge();

        return $this->shop->client()->timeout( 90 )->post( 'assistant/playground', array_filter( [
            'message' => $message,
            'token' => $token,
        ] ) )->throw()->json();
    }

    /**
     * @return array<string, mixed>
     */
    public function checkWhatsApp(): array
    {
        $this->pushSettings();
        $response = $this->shop->client()->post( 'assistant/whatsapp/check' );

        if ( $response->clientError() ) {
            throw new NotAllowedException( (string) $response->json( 'message', __( 'WhatsApp n\'a pas répondu.' ) ) );
        }

        return $response->throw()->json();
    }

    protected function time( ?string $value ): ?Carbon
    {
        return $value ? Carbon::parse( $value, 'UTC' )->setTimezone( config( 'app.timezone' ) ) : null;
    }
}
