<?php

namespace Tests\Feature\HDental;

use App\Exceptions\NotAllowedException;
use App\Models\Customer;
use App\Models\HDental\DeliveryNote;
use App\Models\HDental\Invoice;
use App\Models\HDental\PurchaseOrder;
use App\Models\HDental\Quote;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductUnitQuantity;
use App\Models\Provider;
use App\Models\Role;
use App\Models\User;
use App\Services\HDental\DeliveryNoteService;
use App\Services\HDental\DocumentCalculator;
use App\Services\HDental\InvoiceService;
use App\Services\HDental\PosService;
use App\Services\HDental\PurchaseService;
use App\Services\HDental\QuoteService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * H Dental business rules: devis → BL → facture → paiement, achats &
 * réceptions, POS. Runs against an installed copy of the database
 * (nexopos_testing) inside a transaction.
 */
final class HDentalBusinessFlowTest extends TestCase
{
    use DatabaseTransactions;

    private Customer $customer;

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

        Auth::login( $this->admin() );

        $this->customer = Customer::where( 'email', 'not like', 'comptoir@%' )->orderBy( 'id' )->firstOrFail();
    }

    private function admin(): User
    {
        return User::whereHas( 'roles', fn( $q ) => $q->where( 'namespace', Role::ADMIN ) )->orderBy( 'id' )->firstOrFail();
    }

    private function seller(): User
    {
        $existing = User::whereHas( 'roles', fn( $q ) => $q->where( 'namespace', Role::STORECASHIER ) )->first();

        if ( $existing instanceof User ) {
            return $existing;
        }

        $user = new User;
        $user->username = 'vendeur-test-' . uniqid();
        $user->email = $user->username . '@test.local';
        $user->password = bcrypt( 'not-used' );
        $user->active = true;
        $user->author_id = $this->admin()->id;
        $user->save();
        app( \App\Services\UsersService::class )->setUserRole( $user, [ Role::namespace( Role::STORECASHIER )->id ] );

        return $user->fresh();
    }

    private function unitQuantity( string $sku ): ProductUnitQuantity
    {
        $product = Product::where( 'sku', $sku )->firstOrFail();

        return ProductUnitQuantity::where( 'product_id', $product->id )->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private function line( string $sku, float $quantity, float $discount = 0 ): array
    {
        $unitQuantity = $this->unitQuantity( $sku );

        return [
            'product_id' => $unitQuantity->product_id,
            'unit_quantity_id' => $unitQuantity->id,
            'unit_id' => $unitQuantity->unit_id,
            'quantity' => $quantity,
            'unit_price' => (float) $unitQuantity->sale_price,
            'discount_percentage' => $discount,
        ];
    }

    private function stock( string $sku ): float
    {
        return (float) $this->unitQuantity( $sku )->fresh()->quantity;
    }

    public function test_quote_is_numbered_and_totals_include_line_and_global_discounts(): void
    {
        $quote = app( QuoteService::class )->save( [
            'customer_id' => $this->customer->id,
            'discount_type' => 'percentage',
            'discount_value' => 10,
            'items' => [
                array_merge( $this->line( 'HD-0105', 2 ), [ 'unit_price' => 1000, 'discount_percentage' => 5 ] ),
                array_merge( $this->line( 'HD-0103', 4 ), [ 'unit_price' => 250 ] ),
            ],
        ] );

        $this->assertMatchesRegularExpression( '/^DEV-\d{4}-\d{4}$/', $quote->code );
        $this->assertSame( Quote::STATUS_DRAFT, $quote->status );
        $this->assertEqualsWithDelta( 2900.0, $quote->subtotal, 0.001 );
        $this->assertEqualsWithDelta( 290.0, $quote->discount_amount, 0.001 );
        $this->assertEqualsWithDelta( 2610.0, $quote->total, 0.001 );
        $this->assertCount( 2, $quote->items );
    }

    public function test_quote_partially_delivered_then_invoiced_moves_stock_exactly_once(): void
    {
        $before = $this->stock( 'HD-0120' );

        $quote = app( QuoteService::class )->save( [
            'customer_id' => $this->customer->id,
            'status' => 'sent',
            'items' => [ $this->line( 'HD-0120', 5 ) ],
        ] );

        $deliveries = app( DeliveryNoteService::class );
        $lines = $deliveries->linesForSource( $quote->fresh( 'items' ) );
        $lines[ 0 ][ 'quantity_delivered' ] = 2;

        $note = $deliveries->save( [
            'customer_id' => $this->customer->id,
            'quote_id' => $quote->id,
            'items' => $lines,
            'validate' => true,
        ] );

        $this->assertSame( DeliveryNote::STATUS_PARTIAL, $note->fresh()->status );
        $this->assertEqualsWithDelta( $before - 2, $this->stock( 'HD-0120' ), 0.001 );
        $this->assertSame( Quote::STATUS_ACCEPTED, $quote->fresh()->status );

        $invoice = app( InvoiceService::class )->createFromQuote( $quote->fresh() );

        $this->assertMatchesRegularExpression( '/^FAC-\d{4}-\d{4}$/', $invoice->number );
        $this->assertEqualsWithDelta( $before - 5, $this->stock( 'HD-0120' ), 0.001, 'The invoice must only remove the quantities not already shipped.' );
        $this->assertSame( DeliveryNote::STATUS_INVOICED, $note->fresh()->status );
        $this->assertSame( Quote::STATUS_CONVERTED, $quote->fresh()->status );
    }

    public function test_delivering_more_than_remaining_is_rejected(): void
    {
        $quote = app( QuoteService::class )->save( [
            'customer_id' => $this->customer->id,
            'items' => [ $this->line( 'HD-0118', 3 ) ],
        ] );

        $deliveries = app( DeliveryNoteService::class );
        $lines = $deliveries->linesForSource( $quote->fresh( 'items' ) );
        $lines[ 0 ][ 'quantity_delivered' ] = 4;

        $this->expectException( NotAllowedException::class );

        $deliveries->save( [ 'customer_id' => $this->customer->id, 'quote_id' => $quote->id, 'items' => $lines ] );
    }

    public function test_cancelling_a_delivery_note_returns_the_stock(): void
    {
        $before = $this->stock( 'HD-0117' );
        $deliveries = app( DeliveryNoteService::class );

        $note = $deliveries->save( [
            'customer_id' => $this->customer->id,
            'items' => [ array_merge( $this->line( 'HD-0117', 3 ), [ 'quantity_ordered' => 3, 'quantity_delivered' => 3 ] ) ],
            'validate' => true,
        ] );

        $this->assertEqualsWithDelta( $before - 3, $this->stock( 'HD-0117' ), 0.001 );

        $deliveries->cancel( $note->fresh( 'items' ) );

        $this->assertSame( DeliveryNote::STATUS_CANCELLED, $note->fresh()->status );
        $this->assertEqualsWithDelta( $before, $this->stock( 'HD-0117' ), 0.001 );
    }

    public function test_partial_payments_update_invoice_status_and_issue_receipts(): void
    {
        $service = app( InvoiceService::class );

        $invoice = $service->create( [
            'customer_id' => $this->customer->id,
            'items' => [ array_merge( $this->line( 'HD-0116', 2 ), [ 'unit_price' => 1500 ] ) ],
        ] );

        $order = Order::findOrFail( $invoice->order_id );
        $this->assertSame( 'issued', $service->statusFor( $order, $invoice ) );

        $first = $service->addPayment( $order, [ 'identifier' => 'cash-payment', 'value' => 1000 ] );
        $this->assertMatchesRegularExpression( '/^REC-\d{4}-\d{4}$/', $first->receipt_number );
        $this->assertSame( 'partially_paid', $service->statusFor( $order->fresh(), $invoice ) );
        $this->assertEqualsWithDelta( 2000.0, $service->amountDue( $order->fresh() ), 0.001 );

        $service->addPayment( $order->fresh(), [ 'identifier' => 'cheque-payment', 'value' => 2000, 'reference' => 'CHQ 1' ] );
        $this->assertSame( 'paid', $service->statusFor( $order->fresh(), $invoice ) );

        $this->expectException( NotAllowedException::class );
        $service->addPayment( $order->fresh(), [ 'identifier' => 'cash-payment', 'value' => 10 ] );
    }

    public function test_unpaid_invoice_past_due_date_is_overdue(): void
    {
        $service = app( InvoiceService::class );

        $invoice = $service->create( [
            'customer_id' => $this->customer->id,
            'issue_date' => now()->subDays( 40 )->toDateString(),
            'due_date' => now()->subDays( 10 )->toDateString(),
            'items' => [ $this->line( 'HD-0116', 1 ) ],
        ] );

        $this->assertSame( 'overdue', $service->statusFor( Order::findOrFail( $invoice->order_id ), $invoice ) );
    }

    public function test_reception_enters_stock_with_lot_and_landed_cost(): void
    {
        $unitQuantity = $this->unitQuantity( 'HD-0128' );
        $before = (float) $unitQuantity->quantity;
        $purchases = app( PurchaseService::class );

        $purchase = $purchases->save( [
            'provider_id' => Provider::orderBy( 'id' )->value( 'id' ),
            'origin' => 'import',
            'currency' => 'EUR',
            'exchange_rate' => 150,
            'transport_fees' => 1000,
            'customs_fees' => 1000,
            'status' => 'ordered',
            'items' => [ [ 'product_id' => $unitQuantity->product_id, 'unit_id' => $unitQuantity->unit_id, 'quantity_ordered' => 10, 'unit_price' => 100 ] ],
        ] );

        $costs = $purchases->landedCosts( $purchase );
        $this->assertEqualsWithDelta( 15200.0, $costs[ $purchase->items[ 0 ]->id ][ 'landed_unit_cost' ], 0.001, '100 € × 150 + 2000 DA / 10 units' );

        $reception = $purchases->receive( $purchase->fresh( 'items' ), [
            'items' => [ [
                'purchase_order_item_id' => $purchase->items[ 0 ]->id,
                'quantity' => 4,
                'lot_number' => 'LOT-TEST-1',
                'expiration_date' => now()->addYear()->toDateString(),
            ] ],
        ] );

        $this->assertMatchesRegularExpression( '/^BR-\d{4}-\d{4}$/', $reception->code );
        $this->assertSame( PurchaseOrder::STATUS_PARTIALLY_RECEIVED, $purchase->fresh()->status );
        $this->assertEqualsWithDelta( $before + 4, (float) $unitQuantity->fresh()->quantity, 0.001 );
        $this->assertDatabaseHas( 'nexopos_procurements_products', [ 'lot_number' => 'LOT-TEST-1' ] );
        $this->assertGreaterThan( 0, (float) $unitQuantity->fresh()->cogs );

        $this->expectException( NotAllowedException::class );
        $purchases->receive( $purchase->fresh( 'items' ), [ 'items' => [ [ 'purchase_order_item_id' => $purchase->items[ 0 ]->id, 'quantity' => 7 ] ] ] );
    }

    public function test_pos_sale_returns_change_and_updates_stock(): void
    {
        $before = $this->stock( 'HD-0118' );

        $result = app( PosService::class )->sale( [
            'customer_id' => null,
            'items' => [ $this->line( 'HD-0118', 2 ) ],
            'payments' => [ [ 'identifier' => 'cash-payment', 'value' => 2000 ] ],
        ] );

        $this->assertEqualsWithDelta( 900.0, $result[ 'total' ], 0.001 );
        $this->assertEqualsWithDelta( 1100.0, $result[ 'change' ], 0.001 );
        $this->assertSame( Order::PAYMENT_PAID, $result[ 'payment_status' ] );
        $this->assertEqualsWithDelta( $before - 2, $this->stock( 'HD-0118' ), 0.001 );
    }

    public function test_seller_cannot_exceed_the_authorised_discount(): void
    {
        Auth::login( $this->seller() );
        ns()->option->set( 'hd_max_seller_discount', 10 );

        $this->expectException( NotAllowedException::class );

        app( PosService::class )->sale( [
            'items' => [ $this->line( 'HD-0118', 1, 25 ) ],
            'payments' => [ [ 'identifier' => 'cash-payment', 'value' => 10000 ] ],
        ] );
    }

    public function test_credit_sale_requires_an_identified_customer(): void
    {
        $this->expectException( NotAllowedException::class );

        app( PosService::class )->sale( [
            'items' => [ $this->line( 'HD-0118', 1 ) ],
            'payments' => [],
        ] );
    }

    public function test_amount_in_words_is_french(): void
    {
        $calculator = app( DocumentCalculator::class );

        $this->assertSame( 'Six mille cent dinars algériens', $calculator->amountInWords( 6100 ) );
        $this->assertSame( 'Quatre-vingt-onze mille deux cent quatre-vingts dinars algériens', $calculator->amountInWords( 91280 ) );
        $this->assertSame( 'Un million deux cent mille dinars algériens et cinquante centimes', $calculator->amountInWords( 1200000.5 ) );
    }

    public function test_seller_role_cannot_access_purchases_api(): void
    {
        $this->actingAs( $this->seller(), 'sanctum' )
            ->getJson( '/api/hdental/purchases' )
            ->assertForbidden();

        $this->actingAs( $this->admin(), 'sanctum' )
            ->getJson( '/api/hdental/purchases' )
            ->assertOk()
            ->assertJsonStructure( [ 'data', 'meta' ] );
    }

    public function test_dashboard_endpoint_returns_kpis_chart_and_feeds(): void
    {
        $this->actingAs( $this->admin(), 'sanctum' )
            ->getJson( '/api/hdental/dashboard?period=month&range=30d' )
            ->assertOk()
            ->assertJsonStructure( [
                'kpis' => [ 'sales' => [ 'value', 'trend', 'spark' ], 'products_sold', 'active_customers', 'low_stock' ],
                'chart' => [ 'labels', 'values' ],
                'transactions',
                'stock',
            ] )
            ->assertJsonCount( 30, 'chart.values' );
    }

    public function test_invoice_number_is_unique_per_order(): void
    {
        $order = Order::whereDoesntHave( 'payments', fn( $q ) => $q->where( 'value', '<', 0 ) )
            ->whereNotIn( 'id', Invoice::pluck( 'order_id' ) )
            ->firstOrFail();

        $service = app( InvoiceService::class );
        $first = $service->registerOrder( $order );
        $second = $service->registerOrder( $order );

        $this->assertSame( $first->number, $second->number );
    }
}
