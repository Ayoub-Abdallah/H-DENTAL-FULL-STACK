<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\HDental\Brand;
use App\Models\HDental\CustomerProfile;
use App\Models\HDental\DeliveryNote;
use App\Models\HDental\Invoice;
use App\Models\HDental\PaymentDetail;
use App\Models\HDental\Quote;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductHistory;
use App\Models\ProductUnitQuantity;
use App\Models\Provider;
use App\Models\Role;
use App\Models\Unit;
use App\Models\UnitGroup;
use App\Models\User;
use App\Services\CustomerService;
use App\Services\HDental\DeliveryNoteService;
use App\Services\HDental\InvoiceService;
use App\Services\HDental\PurchaseService;
use App\Services\HDental\QuoteService;
use App\Services\OrdersService;
use App\Services\ProductService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Demonstration data for H Dental Products: suppliers, dental catalogue,
 * customers, imports with lots, 90 days of sales, quotes, delivery notes,
 * invoices and payments. Every record goes through the business services.
 */
class HDentalDemoCommand extends Command
{
    protected $signature = 'hdental:demo {--days=90 : Days of sales history} {--force : Seed even if demo data already exists}';

    protected $description = 'Génère des données de démonstration réalistes pour H Dental Products.';

    /**
     * @var array<string, Customer>
     */
    protected array $customers = [];

    /**
     * @var array<string, Product>
     */
    protected array $products = [];

    public function handle(
        ProductService $productService,
        CustomerService $customerService,
        PurchaseService $purchases,
        QuoteService $quotes,
        DeliveryNoteService $deliveries,
        InvoiceService $invoices,
        OrdersService $orders,
    ): int {
        if ( ns()->option->get( 'hd_demo_seeded' ) === 'yes' && ! $this->option( 'force' ) ) {
            $this->warn( 'Les données de démonstration existent déjà (utilisez --force pour en ajouter).' );

            return self::SUCCESS;
        }

        $admin = User::whereHas( 'roles', fn( $q ) => $q->where( 'namespace', Role::ADMIN ) )->orderBy( 'id' )->firstOrFail();
        Auth::login( $admin );

        mt_srand( 20261125 );

        $providers = $this->seedProviders();
        $this->seedProducts( $productService );
        $this->seedCustomers( $customerService );
        $this->seedPurchases( $purchases, $providers );
        $this->seedSales( $orders, (int) $this->option( 'days' ) );
        $this->seedDocuments( $quotes, $deliveries, $invoices );
        $this->adjustShowcaseStock( $productService );

        ns()->option->set( 'hd_demo_seeded', 'yes' );

        $this->info( 'Données de démonstration générées.' );

        return self::SUCCESS;
    }

    /**
     * @return array<string, Provider>
     */
    protected function seedProviders(): array
    {
        $list = [
            'europe' => [ 'Dental Import Europe', 'SARL', '+33 1 45 22 18 90', 'export@dental-import-europe.fr', 'Rue de Rivoli, Paris (France)' ],
            'sirona' => [ 'Sirona Distribution DZ', 'EURL', '0550 12 34 56', 'contact@sirona-dz.com', 'Zone industrielle, Rouiba, Alger' ],
            'medisupply' => [ 'Medi Supply Algérie', 'SPA', '0661 22 45 78', 'commercial@medisupply.dz', 'Cité Djamel, Oran' ],
            'gc' => [ 'GC Europe NV', 'NV', '+32 16 74 10 00', 'orders@gceurope.com', 'Interleuvenlaan, Louvain (Belgique)' ],
            'septodont' => [ 'Septodont Maghreb', 'SARL', '0770 45 12 33', 'maghreb@septodont.com', 'Bab Ezzouar, Alger' ],
        ];

        $providers = [];

        foreach ( $list as $key => [ $name, $form, $phone, $email, $address ] ) {
            $provider = Provider::where( 'first_name', $name )->first() ?? new Provider;
            $provider->first_name = $name;
            $provider->last_name = $form;
            $provider->phone = $phone;
            $provider->email = $email;
            $provider->address_1 = $address;
            $provider->description = 'Fournisseur de produits dentaires';
            $provider->author_id = Auth::id();
            $provider->save();
            $providers[ $key ] = $provider;
        }

        $this->line( '✔ Fournisseurs' );

        return $providers;
    }

