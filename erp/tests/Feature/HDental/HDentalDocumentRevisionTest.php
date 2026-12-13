<?php

namespace Tests\Feature\HDental;

use App\Exceptions\NotAllowedException;
use App\Models\AccountingJournal;
use App\Models\Customer;
use App\Models\HDental\DeliveryNote;
use App\Models\HDental\DocumentRevision;
use App\Models\HDental\Invoice;
use App\Models\HDental\SaleReturn;
use App\Models\Order;
use App\Models\OrderProduct;
use App\Models\Product;
use App\Models\ProductUnitQuantity;
use App\Models\Role;
use App\Models\TransactionHistory;
use App\Models\User;
use App\Services\HDental\DeliveryNoteService;
use App\Services\HDental\InvoiceRevisionService;
use App\Services\HDental\InvoiceService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Issued invoices and validated delivery notes can be changed: stock, payments, avoirs, accounting
 * and the linked documents follow, and every change is kept with its reason.
 */
final class HDentalDocumentRevisionTest extends TestCase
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

        return [
            'product_id' => $unitQuantity->product_id,
            'unit_quantity_id' => $unitQuantity->id,
            'unit_id' => $unitQuantity->unit_id,
            'quantity' => $quantity,
            'unit_price' => $price,
            'discount_percentage' => 0,
        ];
    }

    private function stock( string $sku ): float
    {
        return (float) $this->unitQuantity( $sku )->fresh()->quantity;
    }

    /**
     * The invoice lines as the editor sends them (existing lines keep their order line id).
     *
     * @return array<int, array<string, mixed>>
     */
    private function currentLines( Invoice $invoice ): array
    {
        return OrderProduct::where( 'order_id', $invoice->order_id )->orderBy( 'id' )->get()->map( fn( OrderProduct $line ) => [
            'order_product_id' => $line->id,
            'product_id' => $line->product_id,
            'unit_id' => $line->unit_id,
            'unit_quantity_id' => $line->unit_quantity_id,
            'quantity' => (float) $line->quantity,
            'unit_price' => (float) $line->unit_price,
            'discount_percentage' => (float) $line->discount_percentage,
        ] )->toArray();
    }

    private function invoice( array $items, array $payments = [] ): Invoice
    {
        return app( InvoiceService::class )->create( [
            'customer_id' => $this->customer->id,
            'items' => $items,
            'payments' => $payments,
        ] );
    }

    public function test_invoice_edit_moves_only_the_stock_difference_and_recomputes_totals(): void
    {
        $sixteen = $this->stock( 'HD-0116' );
        $fifteen = $this->stock( 'HD-0115' );
        $invoice = $this->invoice( [ $this->line( 'HD-0116', 3, 1500 ) ] );

        $this->assertEqualsWithDelta( $sixteen - 3, $this->stock( 'HD-0116' ), 0.001 );

        $lines = $this->currentLines( $invoice );
        $lines[ 0 ][ 'quantity' ] = 5;
        $lines[ 0 ][ 'unit_price' ] = 1400;
        $lines[] = $this->line( 'HD-0115', 2, 1000 );

        $revision = app( InvoiceRevisionService::class )->revise( $invoice, [ 'items' => $lines, 'reason' => 'Le client a pris 2 boîtes de plus' ] );

        $order = Order::findOrFail( $invoice->order_id );
        $this->assertEqualsWithDelta( 9000.0, (float) $order->total, 0.001 );
        $this->assertSame( Order::PAYMENT_UNPAID, $order->payment_status );
        $this->assertEqualsWithDelta( $sixteen - 5, $this->stock( 'HD-0116' ), 0.001, 'Only the 2 extra boxes leave the stock.' );
        $this->assertEqualsWithDelta( $fifteen - 2, $this->stock( 'HD-0115' ), 0.001 );
        $this->assertSame( $invoice->number, $invoice->fresh()->number, 'The invoice keeps its number.' );
        $this->assertSame( 1, $revision->revision );
        $this->assertSame( 'Le client a pris 2 boîtes de plus', $revision->reason );
        $this->assertEqualsWithDelta( 4500.0, $revision->total_before, 0.001 );
        $this->assertEqualsWithDelta( 9000.0, $revision->total_after, 0.001 );
        $this->assertCount( 1, $revision->before[ 'lines' ] );
        $this->assertCount( 2, $revision->after[ 'lines' ] );
    }

    public function test_removing_a_line_returns_its_stock(): void
    {
        $before = $this->stock( 'HD-0114' );
        $invoice = $this->invoice( [ $this->line( 'HD-0114', 4, 500 ), $this->line( 'HD-0113', 1, 800 ) ] );

        $lines = array_values( array_filter( $this->currentLines( $invoice ), fn( $line ) => (int) $line[ 'product_id' ] !== (int) $this->unitQuantity( 'HD-0114' )->product_id ) );

        app( InvoiceRevisionService::class )->revise( $invoice, [ 'items' => $lines, 'reason' => 'Produit retiré de la facture' ] );

        $this->assertEqualsWithDelta( $before, $this->stock( 'HD-0114' ), 0.001 );
        $this->assertSame( 1, OrderProduct::where( 'order_id', $invoice->order_id )->count() );
        $this->assertEqualsWithDelta( 800.0, (float) Order::findOrFail( $invoice->order_id )->total, 0.001 );
    }

    public function test_a_reason_is_required(): void
    {
        $invoice = $this->invoice( [ $this->line( 'HD-0112', 1, 1000 ) ] );

        $this->expectException( NotAllowedException::class );

        app( InvoiceRevisionService::class )->revise( $invoice, [ 'items' => $this->currentLines( $invoice ), 'reason' => '' ] );
    }

    public function test_extra_quantities_must_be_in_stock(): void
    {
        $invoice = $this->invoice( [ $this->line( 'HD-0123', 1, 1000 ) ] );
        $lines = $this->currentLines( $invoice );
        $lines[ 0 ][ 'quantity' ] = $this->stock( 'HD-0123' ) + 50;

        $this->expectException( NotAllowedException::class );
        $this->expectExceptionMessageMatches( '/Stock insuffisant/' );

        app( InvoiceRevisionService::class )->revise( $invoice, [ 'items' => $lines, 'reason' => 'Trop de quantité' ] );
    }

    public function test_paid_invoice_that_grows_becomes_partially_paid(): void
    {
        $invoice = $this->invoice( [ $this->line( 'HD-0111', 2, 1000 ) ], [ [ 'identifier' => 'cash-payment', 'value' => 2000 ] ] );
        $service = app( InvoiceService::class );

        $this->assertSame( 'paid', $service->statusFor( Order::findOrFail( $invoice->order_id ), $invoice ) );

        $lines = $this->currentLines( $invoice );
        $lines[ 0 ][ 'quantity' ] = 3;
        app( InvoiceRevisionService::class )->revise( $invoice, [ 'items' => $lines, 'reason' => 'Une boîte de plus' ] );

        $order = Order::findOrFail( $invoice->order_id );
        $this->assertSame( Order::PAYMENT_PARTIALLY, $order->payment_status );
        $this->assertSame( 'partially_paid', $service->statusFor( $order, $invoice->fresh() ) );
        $this->assertEqualsWithDelta( 1000.0, $service->amountDue( $order ), 0.001 );

        $service->addPayment( $order, [ 'identifier' => 'cash-payment', 'value' => 1000 ] );
        $this->assertSame( 'paid', $service->statusFor( $order->fresh(), $invoice->fresh() ) );
    }

    public function test_paid_invoice_that_shrinks_needs_a_choice_for_the_money_already_received(): void
    {
        $invoice = $this->invoice( [ $this->line( 'HD-0110', 3, 1000 ) ], [ [ 'identifier' => 'cash-payment', 'value' => 3000 ] ] );
        $lines = $this->currentLines( $invoice );
        $lines[ 0 ][ 'quantity' ] = 2;

        $preview = app( InvoiceRevisionService::class )->preview( $invoice, [ 'items' => $lines ] );
        $this->assertEqualsWithDelta( 1000.0, $preview[ 'give_back' ], 0.001 );

        try {
            app( InvoiceRevisionService::class )->revise( $invoice, [ 'items' => $lines, 'reason' => 'Une boîte en trop' ] );
            $this->fail( 'Saving without saying what to do with the money already received must be refused.' );
        } catch ( NotAllowedException $exception ) {
            $this->assertStringContainsString( 'rembourser', $exception->getMessage() );
        }

        $revision = app( InvoiceRevisionService::class )->revise( $invoice, [ 'items' => $lines, 'reason' => 'Une boîte en trop', 'give_back' => 'refund', 'refund_method' => 'cash-payment' ] );

        $order = Order::findOrFail( $invoice->order_id );
        $service = app( InvoiceService::class );
        $avoir = SaleReturn::where( 'order_id', $order->id )->firstOrFail();

        $this->assertEqualsWithDelta( 1000.0, $revision->refunded_amount, 0.001 );
        $this->assertEqualsWithDelta( 1000.0, (float) $avoir->refunded_amount, 0.001 );
        $this->assertSame( 'cash-payment', $avoir->refund_method );
        $this->assertSame( Order::PAYMENT_PAID, $order->payment_status );
        $this->assertEqualsWithDelta( 2000.0, $service->amountPaid( $order ), 0.001, 'Money kept = payments minus the refund.' );
        $this->assertEqualsWithDelta( 0.0, $service->amountDue( $order ), 0.001 );
    }

    public function test_money_kept_as_a_credit_goes_to_the_customer_account(): void
    {
        $balance = (float) $this->customer->fresh()->account_amount;
        $invoice = $this->invoice( [ $this->line( 'HD-0109', 2, 1500 ) ], [ [ 'identifier' => 'cash-payment', 'value' => 3000 ] ] );
        $lines = $this->currentLines( $invoice );
        $lines[ 0 ][ 'unit_price' ] = 1200;

        app( InvoiceRevisionService::class )->revise( $invoice, [ 'items' => $lines, 'reason' => 'Prix corrigé', 'give_back' => 'credit' ] );

        $this->assertEqualsWithDelta( $balance + 600, (float) $this->customer->fresh()->account_amount, 0.001 );
        $this->assertSame( 'account-payment', SaleReturn::where( 'order_id', $invoice->order_id )->value( 'refund_method' ) );
    }

    public function test_the_correction_entry_is_balanced_and_brings_receivables_to_the_new_total(): void
    {
        $invoice = $this->invoice( [ $this->line( 'HD-0108', 2, 2000 ) ] );
        $lines = $this->currentLines( $invoice );
        $lines[ 0 ][ 'quantity' ] = 1;

        $revision = app( InvoiceRevisionService::class )->revise( $invoice, [ 'items' => $lines, 'reason' => 'Une boîte annulée' ] );

        $journal = AccountingJournal::where( 'source_type', DocumentRevision::class )->where( 'source_id', (string) $revision->id )->first();

        if ( ! $journal instanceof AccountingJournal ) {
            $this->markTestSkipped( 'No accounting rule for finalized orders in this database.' );
        }

        $lines = TransactionHistory::where( 'journal_id', $journal->id )->get();
        $this->assertEqualsWithDelta( $lines->where( 'operation', 'debit' )->sum( 'value' ), $lines->where( 'operation', 'credit' )->sum( 'value' ), 0.001, 'The correction entry is balanced.' );

        $receivables = TransactionHistory::query()
            ->join( 'nexopos_transactions_accounts as a', 'a.id', '=', 'nexopos_transactions_histories.transaction_account_id' )
            ->where( 'a.system_identifier', 'accounts_receivable' )
            ->where( 'nexopos_transactions_histories.order_id', $invoice->order_id )
            ->selectRaw( "SUM(CASE WHEN operation = 'debit' THEN value ELSE -value END) as balance" )
            ->value( 'balance' );

        $this->assertEqualsWithDelta( 2000.0, (float) $receivables, 0.001, 'Receivables now match the new total.' );
    }

    public function test_invoice_edit_updates_the_delivery_notes_it_billed(): void
    {
        $before = $this->stock( 'HD-0107' );
        $deliveries = app( DeliveryNoteService::class );
        $note = $deliveries->save( [
            'customer_id' => $this->customer->id,
            'items' => [ array_merge( $this->line( 'HD-0107', 4, 900 ), [ 'quantity_ordered' => 4, 'quantity_delivered' => 4 ] ) ],
            'validate' => true,
        ] );

        $invoice = app( InvoiceService::class )->createFromDeliveryNotes( [ $note->id ] );
        $this->assertEqualsWithDelta( $before - 4, $this->stock( 'HD-0107' ), 0.001 );

        $lines = $this->currentLines( $invoice );
        $lines[ 0 ][ 'quantity' ] = 3;
        $revision = app( InvoiceRevisionService::class )->revise( $invoice, [ 'items' => $lines, 'reason' => 'Livré 3 au lieu de 4' ] );

        $note = $note->fresh( 'items' );
        $this->assertEqualsWithDelta( 3.0, (float) $note->items->first()->quantity_delivered, 0.001 );
        $this->assertEqualsWithDelta( 2700.0, (float) $note->total, 0.001 );
        $this->assertSame( DeliveryNote::STATUS_INVOICED, $note->status );
        $this->assertEqualsWithDelta( $before - 3, $this->stock( 'HD-0107' ), 0.001 );
        $this->assertSame( [ $note->code ], $revision->linked[ 'delivery_notes' ] );
    }

    public function test_deliveries_of_an_invoice_never_exceed_it_after_an_edit(): void
    {
        $invoice = $this->invoice( [ $this->line( 'HD-0106', 5, 700 ) ] );
        $deliveries = app( DeliveryNoteService::class );
        $order = Order::findOrFail( $invoice->order_id );
        $lines = $deliveries->linesForSource( null, $order );

        $note = $deliveries->save( [ 'customer_id' => $this->customer->id, 'order_id' => $order->id, 'items' => $lines, 'validate' => true ] );
        $this->assertSame( DeliveryNote::STATUS_DELIVERED, $note->fresh()->status );

        $edited = $this->currentLines( $invoice );
        $edited[ 0 ][ 'quantity' ] = 3;
        app( InvoiceRevisionService::class )->revise( $invoice, [ 'items' => $edited, 'reason' => 'Commande réduite' ] );

        $note = $note->fresh( 'items' );
        $this->assertEqualsWithDelta( 3.0, (float) $note->items->first()->quantity_delivered, 0.001 );
        $this->assertEqualsWithDelta( 3.0, (float) $note->items->first()->quantity_ordered, 0.001 );
        $this->assertSame( DeliveryNote::STATUS_DELIVERED, $note->status );
    }

    public function test_validated_delivery_note_edit_moves_the_stock_difference(): void
    {
        $before = $this->stock( 'HD-0105' );
        $deliveries = app( DeliveryNoteService::class );
        $note = $deliveries->save( [
            'customer_id' => $this->customer->id,
            'items' => [ array_merge( $this->line( 'HD-0105', 3, 400 ), [ 'quantity_ordered' => 3, 'quantity_delivered' => 3 ] ) ],
            'validate' => true,
        ] );

        $items = [ array_merge( $this->line( 'HD-0105', 5, 400 ), [ 'quantity_ordered' => 5, 'quantity_delivered' => 5 ] ) ];
        $this->assertFalse( $deliveries->previewRevision( $note->fresh( 'items' ), [ 'items' => $items ] )[ 'invoice_update' ] );

        $deliveries->revise( $note->fresh(), [ 'items' => $items, 'reason' => 'Deux boîtes ajoutées' ] );
        $this->assertEqualsWithDelta( $before - 5, $this->stock( 'HD-0105' ), 0.001 );

        $items[ 0 ][ 'quantity_delivered' ] = 1;
        $deliveries->revise( $note->fresh(), [ 'items' => $items, 'reason' => 'Quatre boîtes rendues' ] );
        $this->assertEqualsWithDelta( $before - 1, $this->stock( 'HD-0105' ), 0.001 );

        $this->assertSame( 2, DocumentRevision::where( 'document_type', DocumentRevision::TYPE_DELIVERY_NOTE )->where( 'document_id', $note->id )->count() );
        $this->assertTrue( $deliveries->canBeInvoiced( $note->fresh() ), 'An edited note that is not invoiced can be invoiced.' );
    }

    public function test_editing_an_invoiced_delivery_note_updates_its_invoice(): void
    {
        $before = $this->stock( 'HD-0104' );
        $deliveries = app( DeliveryNoteService::class );
        $note = $deliveries->save( [
            'customer_id' => $this->customer->id,
            'items' => [ array_merge( $this->line( 'HD-0104', 2, 3000 ), [ 'quantity_ordered' => 2, 'quantity_delivered' => 2 ] ) ],
            'validate' => true,
        ] );
        $invoice = app( InvoiceService::class )->createFromDeliveryNotes( [ $note->id ] );
        $items = [ array_merge( $this->line( 'HD-0104', 3, 2800 ), [ 'quantity_ordered' => 3, 'quantity_delivered' => 3 ] ) ];

        $preview = $deliveries->previewRevision( $note->fresh( 'items' ), [ 'items' => $items ] );
        $this->assertTrue( $preview[ 'invoice_update' ] );
        $this->assertSame( $invoice->number, $preview[ 'invoice' ] );
        $this->assertEqualsWithDelta( 8400.0, $preview[ 'total_after' ], 0.001 );

        try {
            $deliveries->revise( $note->fresh(), [ 'items' => $items, 'reason' => 'Une boîte de plus' ] );
            $this->fail( 'An invoiced note must not change without updating its invoice.' );
        } catch ( NotAllowedException $exception ) {
            $this->assertStringContainsString( $invoice->number, $exception->getMessage() );
        }

        $deliveries->revise( $note->fresh(), [ 'items' => $items, 'reason' => 'Une boîte de plus', 'update_invoice' => true ] );

        $order = Order::findOrFail( $invoice->order_id );
        $this->assertEqualsWithDelta( 8400.0, (float) $order->total, 0.001 );
        $this->assertEqualsWithDelta( 3.0, (float) OrderProduct::where( 'order_id', $order->id )->sum( 'quantity' ), 0.001 );
        $this->assertEqualsWithDelta( $before - 3, $this->stock( 'HD-0104' ), 0.001, 'The stock follows once, through the invoice.' );
        $this->assertSame( DeliveryNote::STATUS_INVOICED, $note->fresh()->status );
        $this->assertSame( 1, DocumentRevision::where( 'document_type', DocumentRevision::TYPE_INVOICE )->where( 'document_id', $invoice->id )->count() );
    }

    public function test_delivering_more_than_the_invoice_requires_updating_it(): void
    {
        $invoice = $this->invoice( [ $this->line( 'HD-0103', 2, 250 ) ] );
        $deliveries = app( DeliveryNoteService::class );
        $order = Order::findOrFail( $invoice->order_id );
        $note = $deliveries->save( [ 'customer_id' => $this->customer->id, 'order_id' => $order->id, 'items' => $deliveries->linesForSource( null, $order ), 'validate' => true ] );

        $items = $note->fresh( 'items' )->items->map( fn( $item ) => [
            'source_item_id' => $item->source_item_id,
            'product_id' => $item->product_id,
            'unit_id' => $item->unit_id,
            'unit_quantity_id' => $item->unit_quantity_id,
            'quantity_ordered' => 3,
            'quantity_delivered' => 3,
            'unit_price' => 250,
            'discount_percentage' => 0,
        ] )->toArray();

        try {
            $deliveries->revise( $note->fresh(), [ 'items' => $items, 'reason' => 'Une de plus livrée' ] );
            $this->fail( 'Delivering more than invoiced must require updating the invoice.' );
        } catch ( NotAllowedException $exception ) {
            $this->assertStringContainsString( $invoice->number, $exception->getMessage() );
        }

        $deliveries->revise( $note->fresh(), [ 'items' => $items, 'reason' => 'Une de plus livrée', 'update_invoice' => true ] );

        $this->assertEqualsWithDelta( 750.0, (float) $order->fresh()->total, 0.001 );
        $this->assertSame( DeliveryNote::STATUS_DELIVERED, $note->fresh()->status );
        $this->assertEqualsWithDelta( 3.0, (float) $note->fresh( 'items' )->items->first()->quantity_ordered, 0.001 );
    }

    public function test_seller_without_the_permission_cannot_edit_an_invoice(): void
    {
        $invoice = $this->invoice( [ $this->line( 'HD-0102', 1, 1200 ) ] );
        $seller = User::whereHas( 'roles', fn( $q ) => $q->where( 'namespace', Role::STORECASHIER ) )->first();

        if ( ! $seller instanceof User ) {
            $seller = new User;
            $seller->username = 'vendeur-test-' . uniqid();
            $seller->email = $seller->username . '@test.local';
            $seller->password = bcrypt( 'not-used' );
            $seller->active = true;
            $seller->author_id = $this->admin()->id;
            $seller->save();
            app( \App\Services\UsersService::class )->setUserRole( $seller, [ Role::namespace( Role::STORECASHIER )->id ] );
            $seller = $seller->fresh();
        }

        $this->actingAs( $seller )
            ->putJson( '/api/hdental/invoices/' . $invoice->order_id, [ 'items' => $this->currentLines( $invoice ), 'reason' => 'Essai vendeur' ] )
            ->assertForbidden();

        $this->actingAs( $this->admin() )
            ->putJson( '/api/hdental/invoices/' . $invoice->order_id, [ 'items' => $this->currentLines( $invoice ), 'reason' => 'Essai administrateur' ] )
            ->assertOk()
            ->assertJsonPath( 'status', 'success' );
    }
}
