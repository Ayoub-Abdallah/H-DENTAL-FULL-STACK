<?php

namespace Tests\Feature\HDental;

use App\Exceptions\NotAllowedException;
use App\Models\Customer;
use App\Models\HDental\ChatConversation;
use App\Models\HDental\ChatDemand;
use App\Models\HDental\ChatMessage;
use App\Models\HDental\KbArticle;
use App\Models\HDental\WebOrder;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductUnitQuantity;
use App\Models\Role;
use App\Models\User;
use App\Services\HDental\Assistant\AssistantService;
use App\Services\HDental\Assistant\AssistantSettings;
use App\Services\HDental\Assistant\AssistantTools;
use App\Services\HDental\Assistant\KnowledgeBase;
use App\Services\HDental\WebShopService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Online shop link (webhook, sync, stock push, invoicing) and the AI
 * assistant (Gemini loop, offline mode, tools, public chat, WhatsApp,
 * analytics). External APIs are faked.
 */
final class HDentalWebShopAssistantTest extends TestCase
{
    use DatabaseTransactions;

    private const SHOP = 'https://shop.test';

    private const SHOP_KEY = 'test-integration-key-0123456789abcdef';

    private const WA_SECRET = 'meta-app-secret-0123456789';

    protected function setUp(): void
    {
        parent::setUp();

        if ( DB::connection()->getDatabaseName() !== 'nexopos_testing' ) {
            $this->markTestSkipped( 'These tests only run against the nexopos_testing database.' );
        }

        /**
         * These tests check amounts without TVA (HDentalTvaTest covers the TVA added on top).
         */
        foreach ( [ 'hd_tva_invoices', 'hd_tva_quotes', 'hd_tva_delivery', 'hd_tva_pos' ] as $key ) {
            ns()->option->set( $key, 'no' );
        }

        Http::preventStrayRequests();
        Auth::login( $this->admin() );
    }

    private function admin(): User
    {
        return User::whereHas( 'roles', fn( $q ) => $q->where( 'namespace', Role::ADMIN ) )->orderBy( 'id' )->firstOrFail();
    }

    private function cashier(): User
    {
        $existing = User::whereHas( 'roles', fn( $q ) => $q->where( 'namespace', Role::STORECASHIER ) )->first();

        if ( $existing instanceof User ) {
            return $existing;
        }

        $user = new User;
        $user->username = 'caissier-test-' . uniqid();
        $user->email = $user->username . '@test.local';
        $user->password = bcrypt( 'not-used' );
        $user->active = true;
        $user->author_id = $this->admin()->id;
        $user->save();
        app( \App\Services\UsersService::class )->setUserRole( $user, [ Role::namespace( Role::STORECASHIER )->id ] );

        return $user->fresh();
    }

    private function configureShop(): WebShopService
    {
        $service = app( WebShopService::class );
        $service->saveSettings( [ 'enabled' => true, 'url' => self::SHOP, 'api_key' => self::SHOP_KEY, 'push_stock' => true ] );

        return $service;
    }

    private function settings(): AssistantSettings
    {
        return app( AssistantSettings::class );
    }

    private function unitQuantity( string $sku ): ProductUnitQuantity
    {
        return ProductUnitQuantity::where( 'product_id', Product::where( 'sku', $sku )->value( 'id' ) )->firstOrFail();
    }

    /**
     * Order as returned by the shop integration API.
     *
     * @return array<string, mixed>
     */
    private function shopOrder( string $number, string $sku = 'WEB-COMP-A2', float $quantity = 2, array $overrides = [] ): array
    {
        return array_merge( [
            'id' => 41,
            'number' => $number,
            'status' => 'pending',
            'customer' => [ 'fullName' => 'Dr Amel Test', 'email' => 'amel.' . strtolower( $number ) . '@example.test', 'phone' => '+213 555 12 34 56', 'company' => 'Cabinet Test' ],
            'shipping' => [ 'country' => 'DZ', 'wilaya' => 'Oran', 'commune' => 'Bir El Djir', 'address' => '12 rue des Tests' ],
            'notes' => 'Livrer le matin',
            'paymentMethod' => 'cod',
            'locale' => 'fr',
            'subtotal' => 4500 * $quantity,
            'shippingFee' => 600,
            'total' => 4500 * $quantity + 600,
            'items' => [ [ 'sku' => $sku, 'name' => 'Composite A2 (site)', 'image' => null, 'unitPrice' => 4500, 'quantity' => $quantity, 'lineTotal' => 4500 * $quantity ] ],
            'events' => [ [ 'status' => 'pending', 'note' => null, 'createdAt' => '2026-12-01 09:00:00' ] ],
            'createdAt' => '2026-12-01T09:00:00Z',
            'updatedAt' => '2026-12-01T09:00:00Z',
        ], $overrides );
    }

    private function linkComposite(): Product
    {
        $product = Product::where( 'sku', 'HD-0105' )->firstOrFail();
        $product->hd_web_sku = 'WEB-COMP-A2';
        $product->save();

        return $product;
    }

    /**
     * @param array<int, array<string, mixed>> $parts
     */
    private function geminiResponse( array $parts, int $in = 120, int $out = 30 ): array
    {
        return [
            'candidates' => [ [ 'content' => [ 'role' => 'model', 'parts' => $parts ], 'finishReason' => 'STOP' ] ],
            'usageMetadata' => [ 'promptTokenCount' => $in, 'candidatesTokenCount' => $out ],
        ];
    }

    private function configureWhatsApp(): void
    {
        $this->settings()->save( [
            'enabled' => true,
            'wa_enabled' => true,
            'wa_phone_number_id' => '109876543210',
            'wa_access_token' => 'EAAG-test-access-token-0123456789',
            'wa_app_secret' => self::WA_SECRET,
        ] );
    }