    /**
     * name, category, brand, unit, price, cost, threshold, expiry months (0 = none), provider
     *
     * @return array<int, array<int, mixed>>
     */
    protected function catalogue(): array
    {
        return [
            [ 'Compresse Stérile 10x10cm', 'Consommables', 'Medicom', 'paquet', 450, 280, 60, 36, 'medisupply' ],
            [ 'Gants Médicaux Nitrile', 'Consommables', 'Medicom', 'boite', 1200, 820, 60, 48, 'medisupply' ],
            [ 'Fraise Dentaire FG', 'Instruments rotatifs', 'Komet', 'piece', 350, 190, 40, 0, 'europe' ],
            [ 'Ciment Dentaire', 'Restauration & Composites', 'GC Corporation', 'boite', 3800, 2450, 30, 24, 'gc' ],
            [ 'Composite Universel A2', 'Restauration & Composites', '3M ESPE', 'seringue', 4500, 2900, 25, 30, 'europe' ],
            [ 'Adhésif Universel Scotchbond', 'Restauration & Composites', '3M ESPE', 'flacon', 9800, 6600, 10, 24, 'europe' ],
            [ 'CVI Fuji IX GP', 'Restauration & Composites', 'GC Corporation', 'coffret', 12500, 8300, 6, 24, 'gc' ],
            [ 'Articaïne 4% 1/100 000', 'Anesthésie', 'Septodont', 'boite', 6500, 4400, 20, 30, 'septodont' ],
            [ 'Aiguilles dentaires 30G courtes', 'Anesthésie', 'Septodont', 'boite', 1400, 850, 25, 60, 'septodont' ],
            [ 'Limes K 21 mm (assorties)', 'Endodontie', 'Dentsply Sirona', 'blister', 900, 520, 30, 0, 'sirona' ],
            [ 'Cônes de gutta-percha', 'Endodontie', 'Dentsply Sirona', 'boite', 1100, 640, 20, 36, 'sirona' ],
            [ 'Hypochlorite de sodium 2,5 %', 'Endodontie', 'Anios', 'flacon', 650, 380, 20, 18, 'medisupply' ],
            [ 'Hydroxyde de calcium Dycal', 'Endodontie', 'Dentsply Sirona', 'tube', 2900, 1850, 10, 24, 'sirona' ],
            [ 'Alginate prise rapide', 'Empreintes', 'Zhermack', 'sachet', 1600, 980, 25, 18, 'europe' ],
            [ 'Silicone A light body', 'Empreintes', 'Zhermack', 'kit', 7500, 5100, 8, 24, 'europe' ],
            [ 'Masques chirurgicaux 3 plis', 'Consommables', 'Medicom', 'boite', 650, 390, 40, 48, 'medisupply' ],
            [ 'Bavoirs patients', 'Consommables', 'Medicom', 'paquet', 1300, 780, 30, 0, 'medisupply' ],
            [ 'Gobelets plastique', 'Consommables', 'Medicom', 'paquet', 450, 240, 30, 0, 'medisupply' ],
            [ 'Rouleaux de coton salivaires', 'Consommables', 'Coltene', 'paquet', 600, 330, 30, 0, 'europe' ],
            [ 'Sachets de stérilisation 90x230', 'Hygiène & Stérilisation', 'Anios', 'boite', 2300, 1450, 15, 60, 'medisupply' ],
            [ 'Désinfectant surfaces 1 L', 'Hygiène & Stérilisation', 'Anios', 'flacon', 1850, 1150, 20, 24, 'medisupply' ],
            [ 'Pâte prophylactique', 'Prophylaxie', 'Kerr', 'tube', 1900, 1200, 12, 24, 'europe' ],
            [ 'Digue dentaire', 'Consommables', 'Coltene', 'boite', 2600, 1650, 10, 36, 'europe' ],
            [ 'Miroir buccal n°5', 'Instruments manuels', 'Hu-Friedy', 'piece', 450, 260, 30, 0, 'europe' ],
            [ 'Sonde d\'exploration', 'Instruments manuels', 'Hu-Friedy', 'piece', 900, 540, 15, 0, 'europe' ],
            [ 'Brackets métalliques (kit)', 'Orthodontie', 'Dentsply Sirona', 'kit', 18000, 12400, 4, 0, 'sirona' ],
            [ 'Résine acrylique auto', 'Prothèse & Laboratoire', 'Kerr', 'kit', 5400, 3500, 6, 24, 'europe' ],
            [ 'Lampe à photopolymériser LED', 'Équipements', 'Coltene', 'piece', 25000, 17500, 2, 0, 'europe' ],
            [ 'Contre-angle bague bleue', 'Équipements', 'Dentsply Sirona', 'piece', 38000, 27000, 2, 0, 'sirona' ],
            [ 'Fil rétracteur gingival', 'Restauration & Composites', 'Kerr', 'flacon', 2800, 1800, 8, 30, 'europe' ],
        ];
    }

