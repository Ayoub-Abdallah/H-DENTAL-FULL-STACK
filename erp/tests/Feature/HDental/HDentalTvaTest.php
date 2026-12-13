<?php

namespace Tests\Feature\HDental;

use App\Models\Customer;
use App\Models\HDental\DeliveryNote;
use App\Models\HDental\Invoice;
use App\Models\Order;
use App\Models\OrderProduct;
use App\Models\Product;
use App\Models\ProductUnitQuantity;
use App\Models\Role;
use App\Models\User;
use App\Services\HDental\DeliveryNoteService;
use App\Services\HDental\InvoiceRevisionService;
use App\Services\HDental\InvoiceService;
use App\Services\HDental\PosService;
use App\Services\HDental\QuoteService;
use App\Services\HDental\SalesService;
use App\Services\HDental\TvaService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * TVA added on top of the HT prices: 100 HT + 19 % = 119 TTC, on factures and devis by default,
 * not at the counter (retail prices), and the amount the customer pays is the TTC.
 */
final class HDentalTvaTest extends TestCase
{
    use DatabaseTransactions;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        if ( DB::connection()->getDatabaseName() !== 'nexopos_testing' ) {
            $this->markTestSkipped( 'These tests only run against the nexopos_testing database.' );
        }

        ns()->option->set( 'hd_tva_rate', 19 );
        ns()->option->set( 'hd_tva_invoices', 'yes' );
        ns()->option->set( 'hd_tva_quotes', 'yes' );
        ns()->option->set( 'hd_tva_delivery', 'no' );
        ns()->option->set( 'hd_tva_pos', 'no' );

        Auth::login( User::whereHas( 'roles', fn( $q ) => $q->where( 'namespace', Role::ADMIN ) )->orderBy( 'id' )->firstOrFail() );

