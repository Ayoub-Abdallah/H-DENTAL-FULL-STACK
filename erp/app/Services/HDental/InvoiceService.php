<?php

namespace App\Services\HDental;

use App\Exceptions\NotAllowedException;
use App\Models\HDental\DeliveryNote;
use App\Models\HDental\Invoice;
use App\Models\HDental\PaymentDetail;
use App\Models\HDental\Quote;
use App\Models\HDental\SaleReturn;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\PaymentType;
use App\Services\OrdersService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Factures & paiements. An invoice is a NexoPOS order (lines, stock, customer
 * balance, payments) enriched with a legal number, a due date and a source.
 */
class InvoiceService
{
    public function __construct(
        protected OrdersService $orders,
        protected SequenceService $sequences,
        protected CompanyService $company,
        protected DocumentCalculator $calculator,
        protected CatalogService $catalog,
        protected ActivityLogger $logger,
    ) {
        // ...
    }

    /**
     * Creates an invoice (and the underlying order).
     *
     * @param array<string, mixed> $data
     */
    public function create( array $data ): Invoice
    {
        return DB::transaction( function () use ( $data ) {
            $customer = $this->catalog->customerOrFail( (int) ( $data[ 'customer_id' ] ?? 0 ) );

            $lines = collect( $data[ 'items' ] ?? [] )
                ->map( fn( $line ) => $this->catalog->resolveLine( $line ) )
                ->filter( fn( $line ) => $line[ 'quantity' ] > 0 )
                ->values();

            if ( $lines->isEmpty() ) {
                throw new NotAllowedException( __( 'La facture doit contenir au moins une ligne avec une quantité positive.' ) );
            }

            if ( $lines->contains( fn( $line ) => empty( $line[ 'product_id' ] ) ) ) {
                throw new NotAllowedException( __( 'Chaque ligne de facture doit être liée à un produit du catalogue.' ) );
            }

            /**
             * Delivery notes which already moved the stock hand it over to the
             * invoice, which then records the sale (no double deduction).
             */
            $deliveryNotes = DeliveryNote::whereIn( 'id', $data[ 'delivery_note_ids' ] ?? [] )->get();

            foreach ( $deliveryNotes as $deliveryNote ) {
                if ( (int) $deliveryNote->customer_id !== (int) $customer->id ) {
                    throw new NotAllowedException( sprintf( __( 'Le bon de livraison %s appartient à un autre client.' ), $deliveryNote->code ) );
                }

                if ( $deliveryNote->invoiced_order_id ) {
                    throw new NotAllowedException( sprintf( __( 'Le bon de livraison %s est déjà facturé.' ), $deliveryNote->code ) );
                }

                app( DeliveryNoteService::class )->releaseStockForInvoicing( $deliveryNote );
            }

            $discountType = ( $data[ 'discount_type' ] ?? 'percentage' ) === 'flat' ? 'flat' : 'percentage';
            $discountValue = (float) ( $data[ 'discount_value' ] ?? 0 );
            $tvaRate = $this->tvaRateForNewInvoice( $data );
            $totals = $this->calculator->totals( $lines->toArray(), $discountType, $discountValue, $tvaRate );
            $shipping = max( 0, round( (float) ( $data[ 'shipping' ] ?? 0 ), 2 ) );

            $payments = collect( $data[ 'payments' ] ?? [] )
                ->filter( fn( $payment ) => (float) ( $payment[ 'value' ] ?? 0 ) > 0 )
                ->values();

            $this->assertPaymentTypes( $payments );

            if ( $payments->sum( fn( $p ) => (float) $p[ 'value' ] ) > $totals[ 'total' ] + $shipping + 0.01 ) {
                throw new NotAllowedException( __( 'Le montant encaissé dépasse le total de la facture.' ) );
            }

            $issueDate = Carbon::parse( $data[ 'issue_date' ] ?? ns()->date->toDateString() );
            $dueDate = ! empty( $data[ 'due_date' ] )
                ? Carbon::parse( $data[ 'due_date' ] )
                : $issueDate->copy()->addDays( (int) $this->company->get( 'hd_invoice_due_days', 30 ) );

            $payload = array_merge( app( TvaService::class )->orderPayload( $totals[ 'total_without_tax' ], $tvaRate ), [
                'customer_id' => $customer->id,
                'type' => [ 'identifier' => Order::TYPE_TAKEAWAY ],
                'title' => $data[ 'title' ] ?? null,
                'note' => $data[ 'notes' ] ?? null,
                'note_visibility' => 'hidden',
                'discount_type' => $discountType,
                'discount_percentage' => $discountType === 'percentage' ? $discountValue : 0,
                'discount' => $totals[ 'discount_amount' ],
                'subtotal' => $totals[ 'subtotal' ],
                'shipping' => $shipping,
                'coupons' => [],
                'author_id' => Auth::id(),
                'products' => $lines->map( fn( $line ) => [
                    'product_id' => $line[ 'product_id' ],
                    'unit_quantity_id' => $line[ 'unit_quantity_id' ],
                    'unit_id' => $line[ 'unit_id' ],
                    'name' => $line[ 'name' ],
                    'quantity' => $line[ 'quantity' ],
                    'unit_price' => $line[ 'unit_price' ],
                    'discount_type' => 'percentage',
                    'discount_percentage' => $line[ 'discount_percentage' ],
                    'discount' => $this->calculator->round( $line[ 'quantity' ] * $line[ 'unit_price' ] * $line[ 'discount_percentage' ] / 100 ),
                    'total_price' => $this->calculator->lineTotal( $line[ 'quantity' ], $line[ 'unit_price' ], $line[ 'discount_percentage' ] ),
                    'mode' => 'normal',
                    'product_type' => 'product',
                ] )->toArray(),
                'payments' => $payments->map( fn( $payment ) => [
                    'identifier' => $payment[ 'identifier' ],
                    'value' => (float) $payment[ 'value' ],
                ] )->toArray(),
            ] );

            if ( $payments->isEmpty() ) {
                $payload[ 'payment_status' ] = Order::PAYMENT_UNPAID;
            }

            /**
             * Back-dated invoices (e.g. data migration) keep their original date.
             */
            if ( ! empty( $data[ 'created_at' ] ) ) {
                $payload[ 'created_at' ] = Carbon::parse( $data[ 'created_at' ] )->toDateTimeString();
            }

            $result = $this->orders->create( $payload );

            /**
             * @var Order $order
             */
            $order = $result[ 'data' ][ 'order' ];
            $order->final_payment_date = $dueDate->copy()->endOfDay()->toDateTimeString();
            $order->save();

            $invoice = new Invoice;
            $invoice->order_id = $order->id;
            $invoice->number = $this->sequences->next( 'invoice', (int) $issueDate->format( 'Y' ) );
            $invoice->source_type = $data[ 'source_type' ] ?? Invoice::SOURCE_DIRECT;
            $invoice->source_id = $data[ 'source_id' ] ?? null;
            $invoice->issue_date = $issueDate->toDateString();
            $invoice->due_date = $dueDate->toDateString();
            $invoice->notes = $data[ 'notes' ] ?? null;
            $invoice->author_id = Auth::id();
            $invoice->save();

            $order->load( 'payments' );

            foreach ( $order->payments->values() as $index => $orderPayment ) {
                $this->saveDetails( $orderPayment, $payments[ $index ] ?? [], $issueDate->toDateString() );
            }

            foreach ( $deliveryNotes as $deliveryNote ) {
                $deliveryNote->invoiced_order_id = $order->id;
                $deliveryNote->status = DeliveryNote::STATUS_INVOICED;
                $deliveryNote->save();
            }

            $this->logger->log( 'created', 'invoices', sprintf( __( 'Facture %s émise pour %s (%s)' ), $invoice->number, $this->catalog->customerName( $customer ), ns()->currency->define( $order->total )->format() ), $invoice, $invoice->number, [
                'order_id' => $order->id,
                'source' => $invoice->source_type,
            ] );

            return $invoice;
        } );
    }