    /**
     * @return array<string, mixed>
     */
    private function whatsAppPayload( string $messageId, string $text, string $from = '213555123456' ): array
    {
        return [
            'object' => 'whatsapp_business_account',
            'entry' => [ [
                'id' => '1',
                'changes' => [ [
                    'field' => 'messages',
                    'value' => [
                        'messaging_product' => 'whatsapp',
                        'contacts' => [ [ 'wa_id' => $from, 'profile' => [ 'name' => 'Dr Karim' ] ] ],
                        'messages' => [ [ 'id' => $messageId, 'from' => $from, 'type' => 'text', 'text' => [ 'body' => $text ], 'timestamp' => (string) time() ] ],
                    ],
                ] ],
            ] ],
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Online shop                                                         */
    /* ------------------------------------------------------------------ */

    public function test_signed_webhook_creates_the_web_order(): void
    {
        $this->configureShop();
        $body = json_encode( [ 'event' => 'order.created', 'order' => $this->shopOrder( 'HD-T-1001' ) ] );

        $this->call( 'POST', '/api/hdental/public/webshop/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HDENTAL_SIGNATURE' => 'sha256=' . hash_hmac( 'sha256', $body, self::SHOP_KEY ),
        ], $body )->assertOk()->assertJson( [ 'received' => true, 'number' => 'HD-T-1001' ] );

        $order = WebOrder::where( 'number', 'HD-T-1001' )->firstOrFail();
        $this->assertSame( WebOrder::STATUS_PENDING, $order->status );
        $this->assertSame( 'Oran', $order->wilaya );
        $this->assertEqualsWithDelta( 9600.0, $order->total, 0.001 );
        $this->assertSame( 'WEB-COMP-A2', $order->items[ 0 ][ 'sku' ] );
    }

    public function test_webhook_with_a_wrong_signature_is_rejected(): void
    {
        $this->configureShop();
        $body = json_encode( [ 'event' => 'order.created', 'order' => $this->shopOrder( 'HD-T-1002' ) ] );

        $this->call( 'POST', '/api/hdental/public/webshop/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HDENTAL_SIGNATURE' => 'sha256=' . hash_hmac( 'sha256', $body, 'another-key-another-key-another' ),
        ], $body )->assertStatus( 401 );

        $this->assertFalse( WebOrder::where( 'number', 'HD-T-1002' )->exists() );
    }

    public function test_sync_pulls_new_orders_and_pushes_the_stock_of_linked_products(): void
    {
        $service = $this->configureShop();
        $product = $this->linkComposite();
        $unitQuantity = $this->unitQuantity( 'HD-0105' );

        Http::fake( [
            self::SHOP . '/api/integration/orders*' => Http::response( [ 'data' => [ $this->shopOrder( 'HD-T-2001' ) ], 'nextCursor' => '2026-12-01 09:00:00' ] ),
            self::SHOP . '/api/integration/stock' => Http::response( [ 'updated' => 1, 'unknown' => [] ] ),
        ] );

        $summary = $service->sync( true );

        $this->assertSame( 1, $summary[ 'new' ] );
        $this->assertSame( 1, $summary[ 'stock' ][ 'updated' ] );
        $this->assertTrue( WebOrder::where( 'number', 'HD-T-2001' )->exists() );
        $this->assertSame( '2026-12-01 09:00:00', ns()->option->get( 'hd_webshop_cursor' ) );

        Http::assertSent( fn( Request $request ) => str_starts_with( $request->url(), self::SHOP . '/api/integration/orders' )
            && $request->hasHeader( 'Authorization', 'Bearer ' . self::SHOP_KEY ) );

        Http::assertSent( function ( Request $request ) use ( $product, $unitQuantity ) {
            if ( $request->url() !== self::SHOP . '/api/integration/stock' ) {
                return false;
            }

            $item = collect( $request[ 'items' ] )->firstWhere( 'sku', 'WEB-COMP-A2' );

            return $item !== null
                && $item[ 'stock' ] === (int) floor( (float) $unitQuantity->quantity )
                && $item[ 'price' ] === (int) round( (float) $unitQuantity->sale_price )
                && $item[ 'active' ] === ( $product->status === 'available' );
        } );
    }

    public function test_unchanged_stock_is_not_pushed_twice(): void
    {
        $service = $this->configureShop();
        $this->linkComposite();

        Http::fake( [ self::SHOP . '/api/integration/stock' => Http::response( [ 'updated' => 1, 'unknown' => [] ] ) ] );

        $first = $service->pushStock();
        $second = $service->pushStock();

        $this->assertSame( 1, $first[ 'updated' ] );
        $this->assertTrue( $second[ 'unchanged' ] );
        Http::assertSentCount( 1 );
    }

    public function test_status_change_is_pushed_and_retried_when_the_shop_is_down(): void
    {
        $service = $this->configureShop();
        $order = $service->upsert( $this->shopOrder( 'HD-T-3001' ) );

        Http::fake( [
            self::SHOP . '/api/integration/orders/*' => Http::sequence()
                ->push( [ 'message' => 'down' ], 503 )
                ->push( [ 'number' => 'HD-T-3001', 'status' => 'confirmed', 'updatedAt' => '2026-12-01T10:00:00Z' ] ),
        ] );

        $order = $service->updateStatus( $order, WebOrder::STATUS_CONFIRMED, 'Appel client OK' );
        $this->assertSame( WebOrder::STATUS_CONFIRMED, $order->status );
        $this->assertNotNull( $order->push_error );

        $this->assertSame( 1, $service->retryPendingPushes() );
        $this->assertNull( $order->fresh()->push_error );

        Http::assertSent( fn( Request $request ) => $request->url() === self::SHOP . '/api/integration/orders/HD-T-3001/status' && $request[ 'status' ] === 'confirmed' );
    }

    public function test_a_shop_update_does_not_overwrite_a_status_not_yet_pushed(): void
    {
        $service = $this->configureShop();
        $order = $service->upsert( $this->shopOrder( 'HD-T-3002' ) );

        $order->status = WebOrder::STATUS_CONFIRMED;
        $order->push_error = 'Connection refused';
        $order->save();

        $service->upsert( $this->shopOrder( 'HD-T-3002', overrides: [ 'status' => 'pending', 'updatedAt' => '2026-12-01T09:00:00Z' ] ) );

        $this->assertSame( WebOrder::STATUS_CONFIRMED, $order->fresh()->status );
    }

    public function test_web_order_becomes_an_invoice_and_takes_the_stock_out_once(): void
    {
        Http::fake( [ self::SHOP . '/api/integration/orders/*' => Http::response( [ 'status' => 'confirmed' ] ) ] );

        $service = $this->configureShop();
        $this->linkComposite();
        $before = (float) $this->unitQuantity( 'HD-0105' )->quantity;
        $order = $service->upsert( $this->shopOrder( 'HD-T-4001', quantity: 3 ) );

        $this->actingAs( $this->admin(), 'sanctum' )
            ->postJson( '/api/hdental/web-orders/' . $order->id . '/invoice', [ 'paid' => true, 'payment_identifier' => 'cash-payment' ] )
            ->assertOk()
            ->assertJsonPath( 'status', 'success' );

        $order->refresh();
        $this->assertNotNull( $order->order_id );
        $this->assertSame( WebOrder::STATUS_CONFIRMED, $order->status );
        $this->assertEqualsWithDelta( $before - 3, (float) $this->unitQuantity( 'HD-0105' )->quantity, 0.0001 );

        $invoice = Order::findOrFail( $order->order_id );
        $this->assertEqualsWithDelta( 4500 * 3 + 600, (float) $invoice->total, 0.01 );
        $this->assertSame( Order::PAYMENT_PAID, $invoice->payment_status );

        $customer = Customer::findOrFail( $order->customer_id );
        $this->assertSame( 'Dr Amel Test', trim( $customer->first_name . ' ' . $customer->last_name ) );

        $this->expectException( NotAllowedException::class );
        $service->invoice( $order->fresh() );
    }

