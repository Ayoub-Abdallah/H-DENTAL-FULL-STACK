<?php

namespace Tests\Feature\HDental;

use App\Models\Customer;
use App\Models\HDental\DeliveryNote;
use App\Models\HDental\Invoice;
use App\Models\HDental\PurchaseOrder;
use App\Models\HDental\Quote;
use App\Models\Product;
use App\Models\Provider;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

/**
 * Every H Dental business page renders for an administrator, and
 * configuration pages stay closed to the cashier role.
 */
final class HDentalPagesSmokeTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if ( DB::connection()->getDatabaseName() !== 'nexopos_testing' ) {
            $this->markTestSkipped( 'These tests only run against the nexopos_testing database.' );
        }
    }

    private function admin(): User
    {
        return User::whereHas( 'roles', fn( $q ) => $q->where( 'namespace', Role::ADMIN ) )->orderBy( 'id' )->firstOrFail();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function pages(): array
    {
        $paths = [
            'dashboard', 'dashboard/point-de-vente', 'dashboard/ventes',
            'dashboard/produits', 'dashboard/produits/nouveau', 'dashboard/produits/categories', 'dashboard/produits/marques', 'dashboard/produits/unites', 'dashboard/produits/etiquettes',
            'dashboard/stock', 'dashboard/stock/mouvements', 'dashboard/stock/ajustement', 'dashboard/stock/lots', 'dashboard/stock/alertes',
            'dashboard/achats', 'dashboard/achats/nouvelle', 'dashboard/achats/receptions', 'dashboard/fournisseurs',
            'dashboard/devis', 'dashboard/devis/nouveau', 'dashboard/bons-de-livraison', 'dashboard/bons-de-livraison/nouveau',
            'dashboard/factures', 'dashboard/factures/nouvelle', 'dashboard/paiements', 'dashboard/clients',
            'dashboard/boutique/commandes', 'dashboard/boutique/produits', 'dashboard/boutique/connexion',
            'dashboard/assistant', 'dashboard/assistant/statistiques', 'dashboard/assistant/connaissances', 'dashboard/assistant/reglages',
            'dashboard/rapports', 'dashboard/rapports/ventes', 'dashboard/rapports/creances',
            'dashboard/parametres', 'dashboard/parametres/societe', 'dashboard/parametres/utilisateurs', 'dashboard/parametres/historique',
        ];

        return collect( $paths )->mapWithKeys( fn( $path ) => [ $path => [ $path ] ] )->all();
    }

    #[DataProvider( 'pages' )]
    public function test_business_page_renders_for_the_administrator( string $path ): void
    {
        $this->actingAs( $this->admin() )
            ->get( '/' . $path )
            ->assertOk()
            ->assertSee( 'hd-shell', false );
    }

    public function test_detail_pages_and_documents_render_with_real_records(): void
    {
        $admin = $this->admin();
        $paths = array_filter( [
            ( $id = Product::excludeVariations()->value( 'id' ) ) ? "dashboard/produits/{$id}/modifier" : null,
            ( $id = Product::excludeVariations()->value( 'id' ) ) ? "dashboard/stock/mouvements/{$id}" : null,
            ( $id = Customer::value( 'id' ) ) ? "dashboard/clients/{$id}" : null,
            ( $id = Provider::value( 'id' ) ) ? "dashboard/fournisseurs/{$id}" : null,
            ( $id = Quote::value( 'id' ) ) ? "dashboard/devis/{$id}" : null,
            ( $id = Quote::value( 'id' ) ) ? "dashboard/documents/devis/{$id}" : null,
            ( $id = DeliveryNote::value( 'id' ) ) ? "dashboard/bons-de-livraison/{$id}" : null,
            ( $id = DeliveryNote::value( 'id' ) ) ? "dashboard/documents/bl/{$id}" : null,
            ( $id = PurchaseOrder::value( 'id' ) ) ? "dashboard/achats/{$id}" : null,
            ( $id = PurchaseOrder::value( 'id' ) ) ? "dashboard/documents/commande/{$id}" : null,
            ( $id = Invoice::value( 'order_id' ) ) ? "dashboard/factures/{$id}" : null,
            ( $id = Invoice::value( 'order_id' ) ) ? "dashboard/documents/facture/{$id}" : null,
            ( $id = Invoice::value( 'order_id' ) ) ? "dashboard/factures/{$id}/modifier" : null,
            ( $id = DeliveryNote::value( 'id' ) ) ? "dashboard/bons-de-livraison/{$id}/modifier" : null,
            ( $id = Quote::value( 'id' ) ) ? "dashboard/documents/devis/{$id}?proforma=1" : null,
            'dashboard/parametres/roles',
            'dashboard/parametres/acces',
        ] );

        $this->assertGreaterThanOrEqual( 8, count( $paths ), 'The testing database should contain demo documents.' );

        foreach ( $paths as $path ) {
            $response = $this->actingAs( $admin )->get( '/' . $path );
            $this->assertSame( 200, $response->getStatusCode(), "GET /{$path} returned {$response->getStatusCode()}" );
        }
    }

    /**
     * Separate process: proxy settings and URL roots are process-wide state.
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState( false )]
    public function test_public_address_through_the_docker_tunnel_generates_https_links(): void
    {
        $headers = [ 'X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'pos.hdental.test', 'X-Forwarded-Port' => '443' ];

        $this->withServerVariables( [ 'REMOTE_ADDR' => '172.23.0.9' ] )
            ->withHeaders( $headers )
            ->get( '/sign-in' )
            ->assertOk()
            ->assertSee( 'https://pos.hdental.test/build/assets/', false );
    }

    /**
     * Separate process: proxy settings and URL roots are process-wide state.
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState( false )]
    public function test_a_shop_network_machine_cannot_spoof_the_public_address(): void
    {
        $this->withServerVariables( [ 'REMOTE_ADDR' => '192.168.1.20' ] )
            ->withHeaders( [ 'X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'pos.hdental.test', 'X-Forwarded-Port' => '443' ] )
            ->get( '/sign-in' )
            ->assertOk()
            ->assertDontSee( 'pos.hdental.test', false );
    }

    public function test_cashier_cannot_open_configuration_pages(): void
    {
        $cashier = User::whereHas( 'roles', fn( $q ) => $q->where( 'namespace', Role::STORECASHIER ) )->first();

        if ( ! $cashier ) {
            $cashier = new User;
            $cashier->username = 'caissier-pages-' . uniqid();
            $cashier->email = $cashier->username . '@test.local';
            $cashier->password = bcrypt( 'not-used' );
            $cashier->active = true;
            $cashier->author_id = $this->admin()->id;
            $cashier->save();
            app( \App\Services\UsersService::class )->setUserRole( $cashier, [ Role::namespace( Role::STORECASHIER )->id ] );
            app( \App\Services\UsersService::class )->createAttribute( $cashier );
            $cashier = $cashier->fresh();
        }

        foreach ( [ 'dashboard/assistant/reglages', 'dashboard/boutique/connexion', 'dashboard/parametres/societe', 'dashboard/achats' ] as $path ) {
            $status = $this->actingAs( $cashier )->get( '/' . $path )->getStatusCode();
            $this->assertContains( $status, [ 302, 403 ], "Cashier should not open /{$path} (got {$status})" );
        }

        $this->actingAs( $cashier )->get( '/dashboard/boutique/commandes' )->assertOk();
        $this->actingAs( $cashier )->get( '/dashboard/assistant' )->assertOk();
    }
}