    protected function seedProducts( ProductService $productService ): void
    {
        $group = UnitGroup::where( 'name', 'Conditionnements' )->firstOrFail();

        foreach ( $this->catalogue() as $index => [ $name, $category, $brand, $unitIdentifier, $price, $cost, $threshold ] ) {
            $sku = sprintf( 'HD-%04d', $index + 101 );
            $existing = Product::where( 'sku', $sku )->first();

            if ( $existing ) {
                $this->products[ $name ] = $existing;
                continue;
            }

            $unit = Unit::where( 'identifier', $unitIdentifier )->firstOrFail();

            $productService->create( [
                'name' => $name,
                'product_type' => 'product',
                'sku' => $sku,
                'barcode' => '613' . str_pad( (string) ( 4100000 + $index * 137 ), 9, '0', STR_PAD_LEFT ),
                'barcode_type' => 'code128',
                'category_id' => ProductCategory::where( 'name', $category )->value( 'id' ),
                'brand_id' => Brand::where( 'name', $brand )->value( 'id' ),
                'description' => $name . ' — ' . $brand,
                'type' => Product::TYPE_MATERIALIZED,
                'status' => 'available',
                'stock_management' => Product::STOCK_MANAGEMENT_ENABLED,
                'accurate_tracking' => false,
                'tax_group_id' => null,
                'tax_type' => 'inclusive',
                'images' => [],
                'groups' => [],
                'units' => [
                    'unit_group' => $group->id,
                    'selling_group' => [ [
                        'unit_id' => $unit->id,
                        'sale_price_edit' => $price,
                        'wholesale_price_edit' => round( $price * 0.92 ),
                        'cogs' => $cost,
                        'low_quantity' => $threshold,
                        'stock_alert_enabled' => true,
                        'visible' => true,
                    ] ],
                ],
            ] );

            $this->products[ $name ] = Product::where( 'sku', $sku )->firstOrFail();
        }

        $this->line( '✔ Catalogue dentaire (' . count( $this->products ) . ' produits)' );
    }