    public function test_invoice_is_refused_while_a_product_is_not_linked(): void
    {
        $service = $this->configureShop();
        $order = $service->upsert( $this->shopOrder( 'HD-T-4002', 'UNKNOWN-SKU' ) );

        $this->expectException( NotAllowedException::class );
        $this->expectExceptionMessage( 'Associez d\'abord' );

        $service->invoice( $order );
    }

    public function test_web_orders_api_lists_counts_and_marks_an_order_as_seen(): void
    {
        $service = $this->configureShop();
        $order = $service->upsert( $this->shopOrder( 'HD-T-5001' ) );

        $this->actingAs( $this->admin(), 'sanctum' )
            ->getJson( '/api/hdental/web-orders?status=pending&search=HD-T-5001' )
            ->assertOk()
            ->assertJsonPath( 'data.0.number', 'HD-T-5001' )
            ->assertJsonPath( 'data.0.is_new', true )
            ->assertJsonStructure( [ 'data', 'meta', 'counts', 'unseen', 'shop' ] );

        $this->actingAs( $this->admin(), 'sanctum' )
            ->getJson( '/api/hdental/web-orders/' . $order->id )
            ->assertOk()
            ->assertJsonPath( 'items.0.sku', 'WEB-COMP-A2' )
            ->assertJsonPath( 'items.0.product_id', null );

        $this->assertNotNull( $order->fresh()->seen_at );
    }

    public function test_cashier_handles_orders_but_cannot_configure_the_shop(): void
    {
        $this->actingAs( $this->cashier(), 'sanctum' )->getJson( '/api/hdental/web-orders' )->assertOk();
        $this->actingAs( $this->cashier(), 'sanctum' )->getJson( '/api/hdental/webshop/settings' )->assertForbidden();
        $this->actingAs( $this->cashier(), 'sanctum' )->postJson( '/api/hdental/assistant/settings', [ 'enabled' => true ] )->assertForbidden();
    }

    public function test_shop_settings_never_expose_the_integration_key(): void
    {
        $this->configureShop();

        $response = $this->actingAs( $this->admin(), 'sanctum' )->getJson( '/api/hdental/webshop/settings' )->assertOk();

        $this->assertStringNotContainsString( self::SHOP_KEY, $response->getContent() );
        $response->assertJsonPath( 'has_key', true )->assertJsonPath( 'key_hint', '••••' . substr( self::SHOP_KEY, -4 ) );
        $this->assertNotSame( self::SHOP_KEY, ns()->option->get( 'hd_webshop_api_key' ) );
    }

    /* ------------------------------------------------------------------ */
    /* Assistant                                                           */
    /* ------------------------------------------------------------------ */

    public function test_without_api_key_the_assistant_answers_from_the_catalogue(): void
    {
        $this->settings()->save( [ 'enabled' => true ] );
        $assistant = app( AssistantService::class );
        $conversation = $assistant->startConversation( ChatConversation::CHANNEL_WEB );

        $reply = $assistant->reply( $conversation, 'composite' );

        $this->assertStringContainsString( 'Composite Universel A2', $reply->content );
        $this->assertSame( 'mode-sans-cle', $reply->error );
        $this->assertNotEmpty( $reply->products );
        $this->assertSame( 1, ChatDemand::where( 'conversation_id', $conversation->id )->where( 'type', ChatDemand::TYPE_PRODUCT_SEARCH )->count() );
        Http::assertNothingSent();
    }

    public function test_simplified_mode_extracts_keywords_and_greets_small_talk(): void
    {
        $this->settings()->save( [ 'enabled' => true, 'greeting' => 'Bonjour, que recherchez-vous ?' ] );
        $assistant = app( AssistantService::class );
        $conversation = $assistant->startConversation( ChatConversation::CHANNEL_WEB );

        $this->assertSame( 'Bonjour, que recherchez-vous ?', $assistant->reply( $conversation, 'Bonjour !' )->content );
        $this->assertSame( 0, ChatDemand::where( 'conversation_id', $conversation->id )->count() );

        $reply = $assistant->reply( $conversation, 'Bonjour, vous avez des gants nitrile svp ?' );

        $this->assertStringContainsString( 'Nitrile', $reply->content );
        $this->assertSame( 'gants nitrile', ChatDemand::where( 'conversation_id', $conversation->id )->value( 'query' ) );
    }

    public function test_disabled_assistant_sends_the_absence_message_and_flags_the_conversation(): void
    {
        $this->settings()->save( [ 'enabled' => false, 'offline_message' => 'Nous revenons vers vous.' ] );
        $assistant = app( AssistantService::class );
        $conversation = $assistant->startConversation( ChatConversation::CHANNEL_WEB );

        $reply = $assistant->reply( $conversation, 'Bonjour' );

        $this->assertSame( 'Nous revenons vers vous.', $reply->content );
        $this->assertTrue( $conversation->fresh()->needs_attention );
    }

