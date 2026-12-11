<?php

namespace Tests\Feature\HDental;

use App\Exceptions\NotAllowedException;
use App\Models\HDental\Brand;
use App\Models\HDental\WebListing;
use App\Models\Product;
use App\Models\ProductGallery;
use App\Models\Role;
use App\Models\User;
use App\Services\HDental\Assistant\AssistantSettings;
use App\Services\HDental\ProductAdminService;
use App\Services\HDental\WebCatalogService;
use App\Services\HDental\WebShopService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Online catalogue managed from the POS: publishing, photos, translations,
 * unpublishing, hiding the rest of the shop, errors and permissions.
 * The shop and Gemini APIs are faked.
 */
final class HDentalWebCatalogTest extends TestCase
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
        Auth::login( $this->admin() );
        ns()->option->set( 'hd_webshop_category_texts', '{}' );
    }

    private function admin(): User
    {
        return User::whereHas( 'roles', fn( $q ) => $q->where( 'namespace', Role::ADMIN ) )->orderBy( 'id' )->firstOrFail();
    }

    private function connect(): void
    {
        app( WebShopService::class )->saveSettings( [ 'enabled' => true, 'url' => self::SHOP, 'api_key' => self::SHOP_KEY, 'push_stock' => true ] );
    }

    private function catalog(): WebCatalogService
    {
        return app( WebCatalogService::class );
    }

    private function product(): Product
    {
        $product = Product::excludeVariations()->where( 'sku', 'HD-0105' )->firstOrFail();
        $product->hd_web_sku = null;
        $product->status = 'available';

        if ( ! $product->brand_id ) {
            $product->brand_id = Brand::query()->value( 'id' );
        }

        $product->save();

        return $product->fresh();
    }

    private function fakeShop( array $extra = [] ): void
    {
        Http::fake( array_merge( [
            self::SHOP . '/api/integration/uploads' => Http::response( [ 'key' => 'products/abc-123.png', 'url' => '/api/media/products/abc-123.png' ], 201 ),
            self::SHOP . '/api/integration/catalog' => Http::response( [ 'categories' => 1, 'brands' => 1, 'created' => 1, 'updated' => 0 ] ),
            self::SHOP . '/api/integration/catalog/hide-others' => Http::response( [ 'hidden' => 12 ] ),
            self::SHOP . '/api/integration/stock' => Http::response( [ 'updated' => 1, 'unknown' => [] ] ),
            self::SHOP . '/api/integration/orders*' => Http::response( [ 'data' => [], 'nextCursor' => '1970-01-01 00:00:00' ] ),
        ], $extra ) );
    }

    /**
     * @return array<int, Request>
     */
    private function catalogRequests(): array
    {
        return collect( Http::recorded() )->map( fn( $pair ) => $pair[ 0 ] )
            ->filter( fn( Request $request ) => $request->url() === self::SHOP . '/api/integration/catalog' )
            ->values()
            ->all();
    }

    public function test_publishing_sends_the_product_with_its_category_brand_and_prices(): void
    {
        $this->connect();
        $this->fakeShop();
        $product = $this->product();
        $this->catalog()->save( $product, [ 'published' => true, 'featured' => true, 'badge' => 'promo', 'compare_at_price' => 999999, 'name_ar' => 'كومبوزيت', 'short_fr' => 'Composite universel' ] );

        $summary = $this->catalog()->push();

        $this->assertSame( 1, $summary[ 'sent' ] );
        $this->assertSame( 0, $summary[ 'errors' ] );
        $request = $this->catalogRequests()[ 0 ];
        $item = $request[ 'products' ][ 0 ];
        $unitQuantity = $product->unit_quantities()->first();

        $this->assertTrue( $request->hasHeader( 'Authorization', 'Bearer ' . self::SHOP_KEY ) );
        $this->assertSame( 'HD-0105', $item[ 'sku' ] );
        $this->assertSame( $product->name, $item[ 'name' ][ 'fr' ] );
        $this->assertSame( 'كومبوزيت', $item[ 'name' ][ 'ar' ] );
        $this->assertArrayNotHasKey( 'en', $item[ 'name' ], 'A missing English name is left to the shop fallback.' );
        $this->assertSame( (int) round( (float) $unitQuantity->sale_price ), $item[ 'price' ] );
        $this->assertSame( 999999, $item[ 'compareAtPrice' ] );
        $this->assertSame( (int) floor( (float) $unitQuantity->quantity ), $item[ 'stock' ] );
        $this->assertSame( 'pos-cat-' . $product->category_id, $item[ 'categoryRef' ] );
        $this->assertSame( 'pos-brand-' . $product->brand_id, $item[ 'brandRef' ] );
        $this->assertSame( 'promo', $item[ 'badge' ] );
        $this->assertTrue( $item[ 'featured' ] );
        $this->assertTrue( $item[ 'active' ] );
        $this->assertSame( 'Composite universel', $item[ 'short' ][ 'fr' ] );
        $this->assertSame( 'pos-cat-' . $product->category_id, $request[ 'categories' ][ 0 ][ 'ref' ] );
        $this->assertSame( $product->category->name, $request[ 'categories' ][ 0 ][ 'name' ][ 'fr' ] );
        $this->assertSame( 'pos-brand-' . $product->brand_id, $request[ 'brands' ][ 0 ][ 'ref' ] );

        $this->assertSame( 'HD-0105', $product->fresh()->hd_web_sku, 'The product is now linked: orders and stock follow.' );
        $listing = WebListing::where( 'product_id', $product->id )->first();
        $this->assertNotNull( $listing->pushed_at );
        $this->assertSame( 'online', $this->catalog()->state( $listing ) );
    }

    public function test_only_changed_products_are_sent_again(): void
    {
        $this->connect();
        $this->fakeShop();
        $product = $this->product();
        $this->catalog()->save( $product, [ 'published' => true ] );
        $this->catalog()->push();

        $this->assertSame( 0, $this->catalog()->push()[ 'sent' ], 'Nothing changed: nothing is sent.' );

        $unitQuantity = $product->unit_quantities()->first();
        $unitQuantity->quantity = 1234;
        $unitQuantity->save();
        $this->assertSame( 0, $this->catalog()->push()[ 'sent' ], 'Stock alone goes through the minute stock push.' );

        $product->name = $product->name . ' (nouvelle formule)';
        $product->save();
        $listing = WebListing::where( 'product_id', $product->id )->first();
        $this->assertSame( 'pending', $this->catalog()->state( $listing ) );

        $this->assertSame( 1, $this->catalog()->push()[ 'sent' ] );
        $this->assertCount( 2, $this->catalogRequests() );
        $this->assertStringEndsWith( '(nouvelle formule)', $this->catalogRequests()[ 1 ][ 'products' ][ 0 ][ 'name' ][ 'fr' ] );
    }

    public function test_photos_are_uploaded_once_and_sent_as_shop_keys(): void
    {
        Storage::fake( 'public' );
        Storage::disk( 'public' )->put( '2026/12/composite.png', base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==' ) );
        $this->connect();
        $this->fakeShop();
        $product = $this->product();
        ProductGallery::where( 'product_id', $product->id )->delete();
        $gallery = new ProductGallery;
        $gallery->product_id = $product->id;
        $gallery->url = 'http://localhost:8900/storage/2026/12/composite.png';
        $gallery->featured = true;
        $gallery->order = 0;
        $gallery->author_id = $this->admin()->id;
        $gallery->save();
        $this->catalog()->save( $product, [ 'published' => true ] );

        $summary = $this->catalog()->push();

        $this->assertSame( 1, $summary[ 'images' ] );
        Http::assertSent( fn( Request $request ) => $request->url() === self::SHOP . '/api/integration/uploads'
            && $request->hasHeader( 'Content-Type', 'image/png' )
            && str_starts_with( $request->body(), "\x89PNG" ) );
        $this->assertSame( [ 'products/abc-123.png' ], $this->catalogRequests()[ 0 ][ 'products' ][ 0 ][ 'images' ] );

        $this->catalog()->push( true );
        $uploads = collect( Http::recorded() )->filter( fn( $pair ) => $pair[ 0 ]->url() === self::SHOP . '/api/integration/uploads' );
        $this->assertCount( 1, $uploads, 'An image already on the shop is not uploaded again.' );
        $this->assertSame( [ 'products/abc-123.png' ], $this->catalogRequests()[ 1 ][ 'products' ][ 0 ][ 'images' ] );
    }

    public function test_unpublishing_hides_the_product_online_and_in_the_stock_push(): void
    {
        $this->connect();
        $this->fakeShop();
        $product = $this->product();
        $this->catalog()->save( $product, [ 'published' => true ] );
        $this->catalog()->push();

        $this->catalog()->setPublished( [ $product->id ], false );
        $this->assertSame( 1, $this->catalog()->push()[ 'sent' ] );
        $this->assertFalse( $this->catalogRequests()[ 1 ][ 'products' ][ 0 ][ 'active' ] );
        $this->assertSame( 'off', $this->catalog()->state( WebListing::where( 'product_id', $product->id )->first() ) );

        app( WebShopService::class )->pushStock( true );
        Http::assertSent( function ( Request $request ) {
            $item = $request->url() === self::SHOP . '/api/integration/stock' ? collect( $request[ 'items' ] )->firstWhere( 'sku', 'HD-0105' ) : null;

            return $item !== null && $item[ 'active' ] === false;
        } );
    }

    public function test_never_published_products_are_not_sent(): void
    {
        $this->connect();
        $this->fakeShop();
        $this->catalog()->save( $this->product(), [ 'published' => false, 'name_ar' => 'منتج' ] );

        $this->assertSame( 0, $this->catalog()->push()[ 'sent' ] );
        $this->assertCount( 0, $this->catalogRequests() );
    }

    public function test_the_minute_sync_also_publishes_the_catalogue(): void
    {
        $this->connect();
        $this->fakeShop();
        $this->catalog()->save( $this->product(), [ 'published' => true ] );

        $summary = app( WebShopService::class )->sync();

        $this->assertSame( 1, $summary[ 'catalog' ][ 'sent' ] );
        $this->assertCount( 1, $this->catalogRequests() );
    }

    public function test_hide_others_keeps_only_the_products_published_by_the_pos(): void
    {
        $this->connect();
        $this->fakeShop();

        try {
            $this->catalog()->hideOthers();
            $this->fail( 'Hiding everything must be refused while nothing is published.' );
        } catch ( NotAllowedException $exception ) {
            $this->assertStringContainsString( 'Publiez au moins un produit', $exception->getMessage() );
        }

        $product = $this->product();
        $this->catalog()->save( $product, [ 'published' => true ] );

        $this->assertSame( 12, $this->catalog()->hideOthers()[ 'hidden' ] );
        Http::assertSent( fn( Request $request ) => $request->url() === self::SHOP . '/api/integration/catalog/hide-others'
            && $request[ 'keepSkus' ] === [ 'HD-0105' ]
            && $request[ 'hideEmptyCategories' ] === true );
    }

    public function test_a_refused_send_is_recorded_and_retried_later(): void
    {
        $this->connect();
        $this->fakeShop( [ self::SHOP . '/api/integration/catalog' => Http::sequence()
            ->push( [ 'code' => 'VALIDATION_ERROR', 'message' => 'products.0.price: Expected number' ], 400 )
            ->push( [ 'categories' => 1, 'brands' => 0, 'created' => 1, 'updated' => 0 ] ) ] );
        $product = $this->product();
        $this->catalog()->save( $product, [ 'published' => true ] );

        $first = $this->catalog()->push();

        $this->assertSame( 1, $first[ 'errors' ] );
        $listing = WebListing::where( 'product_id', $product->id )->first();
        $this->assertStringContainsString( 'products.0.price', $listing->push_error );
        $this->assertSame( 'error', $this->catalog()->state( $listing ) );
        $this->assertStringContainsString( 'products.0.price', ns()->option->get( 'hd_webshop_last_catalog_error' ) );

        $second = $this->catalog()->push();

        $this->assertSame( 1, $second[ 'sent' ] );
        $this->assertNull( $listing->fresh()->push_error );
        $this->assertSame( '', ns()->option->get( 'hd_webshop_last_catalog_error' ) );
    }

    public function test_product_editor_saves_the_online_section_and_publishes_it(): void
    {
        $this->connect();
        $this->fakeShop();
        $product = $this->product();
        $data = app( ProductAdminService::class )->show( $product );
        $this->assertSame( 'off', $data[ 'web' ][ 'state' ] );

        $payload = array_merge( $data, [
            'units' => collect( $data[ 'units' ] )->map( fn( $unit ) => [ 'unit_id' => $unit[ 'unit_id' ], 'wholesale_price' => $unit[ 'wholesale_price' ], 'retail_price' => 5200, 'cost' => $unit[ 'cost' ], 'low_quantity' => $unit[ 'low_quantity' ] ] )->toArray(),
            'web' => [ 'published' => true, 'name_en' => 'Universal composite', 'badge' => 'new', 'description_ar' => 'وصف' ],
        ] );

        $this->putJson( '/api/hdental/products/' . $product->id, $payload )->assertOk();

        $listing = WebListing::where( 'product_id', $product->id )->firstOrFail();
        $this->assertTrue( $listing->published );
        $this->assertSame( 'Universal composite', $listing->name_en );
        $this->assertSame( 'new', $listing->badge );
        $this->assertCount( 1, $this->catalogRequests(), 'Saving a published product sends it right away.' );
        $this->assertSame( 'Universal composite', $this->catalogRequests()[ 0 ][ 'products' ][ 0 ][ 'name' ][ 'en' ] );
        $this->assertSame( 5200, $this->catalogRequests()[ 0 ][ 'products' ][ 0 ][ 'price' ], 'The shop receives the retail price.' );
        $this->assertTrue( $listing->retail_confirmed );

        $shown = $this->getJson( '/api/hdental/products/' . $product->id )->assertOk()->json( 'web' );
        $this->assertTrue( $shown[ 'published' ] );
        $this->assertSame( 'online', $shown[ 'state' ] );
        $this->assertSame( self::SHOP . '/ref/HD-0105', $shown[ 'url' ] );
    }

    public function test_catalogue_api_lists_publishes_and_requires_the_shop_permission(): void
    {
        $this->connect();
        $this->fakeShop();
        $product = $this->product();

        $index = $this->getJson( '/api/hdental/webshop/catalog' )->assertOk();
        $row = collect( $index->json( 'rows' ) )->firstWhere( 'id', $product->id );
        $this->assertSame( 'off', $row[ 'state' ] );
        $this->assertTrue( $index->json( 'connected' ) );
        $this->assertNotEmpty( $index->json( 'categories' ) );

        $this->assertTrue( $row[ 'needs_retail' ], 'A product whose online price equals the counter price asks for its retail price.' );

        $this->postJson( '/api/hdental/webshop/catalog/publish', [ 'ids' => [ $product->id ], 'published' => true ] )
            ->assertStatus( 403 )
            ->assertJsonPath( 'message', 'Indiquez le prix de détail (prix en ligne) de : ' . $product->name . '.' );

        $this->postJson( '/api/hdental/webshop/catalog/publish', [ 'ids' => [ $product->id ], 'published' => true, 'prices' => [ $product->id => 5200 ] ] )
            ->assertOk()
            ->assertJsonPath( 'data.count', 1 )
            ->assertJsonPath( 'data.sync.sent', 1 );

        $row = collect( $this->getJson( '/api/hdental/webshop/catalog' )->json( 'rows' ) )->firstWhere( 'id', $product->id );
        $this->assertTrue( $row[ 'published' ] );
        $this->assertSame( 'online', $row[ 'state' ] );

        $this->postJson( '/api/hdental/webshop/catalog/push' )->assertOk()->assertJsonPath( 'data.sent', 1 );
        $this->postJson( '/api/hdental/webshop/catalog/hide-others' )->assertOk()->assertJsonPath( 'data.hidden', 12 );

        $cashier = User::whereHas( 'roles', fn( $q ) => $q->where( 'namespace', Role::STORECASHIER ) )->first();

        if ( $cashier ) {
            Auth::login( $cashier );
            $this->actingAs( $cashier );
            $this->assertContains( $this->postJson( '/api/hdental/webshop/catalog/publish', [ 'ids' => [ $product->id ], 'published' => false ] )->status(), [ 302, 403 ] );
        }
    }

    public function test_category_names_in_arabic_and_english_are_sent_with_the_category(): void
    {
        $this->connect();
        $this->fakeShop();
        $product = $this->product();
        $this->catalog()->save( $product, [ 'published' => true ] );
        $this->catalog()->push();

        $this->postJson( '/api/hdental/webshop/catalog/categories', [ 'categories' => [ [ 'id' => $product->category_id, 'ar' => 'مواد الترميم', 'en' => 'Restoration' ] ] ] )
            ->assertOk()
            ->assertJsonPath( 'data.sync.sent', 1 );

        $category = collect( $this->catalogRequests()[ 1 ][ 'categories' ] )->firstWhere( 'ref', 'pos-cat-' . $product->category_id );
        $this->assertSame( 'مواد الترميم', $category[ 'name' ][ 'ar' ] );
        $this->assertSame( 'Restoration', $category[ 'name' ][ 'en' ] );
    }

    public function test_gemini_translates_the_product_texts(): void
    {
        $product = $this->product();
        app( AssistantSettings::class )->save( [ 'api_key' => 'AIza-test-key-0123456789abcdef', 'model' => 'gemini-flash-lite-latest' ] );
        Http::fake( [
            'generativelanguage.googleapis.com/*' => Http::response( [
                'candidates' => [ [ 'content' => [ 'role' => 'model', 'parts' => [ [ 'text' => "```json\n" . json_encode( [ 'name_ar' => 'كومبوزيت فيلتك', 'name_en' => 'Filtek composite', 'short_ar' => '', 'short_en' => '', 'description_ar' => 'وصف', 'description_en' => 'Description' ] ) . "\n```" ] ] ], 'finishReason' => 'STOP' ] ],
            ] ),
        ] );

        $response = $this->postJson( '/api/hdental/webshop/catalog/' . $product->id . '/translate', [ 'name' => 'Composite Filtek', 'description' => 'Composite nanochargé' ] )->assertOk();

        $this->assertSame( 'كومبوزيت فيلتك', $response->json( 'data.texts.name_ar' ) );
        $this->assertSame( 'Filtek composite', $response->json( 'data.texts.name_en' ) );
        $this->assertNull( WebListing::where( 'product_id', $product->id )->value( 'name_ar' ), 'Translations are only proposed: the user saves them.' );
        Http::assertSent( fn( Request $request ) => str_contains( $request->url(), 'generateContent' )
            && str_contains( $request[ 'contents' ][ 0 ][ 'parts' ][ 0 ][ 'text' ], 'Composite Filtek' ) );
    }

    public function test_translation_without_a_gemini_key_explains_what_to_do(): void
    {
        app( AssistantSettings::class )->save( [ 'clear_api_key' => true ] );

        $this->postJson( '/api/hdental/webshop/catalog/translate', [ 'name' => 'Composite' ] )
            ->assertStatus( 403 )
            ->assertJsonFragment( [ 'message' => 'Ajoutez une clé Gemini dans Assistant IA › Réglages pour traduire automatiquement.' ] );
    }
}
