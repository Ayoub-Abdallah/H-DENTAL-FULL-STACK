<?php

namespace App\Http\Controllers\Dashboard\HDental;

use App\Http\Controllers\DashboardController;
use App\Models\HDental\Invoice;
use App\Models\HDental\Quote;
use App\Services\HDental\CatalogService;
use App\Services\HDental\DeliveryNoteService;
use App\Services\HDental\InvoiceService;
use App\Services\HDental\QuoteService;
use Illuminate\Http\Request;

class QuotesController extends DashboardController
{
    use Concerns;

    public function __construct(
        protected QuoteService $quotes,
        protected InvoiceService $invoices,
        protected DeliveryNoteService $deliveries,
        protected CatalogService $catalog,
    ) {
        // ...
    }

    public function index( Request $request )
    {
        $this->quotes->expireOutdated();

        $query = Quote::with( 'customer' )->withCount( 'items' );

        if ( $search = trim( (string) $request->query( 'search' ) ) ) {
            $query->where( function ( $q ) use ( $search ) {
                $q->where( 'code', 'like', "%{$search}%" )
                    ->orWhereHas( 'customer', fn( $c ) => $c->where( 'first_name', 'like', "%{$search}%" )->orWhere( 'last_name', 'like', "%{$search}%" ) );
            } );
        }

        if ( $status = $request->query( 'status' ) ) {
            $query->where( 'status', $status );
        }

        if ( $customerId = $request->query( 'customer_id' ) ) {
            $query->where( 'customer_id', $customerId );
        }

        if ( $from = $request->query( 'from' ) ) {
            $query->where( 'issue_date', '>=', $from );
        }

        if ( $to = $request->query( 'to' ) ) {
            $query->where( 'issue_date', '<=', $to );
        }

        $counts = Quote::selectRaw( 'status, COUNT(*) as total, SUM(total) as amount' )->groupBy( 'status' )->get()->keyBy( 'status' );

        return $this->paginated(
            $query->orderByDesc( 'issue_date' )->orderByDesc( 'id' )->paginate( (int) $request->query( 'per_page', 15 ) ),
            fn( Quote $quote ) => $this->summary( $quote ),
            [ 'counts' => $counts ]
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function summary( Quote $quote ): array
    {
        return [
            'id' => $quote->id,
            'code' => $quote->code,
            'status' => $quote->status,
            'customer' => [ 'id' => $quote->customer_id, 'name' => $this->catalog->customerName( $quote->customer ) ],
            'issue_date' => optional( $quote->issue_date )->toDateString(),
            'valid_until' => optional( $quote->valid_until )->toDateString(),
            'total' => (float) $quote->total,
            'items_count' => $quote->items_count ?? $quote->items()->count(),
            'converted_order_id' => $quote->converted_order_id,
        ];
    }

    public function show( Quote $quote )
    {
        $quote->load( [ 'items', 'customer', 'author', 'deliveryNotes' ] );

        $invoice = $quote->converted_order_id ? Invoice::where( 'order_id', $quote->converted_order_id )->first() : null;

        return array_merge( $this->summary( $quote ), [
            'customer' => [
                'id' => $quote->customer_id,
                'name' => $this->catalog->customerName( $quote->customer ),
                'phone' => $quote->customer->phone ?? null,
                'email' => $quote->customer->email ?? null,
            ],
            'discount_type' => $quote->discount_type,
            'discount_value' => (float) $quote->discount_value,
            'discount_amount' => (float) $quote->discount_amount,
            'subtotal' => (float) $quote->subtotal,
            'tax_rate' => (float) $quote->tax_rate,
            'tax_amount' => (float) $quote->tax_amount,
            'notes' => $quote->notes,
            'terms' => $quote->terms,
            'author' => $quote->author->username ?? null,
            'editable' => $quote->isEditable(),
            'sent_at' => optional( $quote->sent_at )->toDateTimeString(),
            'accepted_at' => optional( $quote->accepted_at )->toDateTimeString(),
            'refused_at' => optional( $quote->refused_at )->toDateTimeString(),
            'created_at' => optional( $quote->created_at )->toDateTimeString(),
            'items' => $quote->items->map( fn( $item ) => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'unit_quantity_id' => $item->unit_quantity_id,
                'unit_id' => $item->unit_id,
                'name' => $item->name,
                'sku' => $item->sku,
                'unit_name' => $item->unit_name,
                'quantity' => (float) $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'discount_percentage' => (float) $item->discount_percentage,
                'total' => (float) $item->total,
            ] ),
            'delivery' => $this->deliveries->remainingForQuote( $quote ),
            'delivery_notes' => $quote->deliveryNotes->map( fn( $note ) => [
                'id' => $note->id,
                'code' => $note->code,
                'status' => $note->status,
                'delivery_date' => optional( $note->delivery_date )->toDateString(),
                'total' => (float) $note->total,
            ] ),
            'invoice' => $invoice ? [ 'order_id' => $invoice->order_id, 'number' => $invoice->number ] : null,
        ] );
    }

    public function store( Request $request )
    {
        $this->validateQuote( $request );
        $quote = $this->quotes->save( $request->all() );

        return $this->success( sprintf( __( 'Devis %s enregistré.' ), $quote->code ), [ 'id' => $quote->id, 'code' => $quote->code ] );
    }

    public function update( Request $request, Quote $quote )
    {
        $this->validateQuote( $request );
        $quote = $this->quotes->save( $request->all(), $quote );

        return $this->success( sprintf( __( 'Devis %s mis à jour.' ), $quote->code ), [ 'id' => $quote->id, 'code' => $quote->code ] );
    }

    protected function validateQuote( Request $request ): void
    {
        $request->validate( [
            'customer_id' => 'required|integer',
            'issue_date' => 'nullable|date',
            'valid_until' => 'nullable|date',
            'discount_type' => 'nullable|in:flat,percentage',
            'discount_value' => 'nullable|numeric|min:0',
            'items' => 'required|array|min:1',
            'items.*.quantity' => 'required|numeric|gt:0',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.discount_percentage' => 'nullable|numeric|min:0|max:100',
        ], [
            'customer_id.required' => __( 'Veuillez sélectionner un client.' ),
            'items.required' => __( 'Ajoutez au moins un produit.' ),
            'items.*.quantity.gt' => __( 'Les quantités doivent être supérieures à zéro.' ),
        ] );
    }

    public function status( Request $request, Quote $quote )
    {
        $request->validate( [ 'status' => 'required|string' ] );
        $this->quotes->setStatus( $quote, $request->input( 'status' ) );

        return $this->success( __( 'Statut du devis mis à jour.' ) );
    }

    public function duplicate( Quote $quote )
    {
        $copy = $this->quotes->duplicate( $quote );

        return $this->success( sprintf( __( 'Devis dupliqué : %s' ), $copy->code ), [ 'id' => $copy->id ] );
    }

    public function destroy( Quote $quote )
    {
        $this->quotes->delete( $quote );

        return $this->success( __( 'Devis supprimé.' ) );
    }

    public function convertToInvoice( Request $request, Quote $quote )
    {
        $request->validate( [
            'due_date' => 'nullable|date',
            'payments' => 'nullable|array',
            'payments.*.identifier' => 'required_with:payments|string',
            'payments.*.value' => 'required_with:payments|numeric|min:0',
        ] );

        $invoice = $this->invoices->createFromQuote( $quote, array_filter( [
            'due_date' => $request->input( 'due_date' ),
            'payments' => $request->input( 'payments', [] ),
        ], fn( $value ) => $value !== null ) );

        return $this->success( sprintf( __( 'Facture %s créée depuis le devis %s.' ), $invoice->number, $quote->code ), [
            'order_id' => $invoice->order_id,
            'number' => $invoice->number,
        ] );
    }
}