    public function test_gemini_function_calling_loop_uses_the_catalogue_tool(): void
    {
        $this->settings()->save( [ 'enabled' => true, 'api_key' => 'AIza-test-key-0123456789abcdef', 'model' => 'gemini-3.5-flash-lite' ] );

        Http::fake( [
            'generativelanguage.googleapis.com/*' => Http::sequence()
                ->push( $this->geminiResponse( [ [ 'functionCall' => [ 'name' => 'search_products', 'args' => [ 'query' => 'composite' ], 'id' => 'call-1' ], 'thoughtSignature' => 'sig-1' ] ] ) )
                ->push( $this->geminiResponse( [ [ 'text' => 'Nous avons le **Composite Universel A2** à 4 500 DA. Combien en voulez-vous ?' ] ], 400, 40 ) ),
        ] );

        $assistant = app( AssistantService::class );
        $conversation = $assistant->startConversation( ChatConversation::CHANNEL_WEB );
        $reply = $assistant->reply( $conversation, 'Vous avez du composite ?' );

        $this->assertStringContainsString( 'Composite Universel A2', $reply->content );
        $this->assertNull( $reply->error );
        $this->assertSame( 520, $reply->tokens_in );
        $this->assertSame( 70, $reply->tokens_out );
        $this->assertSame( 'HD-0105', $reply->products[ 0 ][ 'reference' ] );

        $requests = Http::recorded()->map( fn( $pair ) => $pair[ 0 ] );
        $this->assertCount( 2, $requests );

        $first = $requests[ 0 ];
        $this->assertStringEndsWith( '/models/gemini-3.5-flash-lite:generateContent', $first->url() );
        $this->assertTrue( $first->hasHeader( 'x-goog-api-key', 'AIza-test-key-0123456789abcdef' ) );
        $this->assertContains( 'search_products', collect( $first[ 'tools' ][ 0 ][ 'functionDeclarations' ] )->pluck( 'name' )->all() );

        /**
         * The model turn is replayed with its signature, then the tool result.
         */
        $contents = $requests[ 1 ][ 'contents' ];
        $modelTurn = $contents[ count( $contents ) - 2 ];
        $toolTurn = $contents[ count( $contents ) - 1 ];
        $this->assertSame( 'model', $modelTurn[ 'role' ] );
        $this->assertSame( 'sig-1', $modelTurn[ 'parts' ][ 0 ][ 'thoughtSignature' ] );
        $this->assertSame( 'user', $toolTurn[ 'role' ] );
        $this->assertSame( 'search_products', $toolTurn[ 'parts' ][ 0 ][ 'functionResponse' ][ 'name' ] );
        $this->assertSame( 'call-1', $toolTurn[ 'parts' ][ 0 ][ 'functionResponse' ][ 'id' ] );
        $this->assertGreaterThan( 0, $toolTurn[ 'parts' ][ 0 ][ 'functionResponse' ][ 'response' ][ 'count' ] );
        $this->assertArrayNotHasKey( '_card', $toolTurn[ 'parts' ][ 0 ][ 'functionResponse' ][ 'response' ][ 'products' ][ 0 ] );
    }

    public function test_retired_model_switches_to_a_current_model_and_is_saved(): void
    {
        $this->settings()->save( [ 'enabled' => true, 'api_key' => 'AIza-test-key-0123456789abcdef', 'model' => 'gemini-2.5-flash-lite' ] );

        Http::fake( [
            'generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash-lite:generateContent' => Http::response( [ 'error' => [ 'code' => 404, 'message' => 'This model models/gemini-2.5-flash-lite is no longer available to new users.' ] ], 404 ),
            'generativelanguage.googleapis.com/v1beta/models/gemini-flash-lite-latest:generateContent' => Http::response( [ 'error' => [ 'message' => 'This model is currently experiencing high demand.' ] ], 503 ),
            'generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent' => Http::response( $this->geminiResponse( [ [ 'text' => 'Bonjour ! Que recherchez-vous ?' ] ] ) ),
        ] );

        $assistant = app( AssistantService::class );
        $conversation = $assistant->startConversation( ChatConversation::CHANNEL_WEB );
        $reply = $assistant->reply( $conversation, 'hey' );

        $this->assertSame( 'Bonjour ! Que recherchez-vous ?', $reply->content );
        $this->assertNull( $reply->error );
        $this->assertSame( 'gemini-3.5-flash-lite', $this->settings()->get( 'model' ) );
        Http::assertSentCount( 3 );
    }

    public function test_reply_language_follows_the_latest_customer_message(): void
    {
        $this->settings()->save( [ 'enabled' => true, 'widget_enabled' => true, 'widget_origins' => '', 'api_key' => 'AIza-test-key-0123456789abcdef', 'model' => 'gemini-3.5-flash-lite' ] );
        $key = $this->settings()->get( 'widget_key' );

        Http::fake( [ 'generativelanguage.googleapis.com/*' => Http::response( $this->geminiResponse( [ [ 'text' => 'نعم، لدينا مواد التخدير.' ] ] ) ) ] );

        $token = $this->postJson( '/api/hdental/public/chat/session', [ 'key' => $key, 'language' => 'fr' ] )->json( 'token' );
        $this->postJson( '/api/hdental/public/chat/message', [ 'key' => $key, 'token' => $token, 'message' => 'هل عندكم مادة تخدير؟', 'language' => 'ar' ] )
            ->assertOk()
            ->assertJsonPath( 'reply.content', 'نعم، لدينا مواد التخدير.' );

        $this->assertSame( 'ar', ChatConversation::where( 'token', $token )->value( 'language' ) );

        $system = Http::recorded()->first()[ 0 ][ 'systemInstruction' ][ 'parts' ][ 0 ][ 'text' ];
        $this->assertStringContainsString( 'langue du DERNIER message', $system );
        $this->assertStringContainsString( 'toute ta réponse doit être en arabe', $system );
        $this->assertGreaterThan( strpos( $system, 'Date du jour' ), strrpos( $system, 'Langue de cette réponse' ), 'The language of the answer is the last instruction of the prompt.' );

        $french = app( AssistantService::class )->systemPrompt( ChatConversation::where( 'token', $token )->first(), 'Bonjour, vous avez du composite ?' );
        $this->assertStringNotContainsString( 'toute ta réponse doit être en arabe', $french );
    }

    public function test_darija_is_answered_in_arabic_letters_and_arabizi_only_when_the_customer_insists(): void
    {
        $arabicLetters = 'darija ALGÉRIENNE, en lettres arabes';
        $arabizi = 'réponds en arabizi ALGÉRIEN';
        $first = 'salam khoya, nhws 3la gants nitrile ta3 cabinet, 3andkom ?';
        $second = 'ch7al la boite ?';
        $third = 'mlih, w kayen masques ta3 chirurgie ? n7eb 3 boites';

        $this->assertStringContainsString( $arabicLetters, AssistantService::languageHint( 'ahla', 'fr' ), 'A greeting in Latin letters gets darija in Arabic letters.' );
        $this->assertStringContainsString( $arabicLetters, AssistantService::languageHint( 'wach kayen les gants ?', 'fr' ) );
        $this->assertStringNotContainsString( $arabizi, AssistantService::languageHint( $first, 'fr' ), 'A long first arabizi message is answered in Arabic letters.' );
        $this->assertStringContainsString( "N'écris pas en arabizi", AssistantService::languageHint( $first, 'fr' ) );
        $this->assertStringNotContainsString( $arabizi, AssistantService::languageHint( $second, 'fr', [ $first ] ), 'Two arabizi messages are not enough.' );
        $this->assertStringContainsString( $arabizi, AssistantService::languageHint( $third, 'fr', [ 'ahla', $first, $second ] ), 'A customer who keeps writing in arabizi (3 messages, 15+ words) gets arabizi.' );
        $this->assertStringNotContainsString( $arabizi, AssistantService::languageHint( $third, 'fr', [ $first, 'واش كاين القفازات؟', $second ] ), 'Arabic letters restart the count.' );
        $this->assertStringNotContainsString( $arabizi, AssistantService::languageHint( $third, 'fr', [ $first, 'Bonjour, avez-vous des gants ?', $second ] ), 'French restarts the count.' );
        $this->assertStringNotContainsString( $arabizi, AssistantService::languageHint( '3andkom ?', 'fr', [ 'ch7al ?', 'w ta3 ?' ] ), 'Three very short arabizi messages are not enough.' );
        $this->assertStringContainsString( $arabicLetters, AssistantService::languageHint( 'واش كاين القفازات؟ شحال العلبة؟', 'fr' ) );
        $this->assertStringContainsString( 'toute ta réponse doit être en arabe', AssistantService::languageHint( 'هل لديكم قفازات طبية؟', 'fr' ) );

        $french = AssistantService::languageHint( 'Bonjour, avez-vous des gants en taille M ? 3 boîtes', 'fr' );
        $this->assertStringContainsString( 'français si le message est en français', $french, 'French stays French.' );
        $this->assertStringContainsString( "N'écris pas en arabizi", $french );

        $rules = AssistantService::LANGUAGE_RULES;
        $this->assertStringContainsString( 'jamais de ta propre initiative', $rules );
        $this->assertStringContainsString( 'ALGÉRIENNE', $rules );
        $this->assertStringContainsString( 'Jamais de tunisien', $rules );
        $this->assertStringContainsString( 'تلوّج', $rules, 'Tunisian words are explicitly forbidden.' );
    }

