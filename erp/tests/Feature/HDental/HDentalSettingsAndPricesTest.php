<?php

namespace Tests\Feature\HDental;

use App\Exceptions\NotAllowedException;
use App\Models\Customer;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductUnitQuantity;
use App\Models\Role;
use App\Models\User;
use App\Services\HDental\AccessSettingsService;
use App\Services\HDental\CatalogService;
use App\Services\HDental\CompanyService;
use App\Services\HDental\InvoiceService;
use App\Services\HDental\RolePermissionService;
use App\Services\HDental\WebShopService;
use App\Services\TaxService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Roles & permissions grid, counter (wholesale) and online (retail) prices, shop settings sent from the POS,
 * removal of the demo catalogue and the legal mentions of the documents.
 */
final class HDentalSettingsAndPricesTest extends TestCase
{
    use DatabaseTransactions;

    private const SHOP = 'https://shop.test';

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

    private function connect(): void
    {
        app( WebShopService::class )->saveSettings( [ 'enabled' => true, 'url' => self::SHOP, 'api_key' => 'test-integration-key-0123456789abcdef', 'push_stock' => true ] );
    }

    /**
     * Counter price 3000, online price 3600 for HD-0116.
     */
    private function twoPrices(): ProductUnitQuantity
    {
        $product = Product::where( 'sku', 'HD-0116' )->firstOrFail();
        $unitQuantity = ProductUnitQuantity::where( 'product_id', $product->id )->orderBy( 'id' )->firstOrFail();
        $unitQuantity->wholesale_price_edit = 3000;
        $unitQuantity->sale_price_edit = 3600;
        app( TaxService::class )->computeTax( $unitQuantity, $product->tax_group_id, $product->tax_type );

        return $unitQuantity->fresh();
    }

    public function test_the_permission_grid_covers_every_permission_in_french_groups(): void
    {
        $groups = app( RolePermissionService::class )->matrix();
        $labels = collect( $groups )->pluck( 'label' );

        $this->assertTrue( $labels->contains( 'Documents commerciaux' ) && $labels->contains( 'Ventes & caisse' ) && $labels->contains( 'Administration' ) );

        $inGrid = collect( $groups )->flatMap( fn( $group ) => collect( $group[ 'rows' ] )->flatMap( fn( $row ) => [ ...array_values( (array) $row[ 'standard' ] ), ...collect( $row[ 'others' ] )->pluck( 'namespace' ) ] ) );
        $this->assertEqualsCanonicalizing( Permission::pluck( 'namespace' )->toArray(), $inGrid->toArray(), 'Every permission has exactly one cell in the grid.' );

        $invoices = collect( $groups )->firstWhere( 'label', 'Documents commerciaux' )[ 'rows' ];
        $row = collect( $invoices )->firstWhere( 'resource', 'invoices' );
        $this->assertSame( 'Factures', $row[ 'label' ] );
        $this->assertSame( 'hdental.update.invoices', ( (array) $row[ 'standard' ] )[ 'update' ] );
    }

    public function test_a_role_gets_exactly_the_ticked_rights_and_users_get_them_right_away(): void
    {
        $service = app( RolePermissionService::class );
        $role = $service->create( 'Magasinier test', 'Stock uniquement', [ 'hdental.read.stock', 'nexopos.read.products' ] );
        $this->assertStringStartsWith( 'hdental.role.', $role->namespace );
        $this->assertEqualsCanonicalizing( [ 'hdental.read.stock', 'nexopos.read.products' ], $role->permissions()->pluck( 'namespace' )->toArray() );

        $user = User::where( 'id', '<>', $this->admin()->id )->first() ?? $this->admin();
        Cache::put( 'ns-all-permissions-' . $user->id, collect( [ 'stale' ] ), 3600 );
        DB::table( 'nexopos_users_roles_relations' )->insert( [ 'user_id' => $user->id, 'role_id' => $role->id ] );

        $result = $service->sync( $role, [ 'hdental.read.stock', 'hdental.read.invoices', 'hdental.update.invoices' ] );

        $this->assertSame( [ 'added' => 2, 'removed' => 1 ], $result );
        $this->assertEqualsCanonicalizing( [ 'hdental.read.stock', 'hdental.read.invoices', 'hdental.update.invoices' ], $role->permissions()->pluck( 'namespace' )->toArray() );
        $this->assertFalse( Cache::has( 'ns-all-permissions-' . $user->id ), 'The users of the role get the new rights immediately.' );

        try {
            $service->delete( $role );
            $this->fail( 'A role still given to a user cannot be deleted.' );
        } catch ( NotAllowedException $exception ) {
            $this->assertStringContainsString( 'utilisateurs', $exception->getMessage() );
        }

        DB::table( 'nexopos_users_roles_relations' )->where( 'role_id', $role->id )->delete();
        $service->delete( $role );
        $this->assertNull( Role::find( $role->id ) );
    }