        $this->customer = Customer::where( 'email', 'not like', 'comptoir@%' )->orderBy( 'id' )->firstOrFail();
    }

    private function unitQuantity( string $sku ): ProductUnitQuantity
    {
        return ProductUnitQuantity::where( 'product_id', Product::where( 'sku', $sku )->firstOrFail()->id )->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private function line( string $sku, float $quantity, float $price, float $discount = 0 ): array
    {
        $unitQuantity = $this->unitQuantity( $sku );

        return [
            'product_id' => $unitQuantity->product_id,
            'unit_quantity_id' => $unitQuantity->id,
            'unit_id' => $unitQuantity->unit_id,
            'quantity' => $quantity,
            'unit_price' => $price,
            'discount_percentage' => $discount,
        ];
    }

    public function test_an_invoice_adds_19_percent_on_top_and_the_customer_pays_the_ttc(): void
    {
        $invoice = app( InvoiceService::class )->create( [
            'customer_id' => $this->customer->id,
            'items' => [ $this->line( 'HD-0111', 1, 100 ) ],
        ] );

        $order = Order::with( 'taxes' )->findOrFail( $invoice->order_id );

        $this->assertEqualsWithDelta( 100.0, (float) $order->subtotal, 0.001 );
        $this->assertEqualsWithDelta( 19.0, (float) $order->tax_value, 0.001 );
        $this->assertEqualsWithDelta( 119.0, (float) $order->total, 0.001, '100 HT + 19 % = 119 TTC' );
        $this->assertSame( 'exclusive', $order->tax_type );
        $this->assertCount( 1, $order->taxes );
        $this->assertSame( Order::PAYMENT_UNPAID, $order->payment_status );

        $totals = app( TvaService::class )->orderTotals( $order );
        $this->assertEqualsWithDelta( 100.0, $totals[ 'total_without_tax' ], 0.001 );
        $this->assertEqualsWithDelta( 19.0, $totals[ 'tax_amount' ], 0.001 );
        $this->assertEqualsWithDelta( 119.0, $totals[ 'total' ], 0.001 );

        $service = app( InvoiceService::class );
        $service->addPayment( $order, [ 'identifier' => 'cash-payment', 'value' => 100 ] );
        $order = $order->fresh();
        $this->assertEqualsWithDelta( 119.0, (float) $order->total, 0.001, 'A payment keeps the TVA in the total.' );
        $this->assertSame( Order::PAYMENT_PARTIALLY, $order->payment_status, 'Paying the HT amount leaves the TVA to pay.' );
        $this->assertEqualsWithDelta( 19.0, $service->amountDue( $order ), 0.001 );

        $service->addPayment( $order, [ 'identifier' => 'cash-payment', 'value' => 19 ] );
        $this->assertSame( 'paid', $service->statusFor( $order->fresh(), $invoice->fresh() ) );
    }

    public function test_paying_the_ttc_at_creation_marks_the_invoice_paid_and_the_ht_only_partially(): void
    {
        $paid = app( InvoiceService::class )->create( [
            'customer_id' => $this->customer->id,
            'items' => [ $this->line( 'HD-0111', 2, 1000 ) ],
            'payments' => [ [ 'identifier' => 'cash-payment', 'value' => 2380 ] ],
        ] );
        $this->assertSame( Order::PAYMENT_PAID, Order::findOrFail( $paid->order_id )->payment_status );

        $partial = app( InvoiceService::class )->create( [
            'customer_id' => $this->customer->id,
            'items' => [ $this->line( 'HD-0111', 2, 1000 ) ],
            'payments' => [ [ 'identifier' => 'cash-payment', 'value' => 2000 ] ],
        ] );
        $order = Order::findOrFail( $partial->order_id );
        $this->assertSame( Order::PAYMENT_PARTIALLY, $order->payment_status );
        $this->assertEqualsWithDelta( 2380.0, (float) $order->total, 0.001 );
    }

    public function test_the_tva_is_computed_after_the_discounts(): void
    {
        $invoice = app( InvoiceService::class )->create( [
            'customer_id' => $this->customer->id,
            'items' => [ $this->line( 'HD-0111', 2, 1000, 10 ) ],
            'discount_type' => 'percentage',
            'discount_value' => 5,
        ] );

        $order = Order::findOrFail( $invoice->order_id );
        // 2 × 1000 − 10 % = 1800 ; − 5 % = 1710 HT ; TVA 324,90 ; TTC 2034,90
        $this->assertEqualsWithDelta( 1800.0, (float) $order->subtotal, 0.001 );
        $this->assertEqualsWithDelta( 90.0, (float) $order->discount, 0.001 );
        $this->assertEqualsWithDelta( 324.9, (float) $order->tax_value, 0.001 );
        $this->assertEqualsWithDelta( 2034.9, (float) $order->total, 0.001 );
    }

    public function test_an_invoice_can_be_made_without_tva(): void
    {
        $invoice = app( InvoiceService::class )->create( [
            'customer_id' => $this->customer->id,
            'items' => [ $this->line( 'HD-0111', 1, 100 ) ],
            'apply_tva' => false,
        ] );

        $order = Order::findOrFail( $invoice->order_id );
        $this->assertEqualsWithDelta( 100.0, (float) $order->total, 0.001 );
        $this->assertEqualsWithDelta( 0.0, app( TvaService::class )->orderRate( $order ), 0.001 );
    }

    public function test_editing_an_invoice_keeps_or_switches_the_tva(): void
    {
        $invoice = app( InvoiceService::class )->create( [
            'customer_id' => $this->customer->id,
            'items' => [ $this->line( 'HD-0116', 1, 1000 ) ],
        ] );

        $lines = OrderProduct::where( 'order_id', $invoice->order_id )->get()->map( fn( OrderProduct $line ) => [
            'order_product_id' => $line->id,
            'product_id' => $line->product_id,
            'unit_id' => $line->unit_id,
            'unit_quantity_id' => $line->unit_quantity_id,
            'quantity' => 2,
            'unit_price' => (float) $line->unit_price,
            'discount_percentage' => 0,
        ] )->toArray();

        $revision = app( InvoiceRevisionService::class )->revise( $invoice, [ 'items' => $lines, 'reason' => 'Une boîte de plus' ] );
        $this->assertEqualsWithDelta( 1190.0, $revision->total_before, 0.001 );
        $this->assertEqualsWithDelta( 2380.0, (float) Order::findOrFail( $invoice->order_id )->total, 0.001, 'The TVA follows the new HT amount.' );

        app( InvoiceRevisionService::class )->revise( $invoice->fresh(), [ 'items' => $lines, 'reason' => 'Client exonéré de TVA', 'apply_tva' => false ] );
        $order = Order::findOrFail( $invoice->order_id );
        $this->assertEqualsWithDelta( 2000.0, (float) $order->total, 0.001 );
        $this->assertSame( 0, $order->taxes()->count() );

        app( InvoiceRevisionService::class )->revise( $invoice->fresh(), [ 'items' => $lines, 'reason' => 'TVA remise', 'apply_tva' => true ] );
        $this->assertEqualsWithDelta( 2380.0, (float) Order::findOrFail( $invoice->order_id )->total, 0.001 );
    }

    public function test_a_returned_product_gives_back_its_tva_too(): void
    {
        $invoice = app( InvoiceService::class )->create( [
            'customer_id' => $this->customer->id,
            'items' => [ $this->line( 'HD-0114', 2, 500 ) ],
            'payments' => [ [ 'identifier' => 'cash-payment', 'value' => 1190 ] ],
        ] );
        $order = Order::findOrFail( $invoice->order_id );
        $line = OrderProduct::where( 'order_id', $order->id )->firstOrFail();

        $return = app( SalesService::class )->returnProducts( $order, [
            'lines' => [ [ 'order_product_id' => $line->id, 'quantity' => 1 ] ],
            'refund_method' => 'cash-payment',
            'reason' => 'Produit abîmé',
        ] );

        $this->assertEqualsWithDelta( 595.0, (float) $return->returned_value, 0.001, '500 HT + 95 TVA' );
        $this->assertEqualsWithDelta( 595.0, (float) $return->refunded_amount, 0.01 );
        $this->assertEqualsWithDelta( 595.0, (float) $order->fresh()->total, 0.01, 'The sale keeps one product with its TVA.' );
    }

    public function test_a_quote_has_tva_and_its_invoice_keeps_it(): void
    {
        $quote = app( QuoteService::class )->save( [
            'customer_id' => $this->customer->id,
            'items' => [ $this->line( 'HD-0111', 3, 100 ) ],
        ] );

        $this->assertEqualsWithDelta( 19.0, (float) $quote->tax_rate, 0.001 );
        $this->assertEqualsWithDelta( 57.0, (float) $quote->tax_amount, 0.001 );
        $this->assertEqualsWithDelta( 357.0, (float) $quote->total, 0.001 );

        $invoice = app( InvoiceService::class )->createFromQuote( $quote );
        $this->assertEqualsWithDelta( 357.0, (float) Order::findOrFail( $invoice->order_id )->total, 0.001 );

        $without = app( QuoteService::class )->save( [
            'customer_id' => $this->customer->id,
            'apply_tva' => false,
            'items' => [ $this->line( 'HD-0111', 3, 100 ) ],
        ] );
        $this->assertEqualsWithDelta( 300.0, (float) $without->total, 0.001 );
        $invoice = app( InvoiceService::class )->createFromQuote( $without );
        $this->assertEqualsWithDelta( 300.0, (float) Order::findOrFail( $invoice->order_id )->total, 0.001, 'A quote without TVA gives an invoice without TVA.' );
    }

    public function test_the_counter_adds_no_tva_unless_asked(): void
    {
        $sale = app( PosService::class )->sale( [
            'customer_id' => $this->customer->id,
            'items' => [ $this->line( 'HD-0111', 1, 100 ) ],
            'payments' => [ [ 'identifier' => 'cash-payment', 'value' => 100 ] ],
        ] );
        $this->assertEqualsWithDelta( 100.0, $sale[ 'total' ], 0.001, 'Retail prices are final prices.' );

        $withTva = app( PosService::class )->sale( [
            'customer_id' => $this->customer->id,
            'apply_tva' => true,
            'items' => [ $this->line( 'HD-0111', 1, 100 ) ],
            'payments' => [ [ 'identifier' => 'cash-payment', 'value' => 119 ] ],
        ] );
        $this->assertEqualsWithDelta( 119.0, $withTva[ 'total' ], 0.001 );
        $this->assertSame( Order::PAYMENT_PAID, $withTva[ 'payment_status' ] );
    }

    public function test_a_delivery_note_shows_the_tva_of_its_quote(): void
    {
        $quote = app( QuoteService::class )->save( [
            'customer_id' => $this->customer->id,
            'items' => [ $this->line( 'HD-0111', 2, 100 ) ],
        ] );
        $quote->load( 'items' );

        $note = app( DeliveryNoteService::class )->save( [
            'customer_id' => $this->customer->id,
            'quote_id' => $quote->id,
            'items' => $quote->items->map( fn( $item ) => [
                'source_item_id' => $item->id,
                'product_id' => $item->product_id,
                'unit_id' => $item->unit_id,
                'unit_quantity_id' => $item->unit_quantity_id,
                'quantity_delivered' => 2,
                'unit_price' => 100,
            ] )->toArray(),
        ] );

        $totals = app( DeliveryNoteService::class )->totals( $note );
        $this->assertEqualsWithDelta( 200.0, $totals[ 'total_without_tax' ], 0.001 );
        $this->assertEqualsWithDelta( 38.0, $totals[ 'tax_amount' ], 0.001 );
        $this->assertEqualsWithDelta( 238.0, $totals[ 'total' ], 0.001 );

        $plain = app( DeliveryNoteService::class )->save( [
            'customer_id' => $this->customer->id,
            'items' => [ array_merge( $this->line( 'HD-0111', 0, 100 ), [ 'quantity_delivered' => 1 ] ) ],
        ] );
        $this->assertEqualsWithDelta( 0.0, (float) $plain->tax_rate, 0.001, 'BL without a source: TVA off by default.' );
    }

    public function test_pdfs_show_total_ht_tva_and_total_ttc(): void
    {
        $invoice = app( InvoiceService::class )->create( [
            'customer_id' => $this->customer->id,
            'items' => [ $this->line( 'HD-0111', 1, 100 ) ],
        ] );

        $response = $this->actingAs( Auth::user() )->get( ns()->url( '/dashboard/documents/facture/' . $invoice->order_id ) );
        $response->assertOk();
        $this->assertSame( 'application/pdf', $response->headers->get( 'Content-Type' ) );

        $html = view( 'pages.dashboard.hdental.pdf._totals', [
            'totals' => app( TvaService::class )->orderTotals( Order::findOrFail( $invoice->order_id ) ),
            'amountWords' => '',
            'money' => fn( $value ) => number_format( (float) $value, 2, ',', ' ' ),
        ] )->render();

        $this->assertStringContainsString( 'Total HT', $html );
        $this->assertStringContainsString( 'TVA 19 %', $html );
        $this->assertStringContainsString( 'Total TTC', $html );
        $this->assertStringContainsString( '119,00', $html );
    }

    public function test_web_orders_keep_their_retail_amount_without_tva(): void
    {
        $this->assertFalse( app( TvaService::class )->enabledFor( TvaService::DOC_POS ) );
        $this->assertTrue( app( TvaService::class )->enabledFor( TvaService::DOC_INVOICE ) );

        $invoice = app( InvoiceService::class )->create( [
            'customer_id' => $this->customer->id,
            'source_type' => Invoice::SOURCE_WEB,
            'apply_tva' => false,
            'items' => [ $this->line( 'HD-0111', 1, 3200 ) ],
        ] );
        $this->assertEqualsWithDelta( 3200.0, (float) Order::findOrFail( $invoice->order_id )->total, 0.001 );
    }
}