    public function test_models_list_keeps_current_text_models_only(): void
    {
        Http::fake( [ 'generativelanguage.googleapis.com/v1beta/models*' => Http::response( [ 'models' => collect( [
            'gemini-2.5-flash', 'gemini-flash-lite-latest', 'gemini-3.5-flash-lite', 'gemini-3.5-flash', 'gemini-3.1-flash-image', 'gemini-3.8-flash-tts', 'text-embedding-004', 'gemini-robotics-er-2-preview',
        ] )->map( fn( $id ) => [ 'name' => 'models/' . $id, 'displayName' => $id, 'supportedGenerationMethods' => [ 'generateContent' ] ] )->all() ] ) ] );

        $ids = collect( app( \App\Services\HDental\Assistant\GeminiClient::class )->models( 'AIza-test-key-0123456789abcdef' ) )->pluck( 'id' )->all();

        $this->assertSame( [ 'gemini-flash-lite-latest', 'gemini-3.5-flash', 'gemini-3.5-flash-lite' ], $ids );
    }

    public function test_gemini_error_falls_back_and_asks_for_a_human(): void
    {
        $this->settings()->save( [ 'enabled' => true, 'api_key' => 'AIza-test-key-0123456789abcdef' ] );

        Http::fake( [ 'generativelanguage.googleapis.com/*' => Http::response( [ 'error' => [ 'message' => 'Resource exhausted' ] ], 429 ) ] );

        $assistant = app( AssistantService::class );
        $conversation = $assistant->startConversation( ChatConversation::CHANNEL_WEB );
        $reply = $assistant->reply( $conversation, 'xqzw introuvable' );

        $this->assertStringContainsString( 'Quota Gemini', $reply->error );
        $this->assertSame( $this->settings()->get( 'handoff_message' ), $reply->content );
        $this->assertTrue( $conversation->fresh()->needs_attention );
    }

    /**
     * A message written by the customer in the conversation.
     */
    private function customerSays( ChatConversation $conversation, string $text ): void
    {
        $message = new ChatMessage;
        $message->conversation_id = $conversation->id;
        $message->role = ChatMessage::ROLE_USER;
        $message->content = $text;
        $message->save();
    }

    public function test_order_request_tool_records_an_order_to_confirm(): void
    {
        $assistant = app( AssistantService::class );
        $conversation = $assistant->startConversation( ChatConversation::CHANNEL_WHATSAPP, '213555000111', [ 'contact_phone' => '+213555000111' ] );
        $this->customerSays( $conversation, 'Je suis Dr Sara Test, livrez à Hydra (Alger) svp' );

        $tools = app( AssistantTools::class );
        $tools->conversation = $conversation;

        $result = $tools->createOrderRequest( [
            'customer_name' => 'Dr Sara Test',
            'phone' => '0555000111',
            'wilaya' => 'Alger',
            'address' => 'Hydra',
            'items' => [ [ 'reference' => 'HD-0105', 'quantity' => 2 ], [ 'reference' => 'HD-0103', 'quantity' => 5 ] ],
        ] );

        $this->assertTrue( $result[ 'created' ] );

        $order = WebOrder::where( 'number', $result[ 'number' ] )->firstOrFail();
        $this->assertSame( WebOrder::SOURCE_WHATSAPP, $order->source );
        $this->assertSame( WebOrder::STATUS_PENDING, $order->status );
        $this->assertSame( $conversation->id, $order->conversation_id );
        $this->assertCount( 2, $order->items );
        $this->assertEqualsWithDelta( 2 * 4500 + 5 * 350, $order->subtotal, 0.001 );
        $this->assertTrue( $conversation->fresh()->needs_attention );
    }

    public function test_an_order_needs_a_phone_number_written_by_the_customer(): void
    {
        $conversation = app( AssistantService::class )->startConversation( ChatConversation::CHANNEL_WEB );
        $tools = app( AssistantTools::class );
        $tools->conversation = $conversation;
        $order = [ 'customer_name' => 'Walid Messaoudi', 'wilaya' => 'Oran', 'address' => 'Bir El Djir', 'items' => [ [ 'reference' => 'HD-0103', 'quantity' => 1 ] ] ];

        $this->customerSays( $conversation, 'Je suis Walid Messaoudi, envoyez à Bir El Djir, Oran' );

        $invented = $tools->createOrderRequest( array_merge( $order, [ 'phone' => '0555 55 55 55' ] ) );
        $this->assertFalse( $invented[ 'created' ], 'A number the customer never wrote is refused.' );
        $this->assertStringContainsString( 'téléphone', $invented[ 'error' ] );

        $missing = $tools->createOrderRequest( $order );
        $this->assertFalse( $missing[ 'created' ] );
        $this->assertStringContainsString( 'numéro', $missing[ 'error' ] );

        $this->customerSays( $conversation, 'mon numéro 0555555555' );
        $fake = $tools->createOrderRequest( array_merge( $order, [ 'phone' => '0555555555' ] ) );
        $this->assertFalse( $fake[ 'created' ], 'A fake number is refused even when typed.' );
        $this->assertStringContainsString( 'valide', $fake[ 'error' ] );

        $this->customerSays( $conversation, 'Pardon, c\'est le +213 661 23 45 67' );
        $created = $tools->createOrderRequest( array_merge( $order, [ 'phone' => '0661234567' ] ) );
        $this->assertTrue( $created[ 'created' ] );
        $this->assertSame( '0661234567', WebOrder::where( 'number', $created[ 'number' ] )->value( 'phone' ) );

        $other = app( AssistantService::class )->startConversation( ChatConversation::CHANNEL_WEB );
        $tools->conversation = $other;
        $this->customerSays( $other, 'Bonjour, 0661 23 45 67, livraison à Oran' );
        $invention = $tools->createOrderRequest( array_merge( $order, [ 'phone' => '0661234567' ] ) );
        $this->assertFalse( $invention[ 'created' ], 'A name the customer did not give is refused.' );
        $this->assertStringContainsString( 'nom', $invention[ 'error' ] );
    }