    protected function seedCustomers( CustomerService $customerService ): void
    {
        $list = [
            [ 'Clinique Dentaire El Amel', '', 'Cliniques', '0550 11 22 33', 'Clinique Dentaire El Amel SARL', 'Hydra, Alger', '16/00-1234567B21' ],
            [ 'Dr. Bencheikh', 'Karim', 'Dentistes', '0661 45 78 12', null, 'Bab Ezzouar, Alger', null ],
            [ 'Cabinet Smile Plus', '', 'Cabinets dentaires', '0770 98 65 32', 'Cabinet Smile Plus', 'Cheraga, Alger', '16/00-7654321A19' ],
            [ 'Dr. Kaddour', 'Amina', 'Dentistes', '0555 32 14 87', null, 'Blida', null ],
            [ 'Clinique La Santé', '', 'Cliniques', '0560 77 88 99', 'Clinique La Santé SPA', 'Tizi Ouzou', '15/00-1122334B20' ],
            [ 'Dr. Mansouri', 'Yacine', 'Dentistes', '0661 10 20 30', null, 'Boumerdès', null ],
            [ 'Centre Dentaire Ibn Sina', '', 'Cabinets dentaires', '0550 66 55 44', 'Centre Dentaire Ibn Sina', 'Sétif', '19/00-5566778A22' ],
            [ 'Dr. Haddad', 'Sarah', 'Dentistes', '0770 12 12 12', null, 'Oran', null ],
            [ 'Laboratoire Prothèse Atlas', '', 'Laboratoires', '0540 33 22 11', 'Laboratoire Atlas', 'Constantine', '25/00-9988776B18' ],
            [ 'Dr. Belkacem', 'Nadir', 'Dentistes', '0698 45 67 89', null, 'Tipaza', null ],
            [ 'Cabinet Dentaire Les Pins', '', 'Cabinets dentaires', '0551 98 76 54', 'Cabinet Les Pins', 'Annaba', null ],
            [ 'Dr. Ouali', 'Lina', 'Dentistes', '0662 34 56 78', null, 'Béjaïa', null ],
        ];

        foreach ( $list as [ $name, $lastName, $group, $phone, $company, $city, $rc ] ) {
            $email = Str::slug( $name . ' ' . $lastName ) . '@clients.hdentalproducts.dz';
            $customer = Customer::where( 'email', $email )->first();

            if ( ! $customer ) {
                $result = $customerService->create( [
                    'first_name' => $name,
                    'last_name' => $lastName,
                    'username' => Str::slug( $name . ' ' . $lastName ) . '-' . Str::random( 4 ),
                    'email' => $email,
                    'password' => bcrypt( Str::random( 32 ) ),
                    'phone' => $phone,
                    'group_id' => CustomerGroup::where( 'name', $group )->value( 'id' ),
                    'address' => [],
                ] );
                $customer = $result[ 'data' ][ 'customer' ];
            }

            $profile = CustomerProfile::where( 'customer_id', $customer->id )->first() ?? new CustomerProfile;
            $profile->customer_id = $customer->id;
            $profile->company_name = $company;
            $profile->city = $city;
            $profile->address = $city;
            $profile->rc = $rc;
            $profile->nif = $rc ? '0016' . substr( preg_replace( '/\D/', '', $rc ), 0, 11 ) : null;
            $profile->payment_terms_days = $group === 'Cliniques' ? 45 : 30;
            $profile->save();

            $this->customers[ $name ] = Customer::find( $customer->id );
        }

        $this->line( '✔ Clients (' . count( $this->customers ) . ')' );
    }