    /**
     * TVA of a new invoice: the user's choice in the editor, else the quote it comes from, else the
     * setting « TVA sur les factures ».
     *
     * @param array<string, mixed> $data
     */
    protected function tvaRateForNewInvoice( array $data ): float
    {
        $tva = app( TvaService::class );

        if ( ! array_key_exists( 'apply_tva', $data ) && ( $data[ 'source_type' ] ?? null ) === Invoice::SOURCE_QUOTE && ! empty( $data[ 'source_id' ] ) ) {
            $quote = Quote::find( $data[ 'source_id' ] );

            if ( $quote instanceof Quote ) {
                return (float) $quote->tax_rate;
            }
        }

        return $tva->rateFor( TvaService::DOC_INVOICE, $data );
    }

    /**
     * Gives a legal invoice number to an existing order (e.g. a POS sale).
     */
    public function registerOrder( Order $order, string $source = Invoice::SOURCE_POS ): Invoice
    {
        $existing = Invoice::where( 'order_id', $order->id )->first();

        if ( $existing instanceof Invoice ) {
            return $existing;
        }

        if ( in_array( $order->payment_status, [ Order::PAYMENT_HOLD, Order::PAYMENT_VOID ] ) ) {
            throw new NotAllowedException( __( 'Impossible de facturer une commande en attente ou annulée.' ) );
        }

        $issueDate = Carbon::parse( $order->created_at );

        $invoice = new Invoice;
        $invoice->order_id = $order->id;
        $invoice->number = $this->sequences->next( 'invoice', (int) $issueDate->format( 'Y' ) );
        $invoice->source_type = $source;
        $invoice->issue_date = $issueDate->toDateString();
        $invoice->due_date = $order->final_payment_date ? Carbon::parse( $order->final_payment_date )->toDateString() : $issueDate->toDateString();
        $invoice->author_id = Auth::id();
        $invoice->save();

        $this->logger->log( 'created', 'invoices', sprintf( __( 'Facture %s générée depuis la vente %s' ), $invoice->number, $order->code ), $invoice, $invoice->number );

        return $invoice;
    }