    public function test_completing_an_order_updates_it_instead_of_creating_a_duplicate(): void
    {
        $assistant = app( AssistantService::class );
        $conversation = $assistant->startConversation( ChatConversation::CHANNEL_WEB );
        $tools = app( AssistantTools::class );
        $tools->conversation = $conversation;
        $this->customerSays( $conversation, 'Horia, 0733 22 11 00, Mostaganem' );

        $first = $tools->createOrderRequest( [
            'customer_name' => 'Horia', 'phone' => '0733221100', 'wilaya' => 'Mostaganem', 'address' => 'Mostaganem',
            'items' => [ [ 'reference' => 'HD-0103', 'quantity' => 5 ] ],
        ] );
        $this->assertTrue( $first[ 'created' ] );

        $duplicate = $tools->createOrderRequest( [
            'customer_name' => 'Horia', 'phone' => '0733221100', 'wilaya' => 'Mostaganem', 'address' => 'Rue Bouhraoua, Mostaganem',
            'items' => [ [ 'reference' => 'HD-0103', 'quantity' => 5 ] ],
        ] );
        $this->assertFalse( $duplicate[ 'created' ] );
        $this->assertSame( $first[ 'number' ], $duplicate[ 'existing_number' ] );

        $this->customerSays( $conversation, 'Mon adresse : rue Bouhraoua, Mostaganem' );
        $updated = $tools->updateOrderRequest( [ 'address' => 'Rue Bouhraoua, Mostaganem', 'items' => [ [ 'reference' => 'HD-0103', 'quantity' => 5 ], [ 'reference' => 'HD-0106', 'quantity' => 1 ] ] ] );
        $this->assertTrue( $updated[ 'updated' ] );
        $this->assertSame( [ 'adresse', 'produits' ], $updated[ 'changes' ] );

        $this->assertSame( 1, WebOrder::where( 'conversation_id', $conversation->id )->count() );
        $order = WebOrder::where( 'number', $first[ 'number' ] )->firstOrFail();
        $this->assertSame( 'Rue Bouhraoua, Mostaganem', $order->address );
        $this->assertCount( 2, $order->items );
        $this->assertEqualsWithDelta( 5 * 350 + 9800, $order->total, 0.001 );
        $this->assertStringContainsString( 'Modifiée par l\'assistant', collect( $order->events )->last()[ 'note' ] );

        $this->customerSays( $conversation, 'Une autre commande séparée, livrée à Oran' );
        $separate = $tools->createOrderRequest( [
            'customer_name' => 'Horia', 'phone' => '0733221100', 'wilaya' => 'Oran', 'address' => 'Oran',
            'items' => [ [ 'reference' => 'HD-0105', 'quantity' => 1 ] ], 'new_order' => true,
        ] );
        $this->assertTrue( $separate[ 'created' ] );

        $order->status = WebOrder::STATUS_CONFIRMED;
        $order->save();
        $this->customerSays( $conversation, 'Finalement livrez ailleurs' );
        $locked = $tools->updateOrderRequest( [ 'number' => $order->number, 'address' => 'Ailleurs' ] );
        $this->assertFalse( $locked[ 'updated' ] );
        $this->assertStringContainsString( 'conseiller', $locked[ 'error' ], 'A confirmed order is no longer changed by the assistant.' );
    }

    public function test_handoff_stops_the_bot_until_an_agent_hands_back(): void
    {
        $this->settings()->save( [ 'enabled' => true ] );
        $assistant = app( AssistantService::class );
        $conversation = $assistant->startConversation( ChatConversation::CHANNEL_WEB );

        $tools = app( AssistantTools::class );
        $tools->conversation = $conversation;
        $tools->handoff( 'Demande de remise sur volume' );

        $conversation->refresh();
        $this->assertSame( ChatConversation::STATUS_HUMAN, $conversation->status );
        $this->assertNull( $assistant->reply( $conversation, 'Alors ?' ) );

        $this->actingAs( $this->admin(), 'sanctum' )
            ->postJson( '/api/hdental/assistant/conversations/' . $conversation->id . '/reply', [ 'message' => 'Bonjour, je vous prépare une offre.' ] )
            ->assertOk()
            ->assertJsonPath( 'data.role', 'agent' );

        $this->assertFalse( $conversation->fresh()->needs_attention );

        $this->actingAs( $this->admin(), 'sanctum' )
            ->postJson( '/api/hdental/assistant/conversations/' . $conversation->id, [ 'status' => 'bot' ] )
            ->assertOk();

        $this->assertNotNull( $assistant->reply( $conversation->fresh(), 'composite' ) );
    }

    public function test_knowledge_base_crud_and_starter_import_is_idempotent(): void
    {
        $admin = $this->actingAs( $this->admin(), 'sanctum' );

        $first = $admin->postJson( '/api/hdental/assistant/knowledge/starter' )->assertOk();
        $count = KbArticle::count();
        $this->assertGreaterThanOrEqual( 6, $count );
        $admin->postJson( '/api/hdental/assistant/knowledge/starter' )->assertOk();
        $this->assertSame( $count, KbArticle::count() );

        $id = $admin->postJson( '/api/hdental/assistant/knowledge', [ 'title' => 'Garantie des moteurs', 'content' => 'Les moteurs sont garantis 12 mois.', 'tags' => 'garantie; moteur, moteur' ] )
            ->assertOk()
            ->json( 'data.id' );
        $this->assertSame( 'garantie, moteur', KbArticle::findOrFail( $id )->tags );

        $found = app( AssistantTools::class )->findArticles( 'garantie moteur' );
        $this->assertSame( $id, $found->first()?->id );

        $admin->postJson( '/api/hdental/assistant/knowledge', [ 'content' => 'Sans titre' ] )->assertStatus( 422 );
        $admin->deleteJson( '/api/hdental/assistant/knowledge/' . $id )->assertOk();
        $this->assertNull( KbArticle::find( $id ) );
    }