    public function test_the_administrator_role_always_keeps_every_right(): void
    {
        $this->expectException( NotAllowedException::class );

        app( RolePermissionService::class )->sync( Role::namespace( Role::ADMIN ), [ 'read.dashboard' ] );
    }

    public function test_roles_api_requires_the_roles_permissions(): void
    {
        $this->actingAs( $this->admin() )->getJson( '/api/hdental/roles' )
            ->assertOk()
            ->assertJsonPath( 'can.update', true )
            ->assertJsonStructure( [ 'roles' => [ [ 'id', 'name', 'users', 'permissions', 'full_access' ] ], 'groups' => [ [ 'label', 'rows' ] ] ] );

        $seller = User::whereHas( 'roles', fn( $q ) => $q->where( 'namespace', Role::STORECASHIER ) )->first();

        if ( $seller ) {
            $this->actingAs( $seller )->putJson( '/api/hdental/roles/' . Role::namespace( Role::STORECASHIER )->id . '/permissions', [ 'permissions' => [] ] )->assertForbidden();
        }

        $cashier = Role::namespace( Role::STORECASHIER );
        $before = $cashier->permissions()->pluck( 'namespace' )->toArray();

        $this->actingAs( $this->admin() )
            ->putJson( '/api/hdental/roles/' . $cashier->id . '/permissions', [ 'permissions' => [ ...$before, 'hdental.update.invoices' ] ] )
            ->assertOk()
            ->assertJsonPath( 'data.added', 1 );
    }

    public function test_the_counter_sells_at_the_wholesale_price_and_the_shop_shows_the_retail_price(): void
    {
        $unitQuantity = $this->twoPrices();
        $catalog = app( CatalogService::class );

        $this->assertEqualsWithDelta( 3000.0, $catalog->counterPrice( $unitQuantity ), 0.001 );
        $this->assertEqualsWithDelta( 3600.0, $catalog->retailPrice( $unitQuantity ), 0.001 );

        $entry = collect( $catalog->describe( Product::find( $unitQuantity->product_id ) ) )->firstWhere( 'unit_quantity_id', $unitQuantity->id );
        $this->assertEqualsWithDelta( 3000.0, $entry[ 'sale_price' ], 0.001, 'Pickers and the POS use the counter price.' );
        $this->assertEqualsWithDelta( 3600.0, $entry[ 'retail_price' ], 0.001 );

        $line = $catalog->resolveLine( [ 'product_id' => $unitQuantity->product_id, 'unit_quantity_id' => $unitQuantity->id, 'quantity' => 2 ] );
        $this->assertEqualsWithDelta( 3000.0, $line[ 'unit_price' ], 0.001, 'A document line without a price takes the counter price.' );

        $customer = Customer::where( 'email', 'not like', 'comptoir@%' )->orderBy( 'id' )->firstOrFail();
        $invoice = app( InvoiceService::class )->create( [ 'customer_id' => $customer->id, 'items' => [ [ 'product_id' => $unitQuantity->product_id, 'unit_quantity_id' => $unitQuantity->id, 'quantity' => 2 ] ] ] );
        $this->assertEqualsWithDelta( 6000.0, (float) $invoice->order->total, 0.001 );

        $payload = app( \App\Services\HDental\WebCatalogService::class )->payload( Product::find( $unitQuantity->product_id ), app( \App\Services\HDental\WebCatalogService::class )->listing( Product::find( $unitQuantity->product_id ) ) );
        $this->assertSame( 3600, $payload[ 'price' ], 'The shop receives the retail price.' );
    }

