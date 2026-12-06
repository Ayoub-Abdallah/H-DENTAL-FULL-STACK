<?php

namespace Tests\Feature\HDental;

use App\Models\HDental\ChatConversation;
use App\Models\HDental\ChatDemand;
use App\Models\HDental\ChatMessage;
use App\Models\HDental\KbArticle;
use App\Models\HDental\WebOrder;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Services\HDental\Assistant\AssistantSettings;
use App\Services\HDental\Assistant\HostedAssistant;
use App\Services\HDental\WebShopService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The assistant runs with the online shop; the POS manages and consults it:
 * settings and knowledge pushed, conversations mirrored, replies sent through the shop.
 * The shop API is faked.
 */
final class HDentalHostedAssistantTest extends TestCase
{
    use DatabaseTransactions;

    private const SHOP = 'https://shop.test';

    private const SHOP_KEY = 'test-integration-key-0123456789abcdef';

    protected function setUp(): void
    {
        parent::setUp();

        if ( DB::connection()->getDatabaseName() !== 'nexopos_testing' ) {
            $this->markTestSkipped( 'These tests only run against the nexopos_testing database.' );
        }

        Http::preventStrayRequests();
        Cache::flush();
        Auth::login( $this->admin() );
        $this->actingAs( $this->admin() );
        app( WebShopService::class )->saveSettings( [ 'enabled' => true, 'url' => self::SHOP, 'api_key' => self::SHOP_KEY, 'push_stock' => true ] );

        foreach ( [ 'hd_ai_pushed_settings', 'hd_ai_pushed_knowledge', 'hd_ai_hosted_error' ] as $option ) {
            ns()->option->set( $option, '' );
        }

        ns()->option->set( 'hd_ai_feed_since', '1970-01-01 00:00:00' );
        ns()->option->set( 'hd_ai_feed_message', 0 );
        ns()->option->set( 'hd_ai_feed_demand', 0 );
    }

    private function admin(): User
    {
        return User::whereHas( 'roles', fn( $q ) => $q->where( 'namespace', Role::ADMIN ) )->orderBy( 'id' )->firstOrFail();
    }