    public function test_settings_api_encrypts_secrets_and_hides_them(): void
    {
        $this->actingAs( $this->admin(), 'sanctum' )
            ->postJson( '/api/hdental/assistant/settings', [ 'enabled' => true, 'api_key' => 'AIza-secret-key-0123456789abcd', 'temperature' => 0.2, 'widget_color' => '#123abc' ] )
            ->assertOk()
            ->assertJsonPath( 'data.has_api_key', true )
            ->assertJsonPath( 'data.api_key_hint', '••••abcd' )
            ->assertJsonMissingPath( 'data.api_key' );

        $this->assertSame( 'AIza-secret-key-0123456789abcd', $this->settings()->secret( 'api_key' ) );
        $this->assertStringNotContainsString( 'AIza', (string) ns()->option->get( 'hd_ai_api_key' ) );
        $this->assertSame( 0.2, $this->settings()->get( 'temperature' ) );

        $this->actingAs( $this->admin(), 'sanctum' )
            ->postJson( '/api/hdental/assistant/settings', [ 'widget_color' => 'red' ] )
            ->assertStatus( 422 );

        $this->actingAs( $this->admin(), 'sanctum' )
            ->postJson( '/api/hdental/assistant/settings', [ 'clear_api_key' => true ] )
            ->assertOk()
            ->assertJsonPath( 'data.has_api_key', false );
    }

    public function test_playground_conversations_are_kept_out_of_the_inbox(): void
    {
        $this->settings()->save( [ 'enabled' => false ] );

        $token = $this->actingAs( $this->admin(), 'sanctum' )
            ->postJson( '/api/hdental/assistant/playground', [ 'message' => 'composite' ] )
            ->assertOk()
            ->assertJsonPath( 'mode', 'offline' )
            ->json( 'token' );

        $conversation = ChatConversation::where( 'token', $token )->firstOrFail();
        $this->assertSame( ChatConversation::CHANNEL_TEST, $conversation->channel );

        $ids = collect( $this->actingAs( $this->admin(), 'sanctum' )->getJson( '/api/hdental/assistant/conversations?status=' )->json( 'data' ) )->pluck( 'id' );
        $this->assertNotContains( $conversation->id, $ids );
    }

    /* ------------------------------------------------------------------ */
    /* Public chat widget                                                  */
    /* ------------------------------------------------------------------ */

    public function test_public_chat_checks_the_widget_key_and_allowed_origins(): void
    {
        $this->settings()->save( [ 'enabled' => true, 'widget_enabled' => true, 'widget_origins' => "https://hdentalproducts.dz\nhttps://www.hdentalproducts.dz/" ] );
        $key = $this->settings()->get( 'widget_key' );

        $this->getJson( '/api/hdental/public/chat/config?key=wrong' )->assertStatus( 401 );
        $this->getJson( '/api/hdental/public/chat/config?key=' . $key, [ 'Origin' => 'https://evil.example' ] )->assertStatus( 403 );
        $this->getJson( '/api/hdental/public/chat/config?key=' . $key, [ 'Origin' => 'https://www.hdentalproducts.dz' ] )
            ->assertOk()
            ->assertJsonStructure( [ 'name', 'title', 'subtitle', 'color', 'position', 'greeting', 'logo' ] );

        $this->settings()->save( [ 'widget_enabled' => false ] );
        $this->getJson( '/api/hdental/public/chat/config?key=' . $key, [ 'Origin' => 'https://hdentalproducts.dz' ] )->assertStatus( 403 );
    }

    public function test_public_chat_session_message_and_agent_reply_polling(): void
    {
        $this->settings()->save( [ 'enabled' => true, 'widget_enabled' => true, 'widget_origins' => '' ] );
        $key = $this->settings()->get( 'widget_key' );

        $token = $this->postJson( '/api/hdental/public/chat/session', [ 'key' => $key, 'page_url' => 'https://shop.test/produits' ] )
            ->assertOk()
            ->json( 'token' );

        $response = $this->postJson( '/api/hdental/public/chat/message', [ 'key' => $key, 'token' => $token, 'message' => '<b>composite</b>' ] )
            ->assertOk()
            ->assertJsonPath( 'status', 'bot' );

        $this->assertStringContainsString( 'Composite Universel A2', $response->json( 'reply.content' ) );
        $this->assertArrayNotHasKey( 'id', $response->json( 'reply.products.0' ) );

        $conversation = ChatConversation::where( 'token', $token )->firstOrFail();
        $this->assertSame( 'composite', ChatMessage::where( 'conversation_id', $conversation->id )->where( 'role', 'user' )->value( 'content' ) );
        $this->assertSame( 'https://shop.test/produits', $conversation->page_url );

        $agent = app( AssistantService::class )->agentReply( $conversation, 'Un conseiller vous répond.', $this->admin()->id );

        $this->getJson( '/api/hdental/public/chat/messages?key=' . $key . '&token=' . $token . '&after=' . $response->json( 'last_id' ) )
            ->assertOk()
            ->assertJsonPath( 'status', 'human' )
            ->assertJsonPath( 'data.0.id', $agent->id )
            ->assertJsonPath( 'data.0.role', 'agent' );

        $this->postJson( '/api/hdental/public/chat/message', [ 'key' => $key, 'token' => $token, 'message' => 'Merci' ] )
            ->assertOk()
            ->assertJsonPath( 'reply', null )
            ->assertJsonPath( 'status', 'human' );

        $this->postJson( '/api/hdental/public/chat/message', [ 'key' => $key, 'token' => str_repeat( 'x', 48 ), 'message' => 'Allô' ] )->assertStatus( 404 );
    }

    public function test_public_chat_is_rate_limited_per_conversation(): void
    {
        $this->settings()->save( [ 'enabled' => false, 'widget_enabled' => true, 'widget_origins' => '' ] );
        $key = $this->settings()->get( 'widget_key' );
        $token = $this->postJson( '/api/hdental/public/chat/session', [ 'key' => $key ] )->json( 'token' );

        for ( $i = 0; $i < 8; $i++ ) {
            $this->postJson( '/api/hdental/public/chat/message', [ 'key' => $key, 'token' => $token, 'message' => 'Message ' . $i ] )->assertOk();
        }

        $this->postJson( '/api/hdental/public/chat/message', [ 'key' => $key, 'token' => $token, 'message' => 'Encore' ] )
            ->assertStatus( 429 )
            ->assertJsonStructure( [ 'message', 'retry_after' ] );
    }

    /* ------------------------------------------------------------------ */
    /* WhatsApp                                                            */
    /* ------------------------------------------------------------------ */