    /**
     * @param array<string, Provider> $providers
     */
    protected function seedPurchases( PurchaseService $purchases, array $providers ): void
    {
        $catalogue = collect( $this->catalogue() );
        $byProvider = $catalogue->groupBy( 8 );

        foreach ( $byProvider as $providerKey => $rows ) {
            $isImport = in_array( $providerKey, [ 'europe', 'gc' ] );
            $rate = 148.5;

            $purchase = $purchases->save( [
                'provider_id' => $providers[ $providerKey ]->id,
                'origin' => $isImport ? 'import' : 'local',
                'currency' => $isImport ? 'EUR' : 'DZD',
                'exchange_rate' => $isImport ? $rate : 1,
                'order_date' => now()->subDays( 95 )->toDateString(),
                'expected_date' => now()->subDays( 80 )->toDateString(),
                'transport_fees' => $isImport ? 85000 : 6000,
                'customs_fees' => $isImport ? 120000 : 0,
                'transit_fees' => $isImport ? 35000 : 0,
                'other_fees' => 0,
                'fees_allocation' => 'value',
                'supplier_reference' => strtoupper( $providerKey ) . '-PF-' . mt_rand( 1000, 9999 ),
                'status' => 'ordered',
                'items' => $rows->map( fn( $row ) => [
                    'product_id' => $this->products[ $row[ 0 ] ]->id,
                    'unit_id' => $this->products[ $row[ 0 ] ]->unit_quantities()->value( 'unit_id' ),
                    'quantity_ordered' => $this->initialQuantity( $row ),
                    'unit_price' => $isImport ? round( $row[ 5 ] * 0.78 / $rate, 2 ) : round( $row[ 5 ] * 0.95 ),
                ] )->values()->toArray(),
            ] );

            $purchase->load( 'items' );

            $purchases->receive( $purchase, [
                'reception_date' => now()->subDays( 82 )->toDateString(),
                'supplier_delivery_reference' => 'BL-' . strtoupper( Str::random( 6 ) ),
                'items' => $purchase->items->map( function ( $item ) use ( $catalogue ) {
                    $row = $catalogue->firstWhere( 0, $item->name );
                    $months = (int) ( $row[ 7 ] ?? 0 );

                    return [
                        'purchase_order_item_id' => $item->id,
                        'quantity' => $item->quantity_ordered,
                        'lot_number' => $months > 0 ? 'L' . now()->format( 'y' ) . strtoupper( Str::random( 5 ) ) : null,
                        'expiration_date' => $months > 0 ? now()->addMonths( $months )->toDateString() : null,
                    ];
                } )->toArray(),
            ] );
        }

        /**
         * A second, partially received import and a pending order.
         */
        $restock = $purchases->save( [
            'provider_id' => $providers[ 'septodont' ]->id,
            'origin' => 'local',
            'currency' => 'DZD',
            'order_date' => now()->subDays( 12 )->toDateString(),
            'expected_date' => now()->addDays( 5 )->toDateString(),
            'transport_fees' => 4500,
            'status' => 'ordered',
            'items' => [
                [ 'product_id' => $this->products[ 'Articaïne 4% 1/100 000' ]->id, 'unit_id' => $this->products[ 'Articaïne 4% 1/100 000' ]->unit_quantities()->value( 'unit_id' ), 'quantity_ordered' => 60, 'unit_price' => 4300 ],
                [ 'product_id' => $this->products[ 'Aiguilles dentaires 30G courtes' ]->id, 'unit_id' => $this->products[ 'Aiguilles dentaires 30G courtes' ]->unit_quantities()->value( 'unit_id' ), 'quantity_ordered' => 80, 'unit_price' => 820 ],
            ],
        ] );
        $restock->load( 'items' );
        $purchases->receive( $restock, [
            'reception_date' => now()->subDays( 3 )->toDateString(),
            'supplier_delivery_reference' => 'SEP-' . mt_rand( 10000, 99999 ),
            'items' => [ [
                'purchase_order_item_id' => $restock->items[ 0 ]->id,
                'quantity' => 30,
                'lot_number' => 'ART' . mt_rand( 10000, 99999 ),
                'expiration_date' => now()->addMonths( 2 )->toDateString(),
            ] ],
        ] );

        $purchases->save( [
            'provider_id' => $providers[ 'gc' ]->id,
            'origin' => 'import',
            'currency' => 'EUR',
            'exchange_rate' => 149.2,
            'order_date' => now()->subDays( 2 )->toDateString(),
            'expected_date' => now()->addDays( 25 )->toDateString(),
            'transport_fees' => 60000,
            'customs_fees' => 90000,
            'transit_fees' => 25000,
            'status' => 'ordered',
            'items' => [
                [ 'product_id' => $this->products[ 'Ciment Dentaire' ]->id, 'unit_id' => $this->products[ 'Ciment Dentaire' ]->unit_quantities()->value( 'unit_id' ), 'quantity_ordered' => 100, 'unit_price' => 12.9 ],
                [ 'product_id' => $this->products[ 'CVI Fuji IX GP' ]->id, 'unit_id' => $this->products[ 'CVI Fuji IX GP' ]->unit_quantities()->value( 'unit_id' ), 'quantity_ordered' => 20, 'unit_price' => 42.5 ],
            ],
        ] );

        $this->line( '✔ Commandes fournisseurs, réceptions, lots et péremptions' );
    }

    /**
     * @param array<int, mixed> $row
     */
    protected function initialQuantity( array $row ): int
    {
        return (int) max( 10, $row[ 6 ] * 8 );
    }