    public function test_shop_settings_are_sent_from_the_pos(): void
    {
        $this->connect();
        Http::fake( [ self::SHOP . '/api/integration/shop-settings' => Http::response( [ 'show_prices' => false ] ) ] );
        app( CompanyService::class )->save( [ 'hd_company_phone' => '021 00 11 22', 'hd_company_email' => 'contact@hdental.test', 'hd_company_address' => '12 rue Didouche', 'hd_company_city' => 'Alger' ] );

        $this->actingAs( $this->admin() )->postJson( '/api/hdental/webshop/settings', [
            'enabled' => true,
            'url' => self::SHOP,
            'show_prices' => false,
            'facebook_url' => 'https://facebook.com/hdental',
        ] )->assertOk()->assertJsonPath( 'data.show_prices', false );

        $sent = collect( Http::recorded() )->map( fn( $pair ) => $pair[ 0 ] )->first( fn( Request $request ) => $request->url() === self::SHOP . '/api/integration/shop-settings' );
        $this->assertNotNull( $sent );
        $this->assertFalse( $sent[ 'show_prices' ] );
        $this->assertSame( '021 00 11 22', $sent[ 'contact_phone' ] );
        $this->assertSame( '12 rue Didouche, Alger', $sent[ 'contact_address' ] );
        $this->assertSame( 'https://facebook.com/hdental', $sent[ 'facebook_url' ] );
        $this->assertSame( '', $sent[ 'instagram_url' ], 'An empty social link hides its icon on the site.' );

        $this->assertFalse( app( WebShopService::class )->pushShopSettings(), 'Unchanged settings are not sent again.' );

        $this->actingAs( $this->admin() )->postJson( '/api/hdental/webshop/settings', [ 'url' => self::SHOP, 'facebook_url' => 'javascript:alert(1)' ] )->assertStatus( 422 );
    }

    public function test_the_demo_catalogue_is_removed_for_good_from_the_pos(): void
    {
        $this->connect();
        Http::fake( [
            self::SHOP . '/api/integration/catalog' => Http::response( [ 'created' => 0, 'updated' => 0 ] ),
            self::SHOP . '/api/integration/catalog/purge-others' => Http::response( [ 'products' => 33, 'categories' => 9, 'brands' => 12, 'images' => 40 ] ),
        ] );

        $this->actingAs( $this->admin() )->postJson( '/api/hdental/webshop/catalog/purge-others' )
            ->assertOk()
            ->assertJsonPath( 'data.products', 33 )
            ->assertJsonPath( 'data.brands', 12 );

        $sent = collect( Http::recorded() )->map( fn( $pair ) => $pair[ 0 ] )->first( fn( Request $request ) => str_ends_with( $request->url(), '/purge-others' ) );
        $this->assertIsArray( $sent[ 'keepSkus' ] );
    }

    public function test_the_session_setting_decides_how_long_users_stay_signed_in(): void
    {
        $access = app( AccessSettingsService::class );

        $this->actingAs( $this->admin() )->postJson( '/api/hdental/access/session', [ 'mode' => 'stay' ] )->assertOk()->assertJsonPath( 'data.mode', 'stay' );
        $this->assertSame( [ 'session.lifetime' => AccessSettingsService::STAY_MINUTES, 'session.expire_on_close' => false ], $access->sessionConfig() );

        $this->actingAs( $this->admin() )->postJson( '/api/hdental/access/session', [ 'mode' => 'inactivity', 'minutes' => 45 ] )->assertOk();
        $this->assertSame( [ 'session.lifetime' => 45, 'session.expire_on_close' => false ], $access->sessionConfig() );

        $this->actingAs( $this->admin() )->postJson( '/api/hdental/access/session', [ 'mode' => 'close', 'minutes' => 30 ] )->assertOk();
        $this->assertSame( [ 'session.lifetime' => 30, 'session.expire_on_close' => true ], $access->sessionConfig() );

        config( [ 'session.lifetime' => 120, 'session.expire_on_close' => false ] );
        ( new \App\Http\Middleware\ApplySessionPreferencesMiddleware )->handle( \Illuminate\Http\Request::create( '/sign-in' ), fn() => response( 'ok' ) );
        $this->assertSame( 30, config( 'session.lifetime' ), 'Every request applies the setting before the session starts.' );
        $this->assertTrue( config( 'session.expire_on_close' ) );

        $this->actingAs( $this->admin() )->postJson( '/api/hdental/access/session', [ 'mode' => 'never' ] )->assertStatus( 422 );
        $this->actingAs( $this->admin() )->postJson( '/api/hdental/access/session', [ 'mode' => 'inactivity', 'minutes' => 2 ] )->assertStatus( 422 );
    }