    /**
     * Records a (partial) payment on an invoice.
     *
     * @param array<string, mixed> $data
     */
    public function addPayment( Order $order, array $data ): PaymentDetail
    {
        return DB::transaction( function () use ( $order, $data ) {
            $value = (float) ( $data[ 'value' ] ?? 0 );

            if ( $value <= 0 ) {
                throw new NotAllowedException( __( 'Le montant du paiement doit être supérieur à zéro.' ) );
            }

            $this->assertPaymentTypes( collect( [ $data ] ) );

            $due = $this->amountDue( $order );

            if ( $value > $due + 0.01 ) {
                throw new NotAllowedException( sprintf( __( 'Le montant dépasse le reste à payer (%s).' ), ns()->currency->define( $due )->format() ) );
            }

            $previousIds = $order->payments()->pluck( 'id' )->toArray();

            $this->orders->makeOrderSinglePayment( [
                'identifier' => $data[ 'identifier' ],
                'value' => $value,
            ], $order );

            $payment = OrderPayment::where( 'order_id', $order->id )
                ->whereNotIn( 'id', $previousIds )
                ->orderByDesc( 'id' )
                ->firstOrFail();

            $detail = $this->saveDetails( $payment, $data, $data[ 'payment_date' ] ?? ns()->date->toDateString() );

            $invoice = Invoice::where( 'order_id', $order->id )->first();

            $this->logger->log( 'payment', 'invoices', sprintf(
                __( 'Paiement %s de %s enregistré sur %s' ),
                $detail->receipt_number,
                ns()->currency->define( $value )->format(),
                $invoice->number ?? $order->code
            ), $detail, $detail->receipt_number, [ 'order_id' => $order->id ] );

            return $detail;
        } );
    }