    private function hosted(): HostedAssistant
    {
        return app( HostedAssistant::class );
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function feed( array $overrides = [] ): array
    {
        return array_merge( [
            'conversations' => [ [
                'token' => 'tok-hosted-0001-abcdefghijklmnopqrstuvwxyz',
                'channel' => 'whatsapp',
                'contact_id' => '213555123456',
                'contact_name' => 'Dr Hosted',
                'contact_phone' => '+213555123456',
                'status' => 'bot',
                'needs_attention' => true,
                'language' => 'fr',
                'messages_count' => 2,
                'last_message' => 'Voici le composite.',
                'last_message_at' => '2026-12-06 09:00:05',
                'last_customer_message_at' => now()->utc()->subMinutes( 5 )->format( 'Y-m-d H:i:s' ),
                'page_url' => null,
                'ip_address' => null,
                'meta' => [ 'handoff_reason' => 'Remise' ],
                'created_at' => '2026-12-06 09:00:00',
                'updated_at' => '2026-12-06 09:00:05',
            ] ],
            'messages' => [
                [ 'id' => 501, 'token' => 'tok-hosted-0001-abcdefghijklmnopqrstuvwxyz', 'role' => 'user', 'content' => 'Vous avez du composite ?', 'products' => [], 'tools' => [], 'tokens_in' => 0, 'tokens_out' => 0, 'latency_ms' => 0, 'external_id' => 'wamid.in1', 'delivery_status' => null, 'error' => null, 'author' => null, 'created_at' => '2026-12-06 09:00:00' ],
                [ 'id' => 502, 'token' => 'tok-hosted-0001-abcdefghijklmnopqrstuvwxyz', 'role' => 'assistant', 'content' => 'Voici le composite.', 'products' => [ [ 'name' => 'Composite A2', 'url' => self::SHOP . '/produit/composite-a2' ] ], 'tools' => [ [ 'name' => 'search_products', 'args' => [ 'query' => 'composite' ] ] ], 'tokens_in' => 120, 'tokens_out' => 30, 'latency_ms' => 900, 'external_id' => 'wamid.out1', 'delivery_status' => 'sent', 'error' => null, 'author' => null, 'created_at' => '2026-12-06 09:00:05' ],
            ],
            'deliveries' => [],
            'demands' => [
                [ 'id' => 801, 'token' => 'tok-hosted-0001-abcdefghijklmnopqrstuvwxyz', 'channel' => 'whatsapp', 'type' => 'product_search', 'query' => 'composite', 'product_sku' => 'HD-0105', 'results_count' => 2, 'created_at' => '2026-12-06 09:00:04' ],
            ],
            'cursor' => [ 'since' => '2026-12-06 09:00:05', 'after_message' => 502, 'after_demand' => 801 ],
            'more' => false,
        ], $overrides );
    }

    public function test_settings_and_knowledge_are_pushed_to_the_shop_once(): void
    {
        app( AssistantSettings::class )->save( [ 'enabled' => true, 'name' => 'Lina', 'api_key' => 'AIza-hosted-key-0123456789abcdef', 'wa_enabled' => false ] );
        KbArticle::create( [ 'title' => 'Livraison', 'content' => 'Livraison en 24 à 72 h.', 'category' => 'Livraison', 'tags' => 'délai', 'is_active' => true ] );

        Http::fake( [
            self::SHOP . '/api/integration/assistant/settings' => Http::response( [ 'saved' => 30 ] ),
            self::SHOP . '/api/integration/assistant/knowledge' => Http::response( [ 'articles' => 1 ] ),
            self::SHOP . '/api/integration/assistant/feed*' => Http::response( $this->feed( [ 'conversations' => [], 'messages' => [], 'demands' => [] ] ) ),
        ] );

        $first = $this->hosted()->sync();
        $second = $this->hosted()->sync();

        $this->assertTrue( $first[ 'settings' ] );
        $this->assertTrue( $first[ 'knowledge' ] );
        $this->assertFalse( $second[ 'settings' ], 'Unchanged settings are not sent again.' );
        $this->assertFalse( $second[ 'knowledge' ] );

        Http::assertSent( function ( Request $request ) {
            if ( $request->url() !== self::SHOP . '/api/integration/assistant/settings' ) {
                return false;
            }

            $company = json_decode( $request[ 'settings' ][ 'company' ], true );

            return $request->hasHeader( 'Authorization', 'Bearer ' . self::SHOP_KEY )
                && $request[ 'settings' ][ 'name' ] === 'Lina'
                && $request[ 'settings' ][ 'api_key' ] === 'AIza-hosted-key-0123456789abcdef'
                && ! array_key_exists( 'widget_key', $request[ 'settings' ] )
                && is_array( $company )
                && in_array( 'wa_access_token', $request[ 'clear' ], true );
        } );
        Http::assertSent( fn( Request $request ) => $request->url() === self::SHOP . '/api/integration/assistant/knowledge'
            && collect( $request[ 'articles' ] )->contains( fn( $article ) => $article[ 'title' ] === 'Livraison' && $article[ 'is_active' ] === true ) );
    }

    public function test_conversations_messages_and_demands_are_mirrored_once(): void
    {
        Http::fake( [ self::SHOP . '/api/integration/assistant/feed*' => Http::sequence()->push( $this->feed() )->push( $this->feed() ) ] );

        [ $conversations, $messages ] = $this->hosted()->pull();
        $this->hosted()->pull();

        $this->assertSame( 1, $conversations );
        $this->assertSame( 2, $messages );
        $conversation = ChatConversation::where( 'token', 'tok-hosted-0001-abcdefghijklmnopqrstuvwxyz' )->firstOrFail();
        $this->assertSame( 'whatsapp', $conversation->channel );
        $this->assertSame( 'Dr Hosted', $conversation->contact_name );
        $this->assertTrue( $conversation->needs_attention );
        $this->assertSame( 'Remise', $conversation->meta[ 'handoff_reason' ] );
        $this->assertSame( 2, ChatMessage::where( 'conversation_id', $conversation->id )->count(), 'A second pull adds nothing.' );

        $answer = ChatMessage::where( 'remote_id', 502 )->firstOrFail();
        $this->assertSame( 'search_products', $answer->parts[ 0 ][ 'parts' ][ 0 ][ 'functionCall' ][ 'name' ] );
        $this->assertSame( 'sent', $answer->delivery_status );
        $this->assertSame( 150, $answer->tokens_in + $answer->tokens_out );

        $demand = ChatDemand::where( 'remote_id', 801 )->firstOrFail();
        $this->assertSame( Product::where( 'sku', 'HD-0105' )->value( 'id' ), $demand->product_id, 'The searched product is matched to the POS product.' );
        $this->assertSame( '2026-12-06 09:00:05', ns()->option->get( 'hd_ai_feed_since' ) );
        $this->assertSame( 502, (int) ns()->option->get( 'hd_ai_feed_message' ) );

        Http::assertSent( fn( Request $request ) => str_contains( $request->url(), 'after_message=502' ) );
    }

    public function test_inbox_refreshes_from_the_shop_and_shows_the_tools_used(): void
    {
        Http::fake( [ self::SHOP . '/api/integration/assistant/feed*' => Http::response( $this->feed() ) ] );

        $list = $this->getJson( '/api/hdental/assistant/conversations' )->assertOk();
        $row = collect( $list->json( 'data' ) )->firstWhere( 'contact_name', 'Dr Hosted' );
        $this->assertNotNull( $row );

        $detail = $this->getJson( '/api/hdental/assistant/conversations/' . $row[ 'id' ] )->assertOk();
        $answer = collect( $detail->json( 'messages' ) )->firstWhere( 'role', 'assistant' );
        $this->assertSame( [ 'search_products' ], $answer[ 'tools' ] );
        $this->assertTrue( $detail->json( 'can_reply' ) );
    }

    public function test_team_reply_goes_through_the_shop(): void
    {
        Http::fake( [
            self::SHOP . '/api/integration/assistant/feed*' => Http::response( $this->feed() ),
            self::SHOP . '/api/integration/assistant/conversations/*/reply' => Http::response( [ 'message' => [ 'id' => 777, 'role' => 'agent', 'content' => 'Bonjour, je regarde.', 'products' => [], 'author' => 'admin', 'delivery_status' => 'sent', 'error' => null, 'created_at' => '2026-12-06 09:05:00' ], 'status' => 'human' ] ),
        ] );
        $this->hosted()->pull();
        $conversation = ChatConversation::where( 'token', 'tok-hosted-0001-abcdefghijklmnopqrstuvwxyz' )->firstOrFail();

        $this->postJson( '/api/hdental/assistant/conversations/' . $conversation->id . '/reply', [ 'message' => 'Bonjour, je regarde.' ] )
            ->assertOk()
            ->assertJsonPath( 'data.role', 'agent' )
            ->assertJsonPath( 'data.delivery_status', 'sent' );

        $this->assertSame( 'human', $conversation->fresh()->status );
        $this->assertSame( 1, ChatMessage::where( 'remote_id', 777 )->count() );
        Http::assertSent( fn( Request $request ) => str_ends_with( $request->url(), '/conversations/tok-hosted-0001-abcdefghijklmnopqrstuvwxyz/reply' )
            && $request[ 'message' ] === 'Bonjour, je regarde.' );

        Http::fake( [ self::SHOP . '/api/integration/assistant/feed*' => Http::response( $this->feed( [ 'conversations' => [], 'messages' => [ array_merge( $this->feed()[ 'messages' ][ 0 ], [ 'id' => 777, 'role' => 'agent', 'content' => 'Bonjour, je regarde.' ] ) ], 'demands' => [] ] ) ) ] );
        $this->hosted()->pull();
        $this->assertSame( 1, ChatMessage::where( 'remote_id', 777 )->count(), 'The reply is not duplicated when it comes back in the feed.' );
    }

    public function test_whatsapp_window_and_delivery_errors_are_reported(): void
    {
        Http::fake( [
            self::SHOP . '/api/integration/assistant/feed*' => Http::response( $this->feed() ),
            self::SHOP . '/api/integration/assistant/conversations/*/reply' => Http::sequence()
                ->push( [ 'code' => 'WHATSAPP_WINDOW_CLOSED', 'message' => 'Plus de 24 h depuis le dernier message du client.' ], 400 )
                ->push( [ 'message' => [ 'id' => 778, 'role' => 'agent', 'content' => 'Test', 'products' => [], 'delivery_status' => 'failed', 'error' => 'WhatsApp a refusé l\'envoi : token expiré', 'created_at' => '2026-12-06 09:06:00' ], 'status' => 'human' ] ),
        ] );
        $this->hosted()->pull();
        $conversation = ChatConversation::where( 'token', 'tok-hosted-0001-abcdefghijklmnopqrstuvwxyz' )->firstOrFail();

        $this->postJson( '/api/hdental/assistant/conversations/' . $conversation->id . '/reply', [ 'message' => 'Test' ] )
            ->assertStatus( 403 )
            ->assertJsonFragment( [ 'message' => 'Plus de 24 h depuis le dernier message du client.' ] );

        $this->postJson( '/api/hdental/assistant/conversations/' . $conversation->id . '/reply', [ 'message' => 'Test' ] )
            ->assertStatus( 422 )
            ->assertJsonFragment( [ 'message' => 'WhatsApp a refusé l\'envoi : token expiré' ] );
    }

    public function test_status_changes_are_sent_to_the_shop(): void
    {
        Http::fake( [
            self::SHOP . '/api/integration/assistant/feed*' => Http::response( $this->feed() ),
            self::SHOP . '/api/integration/assistant/conversations/*/status' => Http::response( [ 'status' => 'human' ] ),
        ] );
        $this->hosted()->pull();
        $conversation = ChatConversation::where( 'token', 'tok-hosted-0001-abcdefghijklmnopqrstuvwxyz' )->firstOrFail();

        $this->postJson( '/api/hdental/assistant/conversations/' . $conversation->id, [ 'status' => 'human' ] )->assertOk();

        $this->assertSame( 'human', $conversation->fresh()->status );
        Http::assertSent( fn( Request $request ) => str_ends_with( $request->url(), '/status' ) && $request[ 'status' ] === 'human' );
    }

    public function test_playground_is_answered_by_the_hosted_assistant(): void
    {
        Http::fake( [
            self::SHOP . '/api/integration/assistant/settings' => Http::response( [ 'saved' => 30 ] ),
            self::SHOP . '/api/integration/assistant/knowledge' => Http::response( [ 'articles' => 0 ] ),
            self::SHOP . '/api/integration/assistant/playground' => Http::response( [
                'token' => 'tok-test-0001',
                'reply' => [ 'id' => 900, 'role' => 'assistant', 'content' => 'Réponse hébergée.', 'products' => [], 'parts' => [ [ 'role' => 'model', 'parts' => [ [ 'functionCall' => [ 'name' => 'search_knowledge', 'args' => [ 'query' => 'livraison' ] ] ] ] ] ], 'error' => null, 'created_at' => '2026-12-06 09:10:00' ],
                'mode' => 'ai',
            ] ),
        ] );

        $response = $this->postJson( '/api/hdental/assistant/playground', [ 'message' => 'Délais de livraison ?' ] )->assertOk();

        $this->assertSame( 'tok-test-0001', $response->json( 'token' ) );
        $this->assertSame( 'Réponse hébergée.', $response->json( 'reply.content' ) );
        $this->assertSame( [ 'search_knowledge' ], $response->json( 'reply.tools' ) );
        $this->assertSame( 'search_knowledge', $response->json( 'trace.0.name' ) );
        $this->assertSame( 0, ChatConversation::where( 'channel', ChatConversation::CHANNEL_TEST )->where( 'token', 'tok-test-0001' )->count(), 'Test chats are not stored in the POS.' );
    }

    public function test_saving_settings_pushes_them_and_reports_a_shop_without_key(): void
    {
        Http::fake( [
            self::SHOP . '/api/integration/assistant/settings' => Http::sequence()
                ->push( [ 'saved' => 30 ] )
                ->push( [ 'statusCode' => 503, 'code' => 'INTEGRATION_DISABLED', 'message' => 'POS integration is not configured' ], 503 ),
        ] );

        $this->postJson( '/api/hdental/assistant/settings', [ 'name' => 'Lina', 'enabled' => true ] )->assertOk();
        $settings = $this->getJson( '/api/hdental/assistant/settings' )->assertOk();
        $this->assertTrue( $settings->json( 'hosted' ) );
        $this->assertSame( self::SHOP . '/api/whatsapp/webhook', $settings->json( 'whatsapp_webhook_url' ) );

        $refused = $this->postJson( '/api/hdental/assistant/settings', [ 'name' => 'Lina 2' ] )->assertStatus( 422 );
        $this->assertStringContainsString( 'POS_API_KEY', $refused->json( 'message' ) );
        $this->assertStringContainsString( 'POS_API_KEY', (string) $this->getJson( '/api/hdental/assistant/settings' )->json( 'hosted_error' ) );
        $this->assertSame( 'Lina 2', app( AssistantSettings::class )->get( 'name' ), 'The POS keeps the settings until the shop accepts them.' );
    }

    public function test_conversations_can_be_deleted_here_and_on_the_shop(): void
    {
        Http::fake( [
            self::SHOP . '/api/integration/assistant/feed*' => Http::response( $this->feed() ),
            self::SHOP . '/api/integration/assistant/conversations/*' => Http::response( [ 'deleted' => true ] ),
        ] );
        $this->hosted()->pull();
        $conversation = ChatConversation::where( 'token', 'tok-hosted-0001-abcdefghijklmnopqrstuvwxyz' )->firstOrFail();
        $order = WebOrder::create( [ 'number' => 'HD-TEST-DEL-1', 'source' => WebOrder::SOURCE_WHATSAPP, 'status' => 'pending', 'customer_name' => 'Dr Hosted', 'conversation_id' => $conversation->id, 'items' => [], 'events' => [] ] );
        $other = $this->hosted()->mirrorConversation( array_merge( $this->feed()[ 'conversations' ][ 0 ], [ 'token' => 'tok-hosted-0002-abcdefghijklmnopqrstuvwxyz' ] ) );

        $this->deleteJson( '/api/hdental/assistant/conversations/' . $conversation->id )->assertOk();

        $this->assertNull( ChatConversation::find( $conversation->id ) );
        $this->assertSame( 0, ChatMessage::where( 'conversation_id', $conversation->id )->count() );
        $this->assertSame( 0, ChatDemand::where( 'conversation_id', $conversation->id )->count() );
        $this->assertNull( $order->fresh()->conversation_id, 'The order it produced stays, unlinked.' );
        Http::assertSent( fn( Request $request ) => $request->method() === 'DELETE' && str_ends_with( $request->url(), '/assistant/conversations/tok-hosted-0001-abcdefghijklmnopqrstuvwxyz' ) );

        $this->postJson( '/api/hdental/assistant/conversations/delete', [ 'ids' => [ $other->id ] ] )->assertOk()->assertJsonPath( 'data.count', 1 );
        $this->assertNull( ChatConversation::find( $other->id ) );
    }

    public function test_a_conversation_already_gone_on_the_shop_is_still_deleted_here(): void
    {
        Http::fake( [ self::SHOP . '/api/integration/assistant/conversations/*' => Http::response( [ 'code' => 'CONVERSATION_NOT_FOUND' ], 404 ) ] );
        $conversation = $this->hosted()->mirrorConversation( $this->feed()[ 'conversations' ][ 0 ] );

        $this->deleteJson( '/api/hdental/assistant/conversations/' . $conversation->id )->assertOk();
        $this->assertNull( ChatConversation::find( $conversation->id ) );
    }

    public function test_web_orders_can_be_deleted_but_not_once_invoiced(): void
    {
        Http::fake( [ self::SHOP . '/api/integration/orders/*' => Http::response( [ 'deleted' => true, 'restocked' => true ] ) ] );
        $order = WebOrder::create( [ 'number' => 'HD-TEST-DEL-2', 'web_id' => 99, 'source' => WebOrder::SOURCE_WEB, 'status' => 'pending', 'customer_name' => 'Test', 'items' => [], 'events' => [] ] );
        $invoiced = WebOrder::create( [ 'number' => 'HD-TEST-DEL-3', 'web_id' => 100, 'source' => WebOrder::SOURCE_WEB, 'status' => 'confirmed', 'customer_name' => 'Test', 'items' => [], 'events' => [], 'order_id' => 1 ] );

        $this->deleteJson( '/api/hdental/web-orders/' . $order->id )->assertOk();
        $this->assertNull( WebOrder::find( $order->id ) );
        Http::assertSent( fn( Request $request ) => $request->method() === 'DELETE' && str_ends_with( $request->url(), '/orders/HD-TEST-DEL-2' ) );

        $this->deleteJson( '/api/hdental/web-orders/' . $invoiced->id )->assertStatus( 403 );
        $this->assertNotNull( WebOrder::find( $invoiced->id ), 'An invoiced order is kept (legal document).' );
    }

    public function test_assistant_orders_are_linked_to_their_conversation_and_pushed_back(): void
    {
        $conversation = $this->hosted()->mirrorConversation( $this->feed()[ 'conversations' ][ 0 ] );
        $order = [
            'id' => 4242, 'number' => 'HD-261206-42420', 'status' => 'pending', 'source' => 'whatsapp', 'conversationToken' => $conversation->token,
            'customer' => [ 'fullName' => 'Dr Hosted', 'email' => null, 'phone' => '0555123456', 'company' => null ],
            'shipping' => [ 'country' => 'DZ', 'wilaya' => 'Oran', 'commune' => null, 'address' => '12 rue des Tests' ],
            'notes' => null, 'paymentMethod' => 'cod', 'locale' => 'fr', 'subtotal' => 9000, 'shippingFee' => 800, 'total' => 9800,
            'items' => [ [ 'sku' => 'HD-0105', 'name' => 'Composite', 'image' => null, 'unitPrice' => 4500, 'quantity' => 2, 'lineTotal' => 9000 ] ],
            'events' => [], 'createdAt' => '2026-12-06T09:20:00Z', 'updatedAt' => '2026-12-06T09:20:00Z',
        ];
        Http::fake( [
            self::SHOP . '/api/integration/orders?*' => Http::response( [ 'data' => [ $order ], 'nextCursor' => '2026-12-06 09:20:00' ] ),
            self::SHOP . '/api/integration/orders/*/status' => Http::response( [ 'status' => 'confirmed', 'updatedAt' => '2026-12-06T09:30:00Z' ] ),
        ] );

        app( WebShopService::class )->pullOrders();

        $webOrder = WebOrder::where( 'number', 'HD-261206-42420' )->firstOrFail();
        $this->assertSame( WebOrder::SOURCE_WHATSAPP, $webOrder->source );
        $this->assertSame( $conversation->id, $webOrder->conversation_id );
        $this->assertTrue( $webOrder->isFromWeb(), 'An assistant order exists on the shop: its status follows from the POS.' );

        app( WebShopService::class )->updateStatus( $webOrder, WebOrder::STATUS_CONFIRMED, 'Confirmée par téléphone', false );
        Http::assertSent( fn( Request $request ) => str_ends_with( $request->url(), '/orders/HD-261206-42420/status' ) && $request[ 'status' ] === 'confirmed' );
    }
}