    public function test_the_network_tab_shows_the_addresses_and_the_firewall_state_of_the_windows_app(): void
    {
        $file = tempnam( sys_get_temp_dir(), 'hd-network' );
        file_put_contents( $file, json_encode( [
            'hostname' => 'PC-CAISSE',
            'port' => 8900,
            'addresses' => [ 'http://PC-CAISSE:8900', 'http://192.168.1.20:8900' ],
            'firewall' => 'missing',
            'checked_at' => '2026-12-11T10:00:00.000Z',
        ] ) );
        config( [ 'hdental.desktop' => true, 'hdental.http_port' => 8900, 'hdental.network_state_file' => $file ] );

        try {
            $this->actingAs( $this->admin() )->getJson( '/api/hdental/access' )
                ->assertOk()
                ->assertJsonPath( 'desktop', true )
                ->assertJsonPath( 'hostname', 'PC-CAISSE' )
                ->assertJsonPath( 'addresses.1', 'http://192.168.1.20:8900' )
                ->assertJsonPath( 'firewall', 'missing' )
                ->assertJsonPath( 'port', 8900 );
        } finally {
            unlink( $file );
        }

        config( [ 'hdental.desktop' => false, 'hdental.network_state_file' => sys_get_temp_dir() . '/missing-network.json' ] );
        $this->actingAs( $this->admin() )->getJson( '/api/hdental/access' )->assertOk()->assertJsonPath( 'desktop', false )->assertJsonPath( 'opened_locally', true );

        $seller = User::whereHas( 'roles', fn( $q ) => $q->where( 'namespace', Role::STORECASHIER ) )->first();

        if ( $seller ) {
            $this->actingAs( $seller )->getJson( '/api/hdental/access' )->assertForbidden();
        }
    }

    public function test_documents_print_the_legal_mentions(): void
    {
        app( CompanyService::class )->save( [
            'hd_company_legal_form' => 'SARL',
            'hd_company_capital' => '1 000 000 DA',
            'hd_company_nif' => '000016001234567',
            'hd_company_nis' => '000116010012345',
            'hd_company_agrement' => 'AGR-2026-17',
            'hd_company_ccp' => '0012345 67',
            'hd_company_rib' => '00799999000123456789',
        ] );

        $identity = app( CompanyService::class )->identity();
        $this->assertSame( 'SARL', $identity[ 'legal_form' ] );
        $this->assertSame( 'AGR-2026-17', $identity[ 'agrement' ] );

        $html = view( 'pages.dashboard.hdental.pdf.layout', [
            'company' => $identity,
            'logo' => null,
            'documentTitle' => 'FACTURE',
            'documentNumber' => 'FAC-TEST',
            'money' => fn( $value ) => (string) $value,
            'quantity' => fn( $value ) => (string) $value,
            'frDate' => fn( $value ) => (string) $value,
        ] )->render();

        $this->assertStringContainsString( 'SARL au capital de 1 000 000 DA', $html );
        $this->assertStringContainsString( '<span>NIF</span> 000016001234567', $html );
        $this->assertStringContainsString( '<span>NIS</span> 000116010012345', $html );
        $this->assertStringContainsString( '<span>RC</span> ' . CompanyService::PLACEHOLDER_RC, $html, 'Identifiers not typed yet print their format.' );
        $this->assertStringContainsString( 'Agrément : AGR-2026-17', $html );
        $this->assertStringContainsString( 'CCP : 0012345 67', $html );
        $this->assertStringContainsString( 'RIB : 00799999000123456789', $html, 'A 20-digit RIB keeps all its digits.' );
    }
}