    protected function seedSales( OrdersService $orders, int $days ): void
    {
        $customerPool = array_values( $this->customers );
        $walkIn = (int) ns()->option->get( 'ns_customers_default' );
        $methods = [ 'cash-payment', 'cash-payment', 'cash-payment', 'bank-payment', 'cheque-payment' ];
        $catalogue = collect( $this->catalogue() )->filter( fn( $row ) => $row[ 4 ] < 15000 )->values();
        $count = 0;

        for ( $offset = $days; $offset >= 0; $offset-- ) {
            $day = now()->subDays( $offset );
            $perDay = $day->isFriday() ? 0 : mt_rand( 1, 4 ) + ( $offset < 7 ? 1 : 0 );

            for ( $i = 0; $i < $perDay; $i++ ) {
                $lines = $catalogue->random( mt_rand( 1, 3 ) )->map( function ( $row ) {
                    $product = $this->products[ $row[ 0 ] ];
                    $unitQuantity = $product->unit_quantities()->first();

                    return [
                        'product_id' => $product->id,
                        'unit_quantity_id' => $unitQuantity->id,
                        'unit_id' => $unitQuantity->unit_id,
                        'name' => $product->name,
                        'quantity' => mt_rand( 1, $row[ 4 ] > 5000 ? 2 : 4 ),
                        'unit_price' => (float) $unitQuantity->sale_price,
                        'discount_type' => 'percentage',
                        'discount_percentage' => 0,
                        'discount' => 0,
                        'mode' => 'normal',
                        'product_type' => 'product',
                    ];
                } )->values();

                $lines = $lines->map( function ( $line ) {
                    $line[ 'total_price' ] = $line[ 'quantity' ] * $line[ 'unit_price' ];

                    return $line;
                } );

                $total = $lines->sum( 'total_price' );
                $customerId = mt_rand( 0, 2 ) === 0 ? $walkIn : $customerPool[ array_rand( $customerPool ) ]->id;
                $createdAt = $day->copy()->setTime( mt_rand( 8, 17 ), mt_rand( 0, 59 ) );

                if ( $createdAt->isFuture() ) {
                    $createdAt = now()->subMinutes( mt_rand( 5, 120 ) );
                }

                try {
                    $result = $orders->create( [
                        'customer_id' => $customerId,
                        'type' => [ 'identifier' => 'takeaway' ],
                        'discount_type' => 'percentage',
                        'discount_percentage' => 0,
                        'discount' => 0,
                        'subtotal' => $total,
                        'shipping' => 0,
                        'coupons' => [],
                        'created_at' => $createdAt->toDateTimeString(),
                        'author_id' => Auth::id(),
                        'products' => $lines->toArray(),
                        'payments' => [ [ 'identifier' => $methods[ array_rand( $methods ) ], 'value' => $total ] ],
                    ] );

                    $this->backdatePayments( $result[ 'data' ][ 'order' ], $createdAt );
                    $count++;
                } catch ( \Throwable $exception ) {
                    $this->warn( 'Vente ignorée : ' . $exception->getMessage() );
                }
            }
        }

        $this->line( '✔ Historique des ventes comptoir (' . $count . ' ventes)' );
    }

    protected function backdatePayments( Order $order, Carbon $date ): void
    {
        $ids = OrderPayment::where( 'order_id', $order->id )->pluck( 'id' );
        OrderPayment::whereIn( 'id', $ids )->update( [ 'created_at' => $date, 'updated_at' => $date ] );
        PaymentDetail::whereIn( 'payment_id', $ids )->update( [ 'payment_date' => $date->toDateString() ] );
    }

    /**
     * @param  array<int, array{0: string, 1: int}> $items
     * @return array<int, array<string, mixed>>
     */
    protected function items( array $items, float $discount = 0 ): array
    {
        return collect( $items )->map( function ( $item ) use ( $discount ) {
            $product = $this->products[ $item[ 0 ] ];
            $unitQuantity = $product->unit_quantities()->first();

            return [
                'product_id' => $product->id,
                'unit_quantity_id' => $unitQuantity->id,
                'unit_id' => $unitQuantity->unit_id,
                'name' => $product->name,
                'quantity' => $item[ 1 ],
                'unit_price' => (float) $unitQuantity->sale_price,
                'discount_percentage' => $discount,
            ];
        } )->toArray();
    }

