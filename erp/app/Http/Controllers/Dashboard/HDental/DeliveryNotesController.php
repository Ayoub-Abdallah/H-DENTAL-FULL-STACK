<?php

namespace App\Http\Controllers\Dashboard\HDental;

use App\Http\Controllers\DashboardController;
use App\Models\HDental\DeliveryNote;
use App\Models\HDental\DocumentRevision;
use App\Models\HDental\Invoice;
use App\Models\HDental\Quote;
use App\Models\Order;
use App\Services\HDental\CatalogService;
use App\Services\HDental\DeliveryNoteService;
use App\Services\HDental\InvoiceService;
use Illuminate\Http\Request;

class DeliveryNotesController extends DashboardController
{
    use Concerns;

    public function __construct(
        protected DeliveryNoteService $deliveries,
        protected InvoiceService $invoices,
        protected CatalogService $catalog,
    ) {
        // ...
    }

    public function index( Request $request )
    {
        $query = DeliveryNote::with( [ 'customer', 'quote', 'order' ] )->withCount( 'items' );

        if ( $search = trim( (string) $request->query( 'search' ) ) ) {
            $query->where( function ( $q ) use ( $search ) {
                $q->where( 'code', 'like', "%{$search}%" )
                    ->orWhereHas( 'customer', fn( $c ) => $c->where( 'first_name', 'like', "%{$search}%" )->orWhere( 'last_name', 'like', "%{$search}%" ) );
            } );
        }

        foreach ( [ 'status', 'customer_id', 'quote_id', 'order_id' ] as $filter ) {
            if ( $value = $request->query( $filter ) ) {
                $query->where( $filter, $value );
            }
        }

        if ( $request->query( 'invoiceable' ) ) {
            $query->whereIn( 'status', [ DeliveryNote::STATUS_PARTIAL, DeliveryNote::STATUS_DELIVERED ] )
                ->whereNull( 'invoiced_order_id' )
                ->whereNull( 'order_id' );
        }

        if ( $from = $request->query( 'from' ) ) {
            $query->where( 'delivery_date', '>=', $from );
        }

        if ( $to = $request->query( 'to' ) ) {
            $query->where( 'delivery_date', '<=', $to );
        }

        $counts = DeliveryNote::selectRaw( 'status, COUNT(*) as total' )->groupBy( 'status' )->pluck( 'total', 'status' );

        return $this->paginated(
            $query->orderByDesc( 'delivery_date' )->orderByDesc( 'id' )->paginate( (int) $request->query( 'per_page', 15 ) ),
            fn( DeliveryNote $note ) => $this->summary( $note ),
            [ 'counts' => $counts ]
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function summary( DeliveryNote $note ): array
    {
        $invoiceOrderId = $note->invoiced_order_id ?: $note->order_id;

        return [
            'id' => $note->id,
            'code' => $note->code,
            'status' => $note->status,
            'customer' => [ 'id' => $note->customer_id, 'name' => $this->catalog->customerName( $note->customer ) ],
            'delivery_date' => optional( $note->delivery_date )->toDateString(),
            'total' => (float) $note->total,
            'tax' => $this->deliveries->totals( $note ),
            'total_ttc' => $this->deliveries->totals( $note )[ 'total' ],
            'items_count' => $note->items_count ?? $note->items()->count(),
            'quote' => $note->quote_id ? [ 'id' => $note->quote_id, 'code' => $note->quote->code ?? null ] : null,
            'invoice' => $invoiceOrderId ? [ 'order_id' => $invoiceOrderId, 'number' => Invoice::where( 'order_id', $invoiceOrderId )->value( 'number' ) ] : null,
            'stock_moved' => (bool) $note->stock_moved,
        ];
    }

    public function show( DeliveryNote $deliveryNote )
    {
        $deliveryNote->load( [ 'items', 'customer', 'quote', 'author' ] );

        return array_merge( $this->summary( $deliveryNote ), [
            'customer' => [
                'id' => $deliveryNote->customer_id,
                'name' => $this->catalog->customerName( $deliveryNote->customer ),
                'phone' => $deliveryNote->customer->phone ?? null,
                'email' => $deliveryNote->customer->email ?? null,
            ],
            'order_id' => $deliveryNote->order_id,
            'quote_id' => $deliveryNote->quote_id,
            'delivery_address' => $deliveryNote->delivery_address,
            'recipient_name' => $deliveryNote->recipient_name,
            'driver_name' => $deliveryNote->driver_name,
            'notes' => $deliveryNote->notes,
            'author' => $deliveryNote->author->username ?? null,
            'can_invoice' => $this->deliveries->canBeInvoiced( $deliveryNote ),
            'editable' => $deliveryNote->status !== DeliveryNote::STATUS_CANCELLED,
            'can_edit' => $deliveryNote->status === DeliveryNote::STATUS_DRAFT
                ? ns()->allowedTo( 'hdental.create.delivery-notes' )
                : ns()->allowedTo( 'hdental.update.delivery-notes' ),
            'revisions' => DocumentRevision::with( 'author' )
                ->where( 'document_type', DocumentRevision::TYPE_DELIVERY_NOTE )
                ->where( 'document_id', $deliveryNote->id )
                ->orderByDesc( 'id' )
                ->get()
                ->map( fn( DocumentRevision $revision ) => [
                    'id' => $revision->id,
                    'revision' => $revision->revision,
                    'reason' => $revision->reason,
                    'author' => $revision->author->username ?? null,
                    'date' => optional( $revision->created_at )->toDateTimeString(),
                    'total_before' => $revision->total_before,
                    'total_after' => $revision->total_after,
                    'linked' => $revision->linked ?? [],
                ] ),
            'validated_at' => optional( $deliveryNote->validated_at )->toDateTimeString(),
            'created_at' => optional( $deliveryNote->created_at )->toDateTimeString(),
            'items' => $deliveryNote->items->map( fn( $item ) => [
                'id' => $item->id,
                'source_item_id' => $item->source_item_id,
                'product_id' => $item->product_id,
                'unit_quantity_id' => $item->unit_quantity_id,
                'unit_id' => $item->unit_id,
                'name' => $item->name,
                'sku' => $item->sku,
                'unit_name' => $item->unit_name,
                'quantity_ordered' => (float) $item->quantity_ordered,
                'quantity_delivered' => (float) $item->quantity_delivered,
                'quantity_remaining' => max( 0, (float) $item->quantity_ordered - (float) $item->quantity_delivered ),
                'unit_price' => (float) $item->unit_price,
                'discount_percentage' => (float) $item->discount_percentage,
                'total' => (float) $item->total,
            ] ),
        ] );
    }

    /**
     * Lines (with remaining quantities) to pre-fill a BL from a quote or invoice.
     */
    public function sourceLines( Request $request )
    {
        $quote = $request->query( 'quote_id' ) ? Quote::with( 'items', 'customer' )->find( $request->query( 'quote_id' ) ) : null;
        $order = $request->query( 'order_id' ) ? Order::with( 'customer' )->find( $request->query( 'order_id' ) ) : null;

        $customer = $quote?->customer ?? $order?->customer;

        return [
            'customer' => $customer ? [ 'id' => $customer->id, 'name' => $this->catalog->customerName( $customer ) ] : null,
            'quote' => $quote ? [ 'id' => $quote->id, 'code' => $quote->code ] : null,
            'order' => $order ? [ 'id' => $order->id, 'code' => Invoice::where( 'order_id', $order->id )->value( 'number' ) ?? $order->code ] : null,
            'items' => $this->deliveries->linesForSource( $quote, $order, $request->query( 'ignore' ) ? (int) $request->query( 'ignore' ) : null ),
            'tax_rate' => $quote ? (float) $quote->tax_rate : ( $order ? app( \App\Services\HDental\TvaService::class )->orderRate( $order ) : null ),
        ];
    }

    public function store( Request $request )
    {
        $this->validateNote( $request );
        $note = $this->deliveries->save( $request->all() );

        return $this->success( sprintf( __( 'Bon de livraison %s enregistré.' ), $note->code ), [ 'id' => $note->id, 'code' => $note->code ] );
    }

    public function update( Request $request, DeliveryNote $deliveryNote )
    {
        if ( $deliveryNote->status === DeliveryNote::STATUS_DRAFT ) {
            $this->validateNote( $request );
            $note = $this->deliveries->save( $request->all(), $deliveryNote );

            return $this->success( sprintf( __( 'Bon de livraison %s mis à jour.' ), $note->code ), [ 'id' => $note->id, 'code' => $note->code ] );
        }

        /**
         * A validated note: changing it is a revision (reason kept, stock and invoice follow).
         */
        ns()->restrict( 'hdental.update.delivery-notes', __( 'Vous n\'avez pas le droit de modifier un bon de livraison validé.' ) );

        if ( $request->boolean( 'update_invoice' ) ) {
            ns()->restrict( 'hdental.update.invoices', __( 'Vous n\'avez pas le droit de modifier la facture liée à ce bon de livraison.' ) );
        }

        $request->validate( [
            'delivery_date' => 'nullable|date',
            'items' => 'required|array|min:1',
            'items.*.quantity_delivered' => 'required|numeric|min:0',
            'reason' => 'required|string|min:3|max:500',
            'give_back' => 'nullable|in:refund,credit',
        ], [
            'items.required' => __( 'Ajoutez au moins un produit.' ),
            'reason.required' => __( 'Indiquez le motif de la modification.' ),
            'reason.min' => __( 'Indiquez le motif de la modification.' ),
        ] );

        $note = $this->deliveries->revise( $deliveryNote, $request->all() );
        $invoiceNumber = $note->invoiced_order_id || $note->order_id ? Invoice::where( 'order_id', $note->invoiced_order_id ?: $note->order_id )->value( 'number' ) : null;

        return $this->success(
            $request->boolean( 'update_invoice' ) && $invoiceNumber
                ? sprintf( __( 'Bon de livraison %s modifié, facture %s mise à jour.' ), $note->code, $invoiceNumber )
                : sprintf( __( 'Bon de livraison %s modifié.' ), $note->code ),
            [ 'id' => $note->id, 'code' => $note->code, 'can_invoice' => $this->deliveries->canBeInvoiced( $note ) ]
        );
    }

    /**
     * What saving changes to a validated note implies (invoice to update, money to give back).
     */
    public function revisionPreview( Request $request, DeliveryNote $deliveryNote )
    {
        $request->validate( [
            'items' => 'required|array|min:1',
            'items.*.quantity_delivered' => 'required|numeric|min:0',
        ] );

        return $this->deliveries->previewRevision( $deliveryNote, $request->all() );
    }

    protected function validateNote( Request $request ): void
    {
        $request->validate( [
            'customer_id' => 'required|integer',
            'delivery_date' => 'nullable|date',
            'items' => 'required|array|min:1',
            'items.*.quantity_delivered' => 'required|numeric|min:0',
        ], [
            'customer_id.required' => __( 'Veuillez sélectionner un client.' ),
            'items.required' => __( 'Ajoutez au moins un produit.' ),
        ] );
    }

    public function validateDelivery( DeliveryNote $deliveryNote )
    {
        $this->deliveries->validate( $deliveryNote );

        return $this->success( sprintf( __( 'Bon de livraison %s validé. Le stock a été mis à jour.' ), $deliveryNote->code ) );
    }

    public function cancel( DeliveryNote $deliveryNote )
    {
        $this->deliveries->cancel( $deliveryNote );

        return $this->success( sprintf( __( 'Bon de livraison %s annulé.' ), $deliveryNote->code ) );
    }

    public function destroy( DeliveryNote $deliveryNote )
    {
        $this->deliveries->delete( $deliveryNote );

        return $this->success( __( 'Bon de livraison supprimé.' ) );
    }

    public function invoice( Request $request )
    {
        $request->validate( [
            'delivery_note_ids' => 'required|array|min:1',
            'due_date' => 'nullable|date',
        ] );

        $invoice = $this->invoices->createFromDeliveryNotes( $request->input( 'delivery_note_ids' ), array_filter( [
            'due_date' => $request->input( 'due_date' ),
            'payments' => $request->input( 'payments', [] ),
            'apply_tva' => $request->has( 'apply_tva' ) ? $request->boolean( 'apply_tva' ) : null,
        ], fn( $value ) => $value !== null ) );

        return $this->success( sprintf( __( 'Facture %s créée.' ), $invoice->number ), [ 'order_id' => $invoice->order_id, 'number' => $invoice->number ] );
    }
}