    public function test_whatsapp_webhook_verification_handshake(): void
    {
        $token = $this->settings()->get( 'wa_verify_token' );

        $this->get( '/api/hdental/public/whatsapp/webhook?hub.mode=subscribe&hub.verify_token=' . $token . '&hub.challenge=1158201444' )
            ->assertOk()
            ->assertSeeText( '1158201444' );

        $this->get( '/api/hdental/public/whatsapp/webhook?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=1158201444' )->assertForbidden();
    }

    public function test_whatsapp_message_is_answered_once_and_delivered(): void
    {
        $this->configureWhatsApp();

        Http::fake( [ 'graph.facebook.com/*' => Http::response( [ 'messaging_product' => 'whatsapp', 'messages' => [ [ 'id' => 'wamid.OUT-1' ] ] ] ) ] );

        $body = json_encode( $this->whatsAppPayload( 'wamid.IN-1', 'composite' ) );
        $server = [ 'CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256=' . hash_hmac( 'sha256', $body, self::WA_SECRET ) ];

        $this->call( 'POST', '/api/hdental/public/whatsapp/webhook', [], [], [], $server, $body )->assertOk()->assertJsonPath( 'handled', 1 );

        $conversation = ChatConversation::where( 'channel', ChatConversation::CHANNEL_WHATSAPP )->where( 'contact_id', '213555123456' )->firstOrFail();
        $this->assertSame( 'Dr Karim', $conversation->contact_name );

        $assistantMessage = ChatMessage::where( 'conversation_id', $conversation->id )->where( 'role', 'assistant' )->firstOrFail();
        $this->assertSame( 'sent', $assistantMessage->delivery_status );
        $this->assertSame( 'wamid.OUT-1', $assistantMessage->external_id );

        Http::assertSent( fn( Request $request ) => str_ends_with( $request->url(), '/109876543210/messages' )
            && ( $request[ 'type' ] ?? null ) === 'text'
            && $request[ 'to' ] === '213555123456'
            && str_contains( $request[ 'text' ][ 'body' ], 'Composite Universel A2' )
            && $request->hasHeader( 'Authorization', 'Bearer EAAG-test-access-token-0123456789' ) );

        /**
         * Meta retries deliveries: the same message id is ignored.
         */
        $this->call( 'POST', '/api/hdental/public/whatsapp/webhook', [], [], [], $server, $body )->assertOk()->assertJsonPath( 'handled', 0 );
        $this->assertSame( 2, ChatMessage::where( 'conversation_id', $conversation->id )->count() );

        $status = json_encode( [ 'entry' => [ [ 'changes' => [ [ 'value' => [ 'statuses' => [ [ 'id' => 'wamid.OUT-1', 'status' => 'read' ] ] ] ] ] ] ] ] );
        $this->call( 'POST', '/api/hdental/public/whatsapp/webhook', [], [], [], [ 'CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256=' . hash_hmac( 'sha256', $status, self::WA_SECRET ) ], $status )->assertOk();
        $this->assertSame( 'read', $assistantMessage->fresh()->delivery_status );
    }

    public function test_whatsapp_webhook_rejects_unsigned_payloads(): void
    {
        $this->configureWhatsApp();
        $body = json_encode( $this->whatsAppPayload( 'wamid.IN-2', 'Bonjour' ) );

        $this->call( 'POST', '/api/hdental/public/whatsapp/webhook', [], [], [], [ 'CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256=forged' ], $body )->assertStatus( 401 );
        $this->call( 'POST', '/api/hdental/public/whatsapp/webhook', [], [], [], [ 'CONTENT_TYPE' => 'application/json' ], $body )->assertStatus( 401 );

        $this->assertFalse( ChatMessage::where( 'external_id', 'wamid.IN-2' )->exists() );
    }

    public function test_agent_cannot_send_free_text_on_whatsapp_after_24_hours(): void
    {
        $this->configureWhatsApp();
        $conversation = app( AssistantService::class )->startConversation( ChatConversation::CHANNEL_WHATSAPP, '213555999888' );
        $conversation->last_customer_message_at = now()->subHours( 30 );
        $conversation->save();

        $this->actingAs( $this->admin(), 'sanctum' )
            ->postJson( '/api/hdental/assistant/conversations/' . $conversation->id . '/reply', [ 'message' => 'Bonjour' ] )
            ->assertForbidden();

        $this->assertSame( 0, ChatMessage::where( 'conversation_id', $conversation->id )->count() );
        Http::assertNothingSent();
    }

    public function test_whatsapp_format_converts_markdown_and_appends_product_links(): void
    {
        $text = app( \App\Services\HDental\Assistant\WhatsAppService::class )->format( "## Offre\n**Composite** dispo, voir [la fiche](https://shop.test/p/1)", [
            [ 'name' => 'Composite A2', 'url' => 'https://shop.test/p/2' ],
            [ 'name' => 'Déjà cité', 'url' => 'https://shop.test/p/1' ],
        ] );

        $this->assertSame( "Offre\n*Composite* dispo, voir la fiche (https://shop.test/p/1)\n\n🔗 Composite A2 : https://shop.test/p/2", $text );
    }

    /* ------------------------------------------------------------------ */
    /* Analytics                                                           */
    /* ------------------------------------------------------------------ */

    public function test_analytics_report_demand_gaps_and_automation(): void
    {
        $this->settings()->save( [ 'enabled' => true ] );
        $assistant = app( AssistantService::class );

        $first = $assistant->startConversation( ChatConversation::CHANNEL_WEB );
        $assistant->reply( $first, 'composite' );
        $assistant->reply( $first, 'Composite' );

        $second = $assistant->startConversation( ChatConversation::CHANNEL_WHATSAPP, '213555777666' );
        $assistant->reply( $second, 'zirconeXYZ' );

        $response = $this->actingAs( $this->admin(), 'sanctum' )
            ->getJson( '/api/hdental/assistant/analytics?from=' . now()->subDay()->toDateString() . '&to=' . now()->toDateString() )
            ->assertOk();

        $this->assertGreaterThanOrEqual( 2, $response->json( 'kpis.conversations' ) );
        $this->assertGreaterThanOrEqual( 1, $response->json( 'kpis.missed_searches' ) );

        $top = collect( $response->json( 'top_searches' ) )->first( fn( $item ) => strtolower( $item[ 'query' ] ) === 'composite' );
        $this->assertNotNull( $top );
        $this->assertGreaterThanOrEqual( 2, $top[ 'count' ] );

        $this->assertContains( 'zirconeXYZ', collect( $response->json( 'missed_searches' ) )->pluck( 'query' )->all() );
        $this->assertContains( 5, collect( $response->json( 'top_products' ) )->pluck( 'id' )->all() );
        $this->assertCount( 24, $response->json( 'hours' ) );
        $this->assertCount( 2, $response->json( 'daily' ) );
    }
}