    /**
     * @param array<string, mixed> $data
     */
    public function saveDetails( OrderPayment $payment, array $data = [], ?string $date = null ): PaymentDetail
    {
        $detail = PaymentDetail::firstOrNew( [ 'payment_id' => $payment->id ] );

        if ( ! $detail->exists ) {
            $detail->receipt_number = $this->sequences->next( 'receipt' );
        }

        $detail->reference = $data[ 'reference' ] ?? $detail->reference;
        $detail->bank = $data[ 'bank' ] ?? $detail->bank;
        $detail->note = $data[ 'note' ] ?? $detail->note;
        $detail->payment_date = $date ?? $detail->payment_date ?? ns()->date->toDateString();
        $detail->author_id = Auth::id();
        $detail->save();

        return $detail;
    }

    /**
     * Amount actually kept: payments minus money given back on returns.
     */
    public function amountPaid( Order $order ): float
    {
        $refunded = (float) SaleReturn::where( 'order_id', $order->id )->sum( 'refunded_amount' );

        return round( (float) $order->payments()->sum( 'value' ) - $refunded, 2 );
    }

    public function amountDue( Order $order ): float
    {
        return max( 0, round( (float) $order->total - $this->amountPaid( $order ), 2 ) );
    }

    /**
     * Invoice status as described by the specification:
     * émise, partiellement payée, payée, en retard.
     */
    public function statusFor( Order $order, ?Invoice $invoice = null ): string
    {
        if ( $order->payment_status === Order::PAYMENT_VOID ) {
            return 'void';
        }

        if ( $order->payment_status === Order::PAYMENT_REFUNDED ) {
            return 'refunded';
        }

        /**
         * After a partial return the status follows the remaining balance.
         */
        if ( $order->payment_status === Order::PAYMENT_PARTIALLY_REFUNDED && $this->amountDue( $order ) <= 0.01 ) {
            return 'paid';
        }

        if ( $order->payment_status === Order::PAYMENT_PAID ) {
            return 'paid';
        }

        $dueDate = $invoice?->due_date ?? ( $order->final_payment_date ? Carbon::parse( $order->final_payment_date ) : null );

        if ( $dueDate && Carbon::parse( $dueDate )->endOfDay()->isPast() ) {
            return 'overdue';
        }

        if ( in_array( $order->payment_status, [ Order::PAYMENT_PARTIALLY, Order::PAYMENT_PARTIALLY_DUE ] )
            || ( $order->payment_status === Order::PAYMENT_PARTIALLY_REFUNDED && $this->amountPaid( $order ) > 0.009 ) ) {
            return 'partially_paid';
        }

        if ( $order->payment_status === Order::PAYMENT_DUE ) {
            return 'overdue';
        }

        return 'issued';
    }

    /**
     * Creates the invoice of a quote (devis → facture).
     *
     * @param array<string, mixed> $options
     */
    public function createFromQuote( Quote $quote, array $options = [] ): Invoice
    {
        if ( $quote->converted_order_id ) {
            throw new NotAllowedException( __( 'Ce devis a déjà été converti en facture.' ) );
        }

        if ( in_array( $quote->status, [ Quote::STATUS_REFUSED ] ) ) {
            throw new NotAllowedException( __( 'Un devis refusé ne peut pas être facturé.' ) );
        }

        $quote->loadMissing( 'items' );

        /**
         * Quantities already delivered through BLs of this quote move their
         * stock to the invoice; we invoice the whole quote.
         */
        $deliveryNotes = $quote->deliveryNotes()
            ->whereIn( 'status', [ DeliveryNote::STATUS_PARTIAL, DeliveryNote::STATUS_DELIVERED ] )
            ->whereNull( 'invoiced_order_id' )
            ->pluck( 'id' )
            ->toArray();

        $invoice = $this->create( array_merge( [
            'customer_id' => $quote->customer_id,
            'discount_type' => $quote->discount_type,
            'discount_value' => $quote->discount_value,
            'notes' => $quote->notes,
            'items' => $quote->items->map( fn( $item ) => [
                'product_id' => $item->product_id,
                'unit_quantity_id' => $item->unit_quantity_id,
                'unit_id' => $item->unit_id,
                'name' => $item->name,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'discount_percentage' => $item->discount_percentage,
            ] )->toArray(),
            'delivery_note_ids' => $deliveryNotes,
            'source_type' => Invoice::SOURCE_QUOTE,
            'source_id' => $quote->id,
        ], $options ) );

        $quote->converted_order_id = $invoice->order_id;
        $quote->status = Quote::STATUS_CONVERTED;
        $quote->accepted_at = $quote->accepted_at ?? now();
        $quote->save();

        return $invoice;
    }