    protected function seedDocuments( QuoteService $quotes, DeliveryNoteService $deliveries, InvoiceService $invoices ): void
    {
        $c = $this->customers;

        /**
         * Direct invoices (with partial payments and overdue ones).
         */
        $invoiceSpecs = [
            [ 'Dr. Bencheikh', 6, [ [ 'Composite Universel A2', 6 ], [ 'Adhésif Universel Scotchbond', 2 ], [ 'Fraise Dentaire FG', 20 ] ], 1.0, 'bank-payment' ],
            [ 'Clinique Dentaire El Amel', 20, [ [ 'Gants Médicaux Nitrile', 20 ], [ 'Masques chirurgicaux 3 plis', 30 ], [ 'Compresse Stérile 10x10cm', 25 ] ], 0.5, 'cheque-payment' ],
            [ 'Clinique La Santé', 55, [ [ 'Articaïne 4% 1/100 000', 6 ], [ 'Aiguilles dentaires 30G courtes', 10 ], [ 'CVI Fuji IX GP', 2 ] ], 0.0, null ],
            [ 'Centre Dentaire Ibn Sina', 70, [ [ 'Silicone A light body', 3 ], [ 'Alginate prise rapide', 12 ] ], 0.4, 'bank-payment' ],
            [ 'Dr. Kaddour', 2, [ [ 'Limes K 21 mm (assorties)', 10 ], [ 'Cônes de gutta-percha', 5 ], [ 'Hypochlorite de sodium 2,5 %', 6 ] ], 0.0, null ],
            [ 'Dr. Haddad', 40, [ [ 'Lampe à photopolymériser LED', 1 ], [ 'Composite Universel A2', 4 ] ], 1.0, 'cash-payment' ],
        ];

        foreach ( $invoiceSpecs as [ $customerName, $daysAgo, $lines, $paidShare, $method ] ) {
            $issue = now()->subDays( $daysAgo );
            $items = $this->items( $lines );
            $total = collect( $items )->sum( fn( $i ) => $i[ 'quantity' ] * $i[ 'unit_price' ] );

            $invoice = $invoices->create( [
                'customer_id' => $c[ $customerName ]->id,
                'issue_date' => $issue->toDateString(),
                'due_date' => $issue->copy()->addDays( 30 )->toDateString(),
                'created_at' => $issue->copy()->setTime( 10, 30 )->toDateTimeString(),
                'items' => $items,
                'payments' => $paidShare > 0 && $method ? [ [ 'identifier' => $method, 'value' => round( $total * $paidShare ), 'reference' => $method === 'cheque-payment' ? 'CHQ ' . mt_rand( 100000, 999999 ) : ( $method === 'bank-payment' ? 'VIR-' . mt_rand( 10000, 99999 ) : null ), 'bank' => $method === 'cash-payment' ? null : 'BNA' ] ] : [],
            ] );

            $this->backdatePayments( $invoice->order, $issue->copy()->setTime( 10, 30 ) );
        }

        /**
         * Quotes in every status, with conversions.
         */
        $quoteSpecs = [
            [ 'Dr. Kaddour', 1, 'sent', [ [ 'Composite Universel A2', 5 ], [ 'Fil rétracteur gingival', 2 ] ] ],
            [ 'Cabinet Smile Plus', 3, 'draft', [ [ 'Contre-angle bague bleue', 1 ], [ 'Fraise Dentaire FG', 30 ] ] ],
            [ 'Dr. Mansouri', 8, 'accepted', [ [ 'Brackets métalliques (kit)', 2 ], [ 'Digue dentaire', 3 ] ] ],
            [ 'Laboratoire Prothèse Atlas', 15, 'refused', [ [ 'Résine acrylique auto', 10 ] ] ],
            [ 'Dr. Ouali', 45, 'sent', [ [ 'Pâte prophylactique', 6 ] ] ],
            [ 'Cabinet Dentaire Les Pins', 0, 'sent', [ [ 'Gants Médicaux Nitrile', 15 ], [ 'Bavoirs patients', 10 ] ] ],
        ];

        foreach ( $quoteSpecs as [ $customerName, $daysAgo, $status, $lines ] ) {
            $issue = now()->subDays( $daysAgo );
            $quote = $quotes->save( [
                'customer_id' => $c[ $customerName ]->id,
                'issue_date' => $issue->toDateString(),
                'valid_until' => $issue->copy()->addDays( 30 )->toDateString(),
                'status' => $status === 'sent' ? 'sent' : 'draft',
                'items' => $this->items( $lines ),
            ] );

            if ( in_array( $status, [ 'accepted', 'refused' ] ) ) {
                $quotes->setStatus( $quote, $status );
            }

            Quote::where( 'id', $quote->id )->update( [ 'created_at' => $issue->copy()->setTime( 9, 15 ) ] );
        }

        $quotes->expireOutdated();

        // Quote → partial BL then full invoice.
        $quote = $quotes->save( [
            'customer_id' => $c[ 'Cabinet Smile Plus' ]->id,
            'issue_date' => now()->subDays( 10 )->toDateString(),
            'status' => 'sent',
            'discount_type' => 'percentage',
            'discount_value' => 5,
            'items' => $this->items( [ [ 'Ciment Dentaire', 4 ], [ 'Sachets de stérilisation 90x230', 6 ], [ 'Désinfectant surfaces 1 L', 8 ] ] ),
        ] );
        $quote->load( 'items' );
        $lines = $deliveries->linesForSource( $quote );
        $lines[ 0 ][ 'quantity_delivered' ] = 2;
        $deliveries->save( [
            'customer_id' => $quote->customer_id,
            'quote_id' => $quote->id,
            'delivery_date' => now()->subDays( 7 )->toDateString(),
            'recipient_name' => 'Assistante du cabinet',
            'driver_name' => 'Mourad',
            'items' => $lines,
            'validate' => true,
        ] );

        // Quote → full BL → invoice from BL.
        $quote2 = $quotes->save( [
            'customer_id' => $c[ 'Clinique Dentaire El Amel' ]->id,
            'issue_date' => now()->subDays( 5 )->toDateString(),
            'status' => 'sent',
            'items' => $this->items( [ [ 'Compresse Stérile 10x10cm', 20 ], [ 'Rouleaux de coton salivaires', 15 ] ] ),
        ] );
        $quote2->load( 'items' );
        $note = $deliveries->save( [
            'customer_id' => $quote2->customer_id,
            'quote_id' => $quote2->id,
            'delivery_date' => now()->subDays( 1 )->toDateString(),
            'items' => $deliveries->linesForSource( $quote2 ),
            'validate' => true,
        ] );
        $invoices->createFromDeliveryNotes( [ $note->id ], [ 'payments' => [ [ 'identifier' => 'bank-payment', 'value' => 5000, 'reference' => 'VIR-88231' ] ] ] );

        // Quote converted directly to invoice, unpaid.
        $quote3 = $quotes->save( [
            'customer_id' => $c[ 'Dr. Belkacem' ]->id,
            'issue_date' => now()->subDays( 4 )->toDateString(),
            'status' => 'sent',
            'items' => $this->items( [ [ 'Articaïne 4% 1/100 000', 2 ], [ 'Aiguilles dentaires 30G courtes', 3 ] ] ),
        ] );
        $invoices->createFromQuote( $quote3 );

        // Direct delivery note (today).
        $deliveries->save( [
            'customer_id' => $c[ 'Dr. Haddad' ]->id,
            'delivery_date' => now()->toDateString(),
            'recipient_name' => 'Dr. Haddad',
            'items' => collect( $this->items( [ [ 'Gobelets plastique', 10 ], [ 'Bavoirs patients', 4 ] ] ) )->map( fn( $i ) => array_merge( $i, [ 'quantity_ordered' => $i[ 'quantity' ], 'quantity_delivered' => $i[ 'quantity' ] ] ) )->toArray(),
            'validate' => true,
        ] );

        $this->line( '✔ Devis, bons de livraison, factures et paiements' );
    }

    /**
     * Physical inventory of four reference products (matches the mockup).
     */
    protected function adjustShowcaseStock( ProductService $productService ): void
    {
        $targets = [
            'Compresse Stérile 10x10cm' => 245,
            'Gants Médicaux Nitrile' => 48,
            'Fraise Dentaire FG' => 120,
            'Ciment Dentaire' => 15,
        ];

        foreach ( $targets as $name => $quantity ) {
            $product = $this->products[ $name ];
            $unitQuantity = ProductUnitQuantity::where( 'product_id', $product->id )->first();

            $productService->stockAdjustment( ProductHistory::ACTION_SET, [
                'product_id' => $product->id,
                'unit_id' => $unitQuantity->unit_id,
                'quantity' => $quantity,
                'unit_price' => (float) $unitQuantity->cogs,
                'description' => 'Inventaire physique',
            ] );
        }

        $this->line( '✔ Inventaire physique des produits de référence' );
    }
}
