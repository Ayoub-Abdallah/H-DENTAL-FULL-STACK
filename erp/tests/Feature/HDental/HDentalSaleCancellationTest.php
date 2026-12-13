<?php

namespace Tests\Feature\HDental;

use App\Exceptions\NotAllowedException;
use App\Models\Customer;
use App\Models\HDental\DeliveryNote;
use App\Models\HDental\Invoice;
use App\Models\HDental\Quote;
use App\Models\HDental\SaleReturn;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductUnitQuantity;
use App\Models\Role;
use App\Models\TransactionHistory;
use App\Models\User;
use App\Services\HDental\DeliveryNoteService;
use App\Services\HDental\InvoiceService;
use App\Services\HDental\QuoteService;
use App\Services\HDental\SaleCancellationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Cancelling a sale or an invoice: stock back, money refunded or kept as a customer credit (avoir),
 * accounting that keeps only what is still held, delivery notes and quote that follow.
 */
final class HDentalSaleCancellationTest extends TestCase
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

    private function unitQuantity( string $sku ): ProductUnitQuantity
    {
        return ProductUnitQuantity::where( 'product_id', Product::where( 'sku', $sku )->firstOrFail()->id )->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private function line( string $sku, float $quantity, float $price ): array
    {
        $unitQuantity = $this->unitQuantity( $sku );

        return [ 'product_id' => $unitQuantity->product_id, 'unit_quantity_id' => $unitQuantity->id, 'unit_id' => $unitQuantity->unit_id, 'quantity' => $quantity, 'unit_price' => $price, 'discount_percentage' => 0 ];
    }

    private function stock( string $sku ): float
    {
        return (float) $this->unitQuantity( $sku )->fresh()->quantity;
    }

    /**
     * Balance of an account for the order (debit − credit) over every journal, reversed ones included.
     */
    private function balance( Order $order, string $systemIdentifier ): float
    {
        return (float) TransactionHistory::query()
            ->join( 'nexopos_transactions_accounts as a', 'a.id', '=', 'nexopos_transactions_histories.transaction_account_id' )
            ->where( 'a.system_identifier', $systemIdentifier )
            ->where( 'nexopos_transactions_histories.order_id', $order->id )
            ->selectRaw( "COALESCE(SUM(CASE WHEN operation = 'debit' THEN value ELSE -value END), 0) as balance" )
            ->value( 'balance' );
    }

    private function cancellation(): SaleCancellationService
    {
        return app( SaleCancellationService::class );
    }

    public function test_cancelling_an_unpaid_invoice_returns_the_stock_and_cancels_its_delivery_notes(): void
    {
        $before = $this->stock( 'HD-0119' );
        $deliveries = app( DeliveryNoteService::class );
        $note = $deliveries->save( [
            'customer_id' => $this->customer->id,
            'items' => [ array_merge( $this->line( 'HD-0119', 3, 700 ), [ 'quantity_ordered' => 3, 'quantity_delivered' => 3 ] ) ],
            'validate' => true,
        ] );
        $invoice = app( InvoiceService::class )->createFromDeliveryNotes( [ $note->id ] );
        $order = Order::findOrFail( $invoice->order_id );
        $this->assertEqualsWithDelta( $before - 3, $this->stock( 'HD-0119' ), 0.001 );

        $preview = $this->cancellation()->preview( $order );
        $this->assertSame( [ $note->code ], $preview[ 'delivery_notes' ] );
        $this->assertEqualsWithDelta( 0.0, $preview[ 'kept' ], 0.001 );

        $result = $this->cancellation()->cancel( $order, [ 'reason' => 'Le client a rendu toute la marchandise' ] );

        $this->assertSame( Order::PAYMENT_VOID, $order->fresh()->payment_status );
        $this->assertEqualsWithDelta( $before, $this->stock( 'HD-0119' ), 0.001, 'The goods are back in stock, once.' );
        $this->assertSame( DeliveryNote::STATUS_CANCELLED, $note->fresh()->status );
        $this->assertSame( [ $note->code ], $result[ 'delivery_notes' ] );
        $this->assertSame( $invoice->number, Invoice::where( 'order_id', $order->id )->value( 'number' ), 'The invoice keeps its number.' );
        $this->assertEqualsWithDelta( 0.0, $this->balance( $order, 'accounts_receivable' ), 0.001 );
        $this->assertEqualsWithDelta( 0.0, $this->balance( $order, 'sales_revenue' ), 0.001 );

        $this->expectException( NotAllowedException::class );
        $this->cancellation()->cancel( $order->fresh(), [ 'reason' => 'Deux fois' ] );
    }

    public function test_cancelling_a_paid_invoice_needs_a_choice_and_records_the_refund(): void
    {
        $invoice = app( InvoiceService::class )->create( [ 'customer_id' => $this->customer->id, 'items' => [ $this->line( 'HD-0118', 2, 1500 ) ], 'payments' => [ [ 'identifier' => 'cash-payment', 'value' => 3000 ] ] ] );
        $order = Order::findOrFail( $invoice->order_id );

        $this->assertEqualsWithDelta( 3000.0, $this->cancellation()->preview( $order )[ 'kept' ], 0.001 );

        try {
            $this->cancellation()->cancel( $order, [ 'reason' => 'Vente annulée' ] );
            $this->fail( 'Cancelling a paid invoice without saying what happens to the money must be refused.' );
        } catch ( NotAllowedException $exception ) {
            $this->assertStringContainsString( 'rembourser', $exception->getMessage() );
        }

        $result = $this->cancellation()->cancel( $order->fresh(), [ 'reason' => 'Vente annulée', 'give_back' => 'refund', 'refund_method' => 'cash-payment' ] );

        $avoir = SaleReturn::where( 'order_id', $order->id )->firstOrFail();
        $this->assertSame( $avoir->number, $result[ 'avoir' ] );
        $this->assertEqualsWithDelta( 3000.0, (float) $avoir->refunded_amount, 0.001 );
        $this->assertSame( 'cash-payment', $avoir->refund_method );
        $this->assertEqualsWithDelta( 0.0, app( InvoiceService::class )->amountPaid( $order->fresh() ), 0.001, 'Payments minus the refund: nothing kept.' );
        $this->assertEqualsWithDelta( 0.0, $this->balance( $order, 'cash' ), 0.001, 'The cash received went back to the customer.' );
        $this->assertEqualsWithDelta( 0.0, $this->balance( $order, 'accounts_receivable' ), 0.001 );
    }

    public function test_money_can_be_kept_as_a_credit_on_the_customer_account(): void
    {
        $wallet = (float) $this->customer->fresh()->account_amount;
        $invoice = app( InvoiceService::class )->create( [ 'customer_id' => $this->customer->id, 'items' => [ $this->line( 'HD-0117', 1, 2000 ) ], 'payments' => [ [ 'identifier' => 'cash-payment', 'value' => 2000 ] ] ] );
        $order = Order::findOrFail( $invoice->order_id );

        $this->cancellation()->cancel( $order, [ 'reason' => 'Le client prendra autre chose', 'give_back' => 'credit' ] );

        $this->assertEqualsWithDelta( $wallet + 2000, (float) $this->customer->fresh()->account_amount, 0.001 );
        $this->assertSame( 'account-payment', SaleReturn::where( 'order_id', $order->id )->value( 'refund_method' ) );
        $this->assertEqualsWithDelta( 2000.0, $this->balance( $order, 'cash' ), 0.001, 'The cash stays in the till…' );
        $this->assertEqualsWithDelta( -2000.0, $this->balance( $order, 'customer_deposits' ), 0.001, '…and is owed to the customer as a credit.' );
    }

    public function test_a_refund_with_another_payment_type_moves_the_money_between_accounts(): void
    {
        $invoice = app( InvoiceService::class )->create( [ 'customer_id' => $this->customer->id, 'items' => [ $this->line( 'HD-0116', 1, 2500 ) ], 'payments' => [ [ 'identifier' => 'bank-payment', 'value' => 2500 ] ] ] );
        $order = Order::findOrFail( $invoice->order_id );

        $this->cancellation()->cancel( $order, [ 'reason' => 'Annulée', 'give_back' => 'refund', 'refund_method' => 'cash-payment' ] );

        $this->assertEqualsWithDelta( 2500.0, $this->balance( $order, 'bank' ), 0.001, 'The transfer stays on the bank account…' );
        $this->assertEqualsWithDelta( -2500.0, $this->balance( $order, 'cash' ), 0.001, '…and the refund left the cash register.' );
    }

    public function test_a_cancelled_invoice_lets_its_quote_be_invoiced_again(): void
    {
        $quote = app( QuoteService::class )->save( [ 'customer_id' => $this->customer->id, 'status' => 'sent', 'items' => [ $this->line( 'HD-0115', 1, 900 ) ] ] );
        $invoice = app( InvoiceService::class )->createFromQuote( $quote->fresh() );
        $this->assertSame( Quote::STATUS_CONVERTED, $quote->fresh()->status );

        $this->cancellation()->cancel( Order::findOrFail( $invoice->order_id ), [ 'reason' => 'Erreur de facturation' ] );

        $this->assertNull( $quote->fresh()->converted_order_id );
        $this->assertSame( Quote::STATUS_ACCEPTED, $quote->fresh()->status );
        app( InvoiceService::class )->createFromQuote( $quote->fresh() );
    }

    public function test_cancel_and_return_from_the_invoice_page_follow_the_permissions(): void
    {
        $invoice = app( InvoiceService::class )->create( [ 'customer_id' => $this->customer->id, 'items' => [ $this->line( 'HD-0114', 4, 500 ) ], 'payments' => [ [ 'identifier' => 'cash-payment', 'value' => 2000 ] ] ] );
        $lineId = DB::table( 'nexopos_orders_products' )->where( 'order_id', $invoice->order_id )->value( 'id' );

        $shown = $this->actingAs( $this->admin() )->getJson( '/api/hdental/invoices/' . $invoice->order_id )->assertOk();
        $this->assertTrue( $shown->json( 'can_return' ) );
        $this->assertTrue( $shown->json( 'can_cancel' ) );

        $this->actingAs( $this->admin() )->postJson( '/api/hdental/invoices/' . $invoice->order_id . '/returns', [
            'lines' => [ [ 'order_product_id' => $lineId, 'quantity' => 1, 'condition' => 'unspoiled' ] ],
            'refund_method' => 'cash-payment',
            'reason' => 'Une boîte rendue',
        ] )->assertOk()->assertJsonPath( 'data.refunded_amount', 500 );

        $this->actingAs( $this->admin() )->getJson( '/api/hdental/invoices/' . $invoice->order_id . '/cancel-preview' )->assertOk()->assertJsonPath( 'kept', 1500 );

        $this->actingAs( $this->admin() )->postJson( '/api/hdental/invoices/' . $invoice->order_id . '/cancel', [ 'reason' => 'Tout rendu', 'give_back' => 'refund', 'refund_method' => 'cash-payment' ] )
            ->assertOk()
            ->assertJsonPath( 'data.kept', 1500 );

        $this->assertSame( 'void', $this->actingAs( $this->admin() )->getJson( '/api/hdental/invoices/' . $invoice->order_id )->json( 'status' ) );

        $seller = User::whereHas( 'roles', fn( $q ) => $q->where( 'namespace', Role::STORECASHIER ) )->first();

        if ( $seller && ! $seller->allowedTo( 'hdental.void.sales' ) ) {
            $other = app( InvoiceService::class )->create( [ 'customer_id' => $this->customer->id, 'items' => [ $this->line( 'HD-0114', 1, 500 ) ] ] );
            $this->actingAs( $seller )->postJson( '/api/hdental/invoices/' . $other->order_id . '/cancel', [ 'reason' => 'Essai vendeur' ] )->assertForbidden();
        }
    }

    public function test_a_return_kept_as_a_credit_really_credits_the_customer_account(): void
    {
        $wallet = (float) $this->customer->fresh()->account_amount;
        $invoice = app( InvoiceService::class )->create( [ 'customer_id' => $this->customer->id, 'items' => [ $this->line( 'HD-0112', 3, 1000 ) ], 'payments' => [ [ 'identifier' => 'cash-payment', 'value' => 3000 ] ] ] );
        $lineId = DB::table( 'nexopos_orders_products' )->where( 'order_id', $invoice->order_id )->value( 'id' );

        $return = app( \App\Services\HDental\SalesService::class )->returnProducts( Order::findOrFail( $invoice->order_id ), [
            'lines' => [ [ 'order_product_id' => $lineId, 'quantity' => 1, 'condition' => 'unspoiled' ] ],
            'refund_method' => 'account-payment',
            'reason' => 'Une boîte rendue',
        ] );

        $this->assertEqualsWithDelta( 1000.0, (float) $return->refunded_amount, 0.001 );
        $this->assertEqualsWithDelta( $wallet + 1000, (float) $this->customer->fresh()->account_amount, 0.001, 'The avoir is on the customer account.' );
    }

    public function test_the_sales_page_cancels_with_the_same_rules(): void
    {
        $invoice = app( InvoiceService::class )->create( [ 'customer_id' => $this->customer->id, 'items' => [ $this->line( 'HD-0113', 1, 1200 ) ], 'payments' => [ [ 'identifier' => 'cash-payment', 'value' => 1200 ] ] ] );

        $this->actingAs( $this->admin() )->postJson( '/api/hdental/sales/' . $invoice->order_id . '/void', [ 'reason' => 'Annulée au comptoir' ] )->assertStatus( 403 );

        $this->actingAs( $this->admin() )->postJson( '/api/hdental/sales/' . $invoice->order_id . '/void', [ 'reason' => 'Annulée au comptoir', 'give_back' => 'refund', 'refund_method' => 'cash-payment' ] )
            ->assertOk()
            ->assertJsonPath( 'data.give_back', 'refund' );

        $this->assertEqualsWithDelta( 1200.0, (float) SaleReturn::where( 'order_id', $invoice->order_id )->value( 'refunded_amount' ), 0.001 );
    }
}