    /**
     * Invoices one or several validated delivery notes of the same customer.
     *
     * @param array<int, int>      $deliveryNoteIds
     * @param array<string, mixed> $options
     */
    public function createFromDeliveryNotes( array $deliveryNoteIds, array $options = [] ): Invoice
    {
        $notes = DeliveryNote::with( 'items' )->whereIn( 'id', $deliveryNoteIds )->get();

        if ( $notes->isEmpty() ) {
            throw new NotAllowedException( __( 'Aucun bon de livraison sélectionné.' ) );
        }

        if ( $notes->pluck( 'customer_id' )->unique()->count() > 1 ) {
            throw new NotAllowedException( __( 'Les bons de livraison doivent appartenir au même client.' ) );
        }

        foreach ( $notes as $note ) {
            if ( ! $note->isValidated() || $note->status === DeliveryNote::STATUS_INVOICED ) {
                throw new NotAllowedException( sprintf( __( 'Le bon de livraison %s doit être validé et non facturé.' ), $note->code ) );
            }

            if ( $note->order_id ) {
                throw new NotAllowedException( sprintf( __( 'Le bon de livraison %s provient déjà d\'une facture.' ), $note->code ) );
            }
        }

        $items = $notes->flatMap( fn( DeliveryNote $note ) => $note->items->map( fn( $item ) => [
            'product_id' => $item->product_id,
            'unit_quantity_id' => $item->unit_quantity_id,
            'unit_id' => $item->unit_id,
            'name' => $item->name,
            'quantity' => $item->quantity_delivered,
            'unit_price' => $item->unit_price,
            'discount_percentage' => $item->discount_percentage,
        ] ) )->filter( fn( $item ) => $item[ 'quantity' ] > 0 )->values()->toArray();

        $first = $notes->first();

        $invoice = $this->create( array_merge( [
            'customer_id' => $first->customer_id,
            'items' => $items,
            'delivery_note_ids' => $notes->pluck( 'id' )->toArray(),
            'source_type' => Invoice::SOURCE_DELIVERY,
            'source_id' => $first->id,
            'notes' => sprintf( __( 'Bons de livraison : %s' ), $notes->pluck( 'code' )->implode( ', ' ) ),
        ], $options ) );

        /**
         * A quote fully delivered then invoiced is considered converted.
         */
        $notes->pluck( 'quote_id' )->filter()->unique()->each( function ( $quoteId ) use ( $invoice ) {
            $quote = Quote::find( $quoteId );
            if ( $quote instanceof Quote && ! $quote->converted_order_id ) {
                $quote->converted_order_id = $invoice->order_id;
                $quote->status = Quote::STATUS_CONVERTED;
                $quote->save();
            }
        } );

        return $invoice;
    }

    /**
     * @param Collection<int, array<string, mixed>> $payments
     */
    protected function assertPaymentTypes( Collection $payments ): void
    {
        $allowed = PaymentType::active()->pluck( 'identifier' )->toArray();

        foreach ( $payments as $payment ) {
            if ( ! in_array( $payment[ 'identifier' ] ?? '', $allowed ) ) {
                throw new NotAllowedException( __( 'Mode de paiement invalide ou désactivé.' ) );
            }
        }
    }
}
