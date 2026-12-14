<?php

namespace Tests\Feature\HDental;

use App\Exceptions\NotAllowedException;
use App\Models\Customer;
use App\Models\HDental\CustomerProfile;
use App\Models\HDental\VirtualDocument;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductUnitQuantity;
use App\Models\Provider;
use App\Models\Role;
use App\Models\User;
use App\Services\HDental\FactoryResetService;
use App\Services\HDental\ImportService;
use App\Services\HDental\VirtualDocumentService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing;
use Tests\TestCase;

/**
 * Excel import, actions on several products, factory reset and the virtual edition.
 */
final class HDentalToolsTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        if ( DB::connection()->getDatabaseName() !== 'nexopos_testing' ) {
            $this->markTestSkipped( 'These tests only run against the nexopos_testing database.' );
        }

        $this->admin = User::whereHas( 'roles', fn( $q ) => $q->where( 'namespace', Role::ADMIN ) )->orderBy( 'id' )->firstOrFail();
        Auth::login( $this->admin );
    }

    /**
     * @param array<int, array<int, string|float|int>> $rows first row = headers
     */
    private function xlsx( array $rows, bool $withPicture = false ): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle( 'Données' );
        $sheet->fromArray( $rows, null, 'A1', true );

        if ( $withPicture ) {
            $image = imagecreatetruecolor( 40, 40 );
            imagefill( $image, 0, 0, imagecolorallocate( $image, 15, 95, 253 ) );
            $drawing = new MemoryDrawing;
            $drawing->setImageResource( $image );
            $drawing->setRenderingFunction( MemoryDrawing::RENDERING_PNG );
            $drawing->setMimeType( MemoryDrawing::MIMETYPE_PNG );
            $drawing->setCoordinates( 'P2' );
            $drawing->setWorksheet( $sheet );
        }

        $path = tempnam( sys_get_temp_dir(), 'hd' ) . '.xlsx';
        IOFactory::createWriter( $spreadsheet, 'Xlsx' )->save( $path );

        return new UploadedFile( $path, 'produits.xlsx', null, null, true );
    }

    public function test_the_template_lists_the_columns_and_a_help_sheet(): void
    {
        $file = app( ImportService::class )->template( 'products' );
        $spreadsheet = IOFactory::load( $file );

        $this->assertSame( 'Désignation *', $spreadsheet->getSheetByName( 'Données' )->getCell( 'A1' )->getValue() );
        $this->assertNotNull( $spreadsheet->getSheetByName( 'Aide' ) );

        $this->actingAs( $this->admin )->get( '/api/hdental/import/customers/template' )->assertOk();
    }

    public function test_products_are_checked_before_anything_is_written(): void
    {
        $existing = Product::where( 'sku', 'HD-0111' )->firstOrFail();
        $count = Product::count();
        $headers = [ 'Désignation *', 'Référence', 'Code-barres', 'Catégorie *', 'Marque', 'Unité', 'Prix de gros *', 'Prix de détail', 'Prix d\'achat', 'Stock initial', 'Seuil d\'alerte', 'Gérer le stock', 'Péremption', 'Actif', 'Description', 'Photo' ];

        $bad = app( ImportService::class )->analyze( 'products', $this->xlsx( [
            $headers,
            [ 'Gants test import', 'IMP-001', '', 'Catégorie import test', 'Marque import test', '', '2 800,50', '3200', '2100', '25', '5', 'Oui', 'Non', 'Oui', 'Gants', '' ],
            [ '', 'IMP-002', '', 'Hygiène', '', '', 'abc', '', '', '', '', 'peut-être', '', '', '', 'introuvable.jpg' ],
        ], true ) );

        $this->assertFalse( $bad[ 'can_import' ] );
        $this->assertSame( 1, $bad[ 'counts' ][ 'errors' ] );
        $this->assertTrue( $bad[ 'rows' ][ 0 ][ 'has_image' ], 'The picture placed on row 2 belongs to that product.' );
        $this->assertNotEmpty( $bad[ 'rows' ][ 0 ][ 'warnings' ], 'New category and brand are announced.' );
        $this->assertGreaterThanOrEqual( 4, count( $bad[ 'rows' ][ 1 ][ 'errors' ] ) );

        try {
            app( ImportService::class )->import( $bad[ 'token' ] );
            $this->fail( 'A file with errors must not be imported.' );
        } catch ( NotAllowedException ) {
            $this->assertSame( $count, Product::count(), 'Nothing written.' );
        }

        $good = app( ImportService::class )->analyze( 'products', $this->xlsx( [
            $headers,
            [ 'Gants test import', 'IMP-001', '', 'Catégorie import test', 'Marque import test', '', '2 800,50', '3200', '2100', '25', '5', 'Oui', 'Non', 'Oui', 'Gants', '' ],
            [ 'Nom mis à jour par import', 'HD-0111', '', $existing->category->name ?? 'Hygiène', '', '', '1500', '', '', '', '', '', '', '', '', '' ],
        ], true ) );

        $this->assertTrue( $good[ 'can_import' ], json_encode( $good[ 'rows' ] ) );
        $this->assertSame( 1, $good[ 'counts' ][ 'create' ] );
        $this->assertSame( 1, $good[ 'counts' ][ 'update' ] );

        $result = app( ImportService::class )->import( $good[ 'token' ] );
        $this->assertSame( [ 1, 1 ], [ $result[ 'created' ], $result[ 'updated' ] ] );

        $product = Product::with( 'galleries' )->where( 'sku', 'IMP-001' )->firstOrFail();
        $unit = ProductUnitQuantity::where( 'product_id', $product->id )->firstOrFail();
        $this->assertSame( 'Catégorie import test', $product->category->name );
        $this->assertEqualsWithDelta( 2800.5, (float) $unit->wholesale_price_edit ?: (float) $unit->sale_price, 0.01 );
        $this->assertEqualsWithDelta( 25.0, (float) $unit->quantity, 0.001, 'Opening stock of a new product.' );
        $this->assertCount( 1, $product->galleries, 'The picture of the row becomes the product photo.' );
        $this->assertSame( 'Nom mis à jour par import', $existing->fresh()->name );
    }

    public function test_customers_categories_and_providers_can_be_imported(): void
    {
        $customers = app( ImportService::class )->analyze( 'customers', $this->xlsx( [
            [ 'Nom', 'Prénom', 'Société', 'Téléphone', 'E-mail', 'Ville', 'NIF', 'Délai de paiement (jours)' ],
            [ 'Cabinet Import', 'Amel', 'SARL Sourire', '0555123987', 'import.client@test.dz', 'Oran', '000016000000001', '45' ],
        ] ) );
        $this->assertTrue( $customers[ 'can_import' ] );
        app( ImportService::class )->import( $customers[ 'token' ] );
        $customer = Customer::where( 'email', 'import.client@test.dz' )->firstOrFail();
        $this->assertSame( '000016000000001', CustomerProfile::where( 'customer_id', $customer->id )->value( 'nif' ) );

        $categories = app( ImportService::class )->analyze( 'categories', $this->xlsx( [
            [ 'Nom', 'Catégorie parente', 'Visible à la caisse' ],
            [ 'Sous-catégorie import', 'Parent import', 'Non' ],
            [ 'Parent import', '', 'Oui' ],
        ] ) );
        $this->assertTrue( $categories[ 'can_import' ], 'A parent may come later in the file.' );
        app( ImportService::class )->import( $categories[ 'token' ] );
        $child = ProductCategory::where( 'name', 'Sous-catégorie import' )->firstOrFail();
        $this->assertSame( 'Parent import', ProductCategory::find( $child->parent_id )->name );
        $this->assertFalse( (bool) $child->displays_on_pos );

        $providers = app( ImportService::class )->analyze( 'providers', $this->xlsx( [
            [ 'Nom', 'Contact', 'Téléphone' ],
            [ 'Fournisseur import', 'M. Test', '021000000' ],
        ] ) );
        app( ImportService::class )->import( $providers[ 'token' ] );
        $this->assertTrue( Provider::where( 'first_name', 'Fournisseur import' )->exists() );
    }

    public function test_several_products_at_once(): void
    {
        $ids = Product::whereIn( 'sku', [ 'HD-0101', 'HD-0102' ] )->pluck( 'id' )->toArray();
        $category = ProductCategory::orderBy( 'id' )->firstOrFail();

        $this->actingAs( $this->admin )->postJson( '/api/hdental/products/bulk', [ 'ids' => $ids, 'action' => 'deactivate' ] )->assertOk();
        $this->assertSame( 2, Product::whereIn( 'id', $ids )->where( 'status', 'unavailable' )->count() );

        $this->actingAs( $this->admin )->postJson( '/api/hdental/products/bulk', [ 'ids' => $ids, 'action' => 'category', 'category_id' => $category->id ] )->assertOk();
        $this->assertSame( 2, Product::whereIn( 'id', $ids )->where( 'category_id', $category->id )->count() );

        $response = $this->actingAs( $this->admin )->postJson( '/api/hdental/products/bulk', [ 'ids' => $ids, 'action' => 'delete' ] )->assertOk();
        $this->assertSame( 2, $response->json( 'data.deleted' ) + $response->json( 'data.archived' ) );
    }

    public function test_factory_reset_deletes_the_chosen_data_and_keeps_users_and_settings(): void
    {
        ns()->option->set( 'hd_webshop_api_key', 'cle-a-garder' );
        $users = User::whereHas( 'roles', fn( $q ) => $q->where( 'namespace', '<>', Role::STORECUSTOMER ) )->count();
        $walkIn = (int) ns()->option->get( 'ns_customers_default' );
        $this->assertGreaterThan( 0, Order::count() );

        $service = app( FactoryResetService::class );
        $this->assertSame( [ 'sales', 'purchases', 'stock', 'products', 'accounting', 'virtual' ], $service->resolve( [ 'products' ] ), 'Products pull in what points to them.' );

        $this->actingAs( $this->admin )->postJson( '/api/hdental/settings/reset', [ 'groups' => [ 'sales' ], 'password' => 'faux', 'confirmation' => 'EFFACER' ] )->assertStatus( 403 );

        $result = $service->run( [ 'sales', 'customers' ], true );

        $this->assertSame( 0, Order::count() );
        $this->assertSame( 0, DB::table( 'hdental_invoices' )->count() );
        $this->assertSame( 0, DB::table( 'hdental_sequences' )->where( 'type', 'invoice' )->count(), 'Numbering starts again at 1.' );
        $this->assertSame( 'cle-a-garder', ns()->option->get( 'hd_webshop_api_key' ) );
        $this->assertSame( $users, User::whereHas( 'roles', fn( $q ) => $q->where( 'namespace', '<>', Role::STORECUSTOMER ) )->count(), 'Staff accounts stay.' );
        $this->assertTrue( Customer::where( 'id', $walkIn )->exists(), 'The walk-in customer stays.' );
        $this->assertGreaterThan( 0, Product::count(), 'Products were not chosen.' );
        $this->assertFileExists( $result[ 'backup' ] );

        try {
            $service->run( [ 'stock' ], true );
            $this->fail( 'Numbering can only restart with the sales deleted.' );
        } catch ( NotAllowedException ) {
            $this->assertTrue( true );
        }
    }

    public function test_virtual_documents_never_touch_stock_or_sales(): void
    {
        $unitQuantity = ProductUnitQuantity::where( 'product_id', Product::where( 'sku', 'HD-0111' )->firstOrFail()->id )->firstOrFail();
        $stock = (float) $unitQuantity->quantity;
        $orders = Order::count();
        $customer = Customer::where( 'email', 'not like', 'comptoir@%' )->orderBy( 'id' )->firstOrFail();
        ns()->option->set( 'hd_tva_invoices', 'yes' );
        ns()->option->set( 'hd_tva_rate', 19 );

        $invoice = app( VirtualDocumentService::class )->save( [
            'type' => 'invoice',
            'customer_id' => $customer->id,
            'items' => [ [ 'product_id' => $unitQuantity->product_id, 'unit_quantity_id' => $unitQuantity->id, 'quantity' => 3, 'unit_price' => 100 ] ],
        ] );
        $delivery = app( VirtualDocumentService::class )->save( [
            'type' => 'delivery',
            'customer_id' => $customer->id,
            'items' => [ [ 'product_id' => $unitQuantity->product_id, 'unit_quantity_id' => $unitQuantity->id, 'quantity' => 2, 'unit_price' => 100 ] ],
        ] );

        $this->assertMatchesRegularExpression( '/^FACV-\d{4}-\d{4}$/', $invoice->number, 'Own series: real prefix + V.' );
        $this->assertMatchesRegularExpression( '/^BLV-\d{4}-\d{4}$/', $delivery->number );
        $this->assertEqualsWithDelta( 357.0, $invoice->total, 0.001, 'Same TVA rules as the real invoices.' );
        $this->assertEqualsWithDelta( $stock, (float) $unitQuantity->fresh()->quantity, 0.001, 'Stock unchanged.' );
        $this->assertSame( $orders, Order::count(), 'No sale created.' );

        $this->actingAs( $this->admin )->get( ns()->url( '/dashboard/documents/virtuel/' . $invoice->id ) )->assertOk()->assertHeader( 'Content-Type', 'application/pdf' );
        $this->actingAs( $this->admin )->getJson( '/api/hdental/virtual?type=invoice' )->assertOk()->assertJsonPath( 'counts.invoice', VirtualDocument::where( 'type', 'invoice' )->count() );
    }

    public function test_a_clock_gone_back_after_a_power_cut_blocks_new_documents(): void
    {
        $internet = now();
        \Illuminate\Support\Facades\Http::fake( function () use ( &$internet ) {
            return \Illuminate\Support\Facades\Http::response( '', 200, [ 'Date' => $internet->toRfc7231String() ] );
        } );
        $guard = app( \App\Services\HDental\ClockGuard::class );
        $sequences = app( \App\Services\HDental\SequenceService::class );

        ns()->option->set( \App\Services\HDental\ClockGuard::OPTION, now()->addDays( 3 )->toIso8601String() );
        $sequences->next( 'quote' );
        $this->assertTrue( $guard->lastSeen()->lte( now()->addMinute() ), 'The internet confirms this clock: a stored time ahead is reset.' );

        $internet = now()->addYears( 2 );
        ns()->option->set( \App\Services\HDental\ClockGuard::OPTION, now()->addYears( 2 )->toIso8601String() );

        $this->expectException( NotAllowedException::class );
        $this->expectExceptionMessageMatches( '/date et l.heure du PC principal sont fausses/' );
        $sequences->next( 'invoice' );
    }

    public function test_the_virtual_app_lands_on_its_documents_with_its_own_menu(): void
    {
        $this->actingAs( $this->admin )->withHeaders( [ 'X-HDental-Edition' => 'virtuel' ] )->get( ns()->url( '/dashboard' ) )->assertRedirect( ns()->url( '/dashboard/virtuel' ) );

        $this->withHeaders( [ 'X-HDental-Edition' => 'virtuel' ] )->get( '/' );
        $menus = app( \App\Services\MenuService::class )->getMenus();
        $this->assertTrue( $menus->has( 'virtual-invoices' ) );
        $this->assertFalse( $menus->has( 'pos' ), 'No counter in the virtual edition.' );

        $staffRole = Role::namespace( 'hdental.virtual-staff' );
        $this->assertNotNull( $staffRole );
        $this->assertFalse( $staffRole->permissions()->where( 'namespace', 'nexopos.create.orders' )->exists() );
    }
}
