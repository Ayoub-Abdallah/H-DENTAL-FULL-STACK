<?php

namespace App\Http\Controllers\Dashboard\HDental;

use App\Exceptions\NotAllowedException;
use App\Http\Controllers\DashboardController;
use App\Models\HDental\DeliveryNote;
use App\Models\HDental\DocumentRevision;
use App\Models\HDental\Invoice;
use App\Models\HDental\SaleReturn;
use App\Models\HDental\PaymentDetail;
use App\Models\HDental\Quote;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\PaymentType;
use App\Models\ProductUnitQuantity;
use App\Services\HDental\CatalogService;
use App\Services\HDental\InvoiceRevisionService;
use App\Services\HDental\InvoiceService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InvoicesController extends DashboardController
{
    use Concerns;

    public function __construct(
        protected InvoiceService $invoices,
        protected CatalogService $catalog,
        protected InvoiceRevisionService $revisions,
    ) {
        // ...
    }

    public function index( Request $request )
    {
        $today = Carbon::parse( ns()->date->toDateString() )->toDateString();
        $scope = $request->query( 'scope', 'invoices' );

        $query = Order::query()
            ->with( [ 'customer' ] )
            ->select( 'nexopos_orders.*', 'inv.number as invoice_number', 'inv.due_date as invoice_due_date', 'inv.source_type as invoice_source' )
            ->selectRaw( '(SELECT COALESCE(SUM(p.value), 0) FROM nexopos_orders_payments p WHERE p.order_id = nexopos_orders.id) as paid_amount' )
            ->leftJoin( 'hdental_invoices as inv', 'inv.order_id', '=', 'nexopos_orders.id' )
            ->where( 'nexopos_orders.payment_status', '<>', Order::PAYMENT_HOLD );

        if ( $scope === 'invoices' ) {
            $query->whereNotNull( 'inv.id' );
        } elseif ( $scope === 'sales' ) {
            $query->whereNull( 'inv.id' );
        }

        if ( $search = trim( (string) $request->query( 'search' ) ) ) {
            $query->where( function ( $q ) use ( $search ) {
                $q->where( 'inv.number', 'like', "%{$search}%" )
                    ->orWhere( 'nexopos_orders.code', 'like', "%{$search}%" )
                    ->orWhereHas( 'customer', fn( $c ) => $c->where( 'first_name', 'like', "%{$search}%" )->orWhere( 'last_name', 'like', "%{$search}%" ) );
            } );
        }

        if ( $customerId = $request->query( 'customer_id' ) ) {
            $query->where( 'nexopos_orders.customer_id', $customerId );
        }

        if ( $from = $request->query( 'from' ) ) {
            $query->where( 'nexopos_orders.created_at', '>=', Carbon::parse( $from )->startOfDay() );
        }

        if ( $to = $request->query( 'to' ) ) {
            $query->where( 'nexopos_orders.created_at', '<=', Carbon::parse( $to )->endOfDay() );
        }

        $dueExpression = 'COALESCE(inv.due_date, DATE(nexopos_orders.final_payment_date))';
        $open = [ Order::PAYMENT_UNPAID, Order::PAYMENT_PARTIALLY, Order::PAYMENT_DUE, Order::PAYMENT_PARTIALLY_DUE ];

        switch ( $request->query( 'status' ) ) {
            case 'paid':
                $query->where( 'nexopos_orders.payment_status', Order::PAYMENT_PAID );
                break;
            case 'partially_paid':
                $query->whereIn( 'nexopos_orders.payment_status', [ Order::PAYMENT_PARTIALLY ] )
                    ->where( fn( $q ) => $q->whereRaw( "{$dueExpression} IS NULL" )->orWhereRaw( "{$dueExpression} >= ?", [ $today ] ) );
                break;
            case 'issued':
                $query->whereIn( 'nexopos_orders.payment_status', [ Order::PAYMENT_UNPAID ] )
                    ->where( fn( $q ) => $q->whereRaw( "{$dueExpression} IS NULL" )->orWhereRaw( "{$dueExpression} >= ?", [ $today ] ) );
                break;
            case 'overdue':
                $query->whereIn( 'nexopos_orders.payment_status', $open )->whereRaw( "{$dueExpression} < ?", [ $today ] );
                break;
            case 'unpaid':
                $query->whereIn( 'nexopos_orders.payment_status', $open );
                break;
            case 'void':
                $query->where( 'nexopos_orders.payment_status', Order::PAYMENT_VOID );
                break;
        }

        $summaryQuery = Order::query()
            ->leftJoin( 'hdental_invoices as inv', 'inv.order_id', '=', 'nexopos_orders.id' )
            ->when( $scope === 'invoices', fn( $q ) => $q->whereNotNull( 'inv.id' ) )
            ->when( $scope === 'sales', fn( $q ) => $q->whereNull( 'inv.id' ) )
            ->whereNotIn( 'nexopos_orders.payment_status', [ Order::PAYMENT_HOLD, Order::PAYMENT_VOID ] );

        $totals = [
            'invoiced' => (float) ( clone $summaryQuery )->sum( 'nexopos_orders.total' ),
            'paid' => (float) OrderPayment::whereIn( 'order_id', ( clone $summaryQuery )->select( 'nexopos_orders.id' ) )->sum( 'value' ),
            'overdue_count' => ( clone $summaryQuery )->whereIn( 'nexopos_orders.payment_status', $open )->whereRaw( "{$dueExpression} < ?", [ $today ] )->count(),
        ];
        $totals[ 'due' ] = max( 0, $totals[ 'invoiced' ] - $totals[ 'paid' ] );

        return $this->paginated(
            $query->orderByDesc( 'nexopos_orders.created_at' )->paginate( (int) $request->query( 'per_page', 15 ) ),
            fn( Order $order ) => $this->summary( $order ),
            [ 'totals' => $totals ]
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function summary( Order $order, ?Invoice $invoice = null ): array
    {
        $invoice = $invoice ?? ( $order->invoice_number ? null : Invoice::where( 'order_id', $order->id )->first() );
        $number = $invoice->number ?? $order->invoice_number ?? null;
        $dueDate = $invoice?->due_date?->toDateString() ?? $order->invoice_due_date ?? ( $order->final_payment_date ? Carbon::parse( $order->final_payment_date )->toDateString() : null );
        $paid = ( isset( $order->paid_amount ) ? (float) $order->paid_amount : (float) $order->payments()->sum( 'value' ) )
            - (float) SaleReturn::where( 'order_id', $order->id )->sum( 'refunded_amount' );

        $statusInvoice = $invoice ?? ( $number ? new Invoice( [ 'due_date' => $dueDate ] ) : null );

        return [
            'id' => $order->id,
            'number' => $number,
            'code' => $order->code,
            'is_invoice' => $number !== null,
            'source' => $invoice->source_type ?? $order->invoice_source ?? null,
            'customer' => [ 'id' => $order->customer_id, 'name' => $this->catalog->customerName( $order->customer ) ],
            'issue_date' => $invoice?->issue_date?->toDateString() ?? Carbon::parse( $order->created_at )->toDateString(),
            'created_at' => Carbon::parse( $order->created_at )->toDateTimeString(),
            'due_date' => $dueDate,
            'total' => (float) $order->total,
            'paid' => $paid,
            'due' => max( 0, round( (float) $order->total - $paid, 2 ) ),
            'payment_status' => $order->payment_status,
            'status' => $this->invoices->statusFor( $order, $statusInvoice ),
        ];
    }

    public function show( Order $order )
    {
        $order->load( [ 'products.unit', 'products.product', 'payments', 'customer', 'user' ] );
        $invoice = Invoice::where( 'order_id', $order->id )->first();

        $details = PaymentDetail::whereIn( 'payment_id', $order->payments->pluck( 'id' ) )->get()->keyBy( 'payment_id' );
        $types = PaymentType::pluck( 'label', 'identifier' );

        $sourceQuote = $invoice && $invoice->source_type === Invoice::SOURCE_QUOTE ? Quote::find( $invoice->source_id ) : null;
        $deliveryNotes = DeliveryNote::where( 'invoiced_order_id', $order->id )->orWhere( 'order_id', $order->id )->get();

        return array_merge( $this->summary( $order, $invoice ), [
            'customer' => [
                'id' => $order->customer_id,
                'name' => $this->catalog->customerName( $order->customer ),
                'phone' => $order->customer->phone ?? null,
                'email' => $order->customer->email ?? null,
                'owed_amount' => (float) ( $order->customer->owed_amount ?? 0 ),
                'walk_in' => ! $order->customer || str_starts_with( (string) $order->customer->email, 'comptoir@' ),
            ],
            'subtotal' => (float) $order->subtotal,
            'discount' => (float) $order->discount,
            'discount_type' => $order->discount_type,
            'discount_percentage' => (float) $order->discount_percentage,
            'tax' => app( \App\Services\HDental\DocumentCalculator::class )->taxBreakdown( (float) $order->total ),
            'notes' => $invoice->notes ?? $order->note,
            'author' => $order->user->username ?? null,
            'shipping' => (float) $order->shipping,
            'editable' => $invoice instanceof Invoice && $this->isEditable( $order ),
            'can_edit' => ns()->allowedTo( 'hdental.update.invoices' ),
            'can_return' => ns()->allowedTo( 'hdental.return.sales' ) && ! in_array( $order->payment_status, [ Order::PAYMENT_VOID, Order::PAYMENT_REFUNDED, Order::PAYMENT_HOLD ] ),
            'can_cancel' => ns()->allowedTo( 'hdental.void.sales' ) && ! in_array( $order->payment_status, [ Order::PAYMENT_VOID, Order::PAYMENT_HOLD ] ),
            'voidance_reason' => $order->payment_status === Order::PAYMENT_VOID ? $order->voidance_reason : null,
            'revisions' => $invoice ? $this->history( DocumentRevision::TYPE_INVOICE, $invoice->id ) : [],
            'avoirs' => SaleReturn::where( 'order_id', $order->id )->orderBy( 'id' )->get()->map( fn( SaleReturn $return ) => [
                'number' => $return->number,
                'amount' => (float) $return->refunded_amount,
                'method' => $return->refund_method,
                'label' => $types[ $return->refund_method ] ?? $return->refund_method,
                'reason' => $return->reason,
                'date' => optional( $return->created_at )->toDateString(),
            ] ),
            'items' => $order->products->map( fn( $product ) => [
                'id' => $product->id,
                'order_product_id' => $product->id,
                'product_id' => $product->product_id,
                'unit_id' => $product->unit_id,
                'unit_quantity_id' => $product->unit_quantity_id,
                'sku' => $product->product->sku ?? null,
                'stock' => (float) ProductUnitQuantity::where( 'product_id', $product->product_id )->where( 'unit_id', $product->unit_id )->value( 'quantity' ),
                'name' => $product->name,
                'unit_name' => $product->unit_name ?? ( $product->unit->name ?? null ),
                'quantity' => (float) $product->quantity,
                'unit_price' => (float) $product->unit_price,
                'discount_percentage' => (float) $product->discount_percentage,
                'discount' => (float) $product->discount,
                'total' => (float) $product->total_price,
            ] ),
            'payments' => $order->payments->sortBy( 'id' )->values()->map( fn( OrderPayment $payment ) => [
                'id' => $payment->id,
                'identifier' => $payment->identifier,
                'label' => $types[ $payment->identifier ] ?? $payment->identifier,
                'value' => (float) $payment->value,
                'date' => optional( $details->get( $payment->id )?->payment_date )->toDateString() ?? Carbon::parse( $payment->created_at )->toDateString(),
                'receipt_number' => $details->get( $payment->id )->receipt_number ?? null,
                'reference' => $details->get( $payment->id )->reference ?? null,
                'bank' => $details->get( $payment->id )->bank ?? null,
            ] ),
            'source_quote' => $sourceQuote ? [ 'id' => $sourceQuote->id, 'code' => $sourceQuote->code ] : null,
            'delivery_notes' => $deliveryNotes->map( fn( $note ) => [
                'id' => $note->id,
                'code' => $note->code,
                'status' => $note->status,
                'delivery_date' => optional( $note->delivery_date )->toDateString(),
            ] ),
        ] );
    }

    /**
     * What an edit would change before it is saved (totals, amount to give back, delivery notes).
     */
    public function revisionPreview( Request $request, Order $order )
    {
        $this->validateRevision( $request, false );

        return $this->revisions->preview( $this->invoiceOf( $order ), $request->all() );
    }

    public function revise( Request $request, Order $order )
    {
        $this->validateRevision( $request, true );

        $invoice = $this->invoiceOf( $order );
        $revision = $this->revisions->revise( $invoice, $request->all() );

        $message = sprintf( __( 'Facture %s modifiée.' ), $invoice->number );

        if ( ! empty( $revision->linked[ 'delivery_notes' ] ) ) {
            $message .= ' ' . sprintf( __( 'Bons de livraison mis à jour : %s.' ), implode( ', ', $revision->linked[ 'delivery_notes' ] ) );
        }

        if ( $revision->refunded_amount > 0 ) {
            $message .= ' ' . sprintf(
                $revision->refund_method === OrderPayment::PAYMENT_ACCOUNT ? __( '%s gardés en avoir sur le compte du client.' ) : __( '%s à rembourser au client.' ),
                ns()->currency->define( $revision->refunded_amount )->format()
            );
        }

        return $this->success( $message, [ 'order_id' => $order->id, 'revision' => $revision->revision ] );
    }

    /**
     * Products returned by the customer (same rules as a return on the sale).
     */
    public function storeReturn( Request $request, Order $order )
    {
        $request->validate( [
            'lines' => 'required|array|min:1',
            'lines.*.order_product_id' => 'required|integer',
            'lines.*.quantity' => 'required|numeric|min:0',
            'lines.*.condition' => 'nullable|in:unspoiled,damaged',
            'refund_method' => 'nullable|string',
            'reason' => 'nullable|string|max:500',
        ], [ 'lines.required' => __( 'Indiquez au moins une quantité à retourner.' ) ] );

        $return = app( \App\Services\HDental\SalesService::class )->returnProducts( $order, $request->all() );

        return $this->success( sprintf( __( 'Retour %s enregistré.' ), $return->number ), [
            'id' => $return->id,
            'number' => $return->number,
            'returned_value' => $return->returned_value,
            'refunded_amount' => $return->refunded_amount,
        ] );
    }

    public function cancelPreview( Order $order )
    {
        return app( \App\Services\HDental\SaleCancellationService::class )->preview( $order );
    }

    public function cancel( Request $request, Order $order )
    {
        $data = $request->validate( [
            'reason' => 'required|string|min:3|max:500',
            'give_back' => 'nullable|in:refund,credit',
            'refund_method' => 'nullable|string',
        ], [ 'reason.required' => __( 'Le motif d\'annulation est obligatoire.' ), 'reason.min' => __( 'Précisez le motif d\'annulation.' ) ] );

        $result = app( \App\Services\HDental\SaleCancellationService::class )->cancel( $order, $data );
        $label = Invoice::where( 'order_id', $order->id )->value( 'number' ) ?? $order->code;

        return $this->success( SalesController::cancellationMessage( sprintf( __( 'Facture %s annulée, produits remis en stock.' ), $label ), $result ), $result );
    }

    protected function isEditable( Order $order ): bool
    {
        try {
            $this->revisions->assertEditable( $order );

            return true;
        } catch ( NotAllowedException ) {
            return false;
        }
    }

    protected function invoiceOf( Order $order ): Invoice
    {
        $invoice = Invoice::where( 'order_id', $order->id )->first();

        if ( ! $invoice instanceof Invoice ) {
            throw new NotAllowedException( __( 'Cette vente n\'a pas encore de facture : générez-la d\'abord.' ) );
        }

        return $invoice;
    }

    protected function validateRevision( Request $request, bool $saving ): void
    {
        $request->validate( array_filter( [
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|integer',
            'items.*.quantity' => 'required|numeric|min:0',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.discount_percentage' => 'nullable|numeric|min:0|max:100',
            'discount_type' => 'nullable|in:percentage,flat',
            'discount_value' => 'nullable|numeric|min:0',
            'shipping' => 'nullable|numeric|min:0',
            'issue_date' => 'nullable|date',
            'due_date' => 'nullable|date',
            'reason' => $saving ? 'required|string|min:3|max:500' : null,
            'give_back' => 'nullable|in:refund,credit',
            'refund_method' => 'nullable|string',
        ] ), [
            'items.required' => __( 'La facture doit contenir au moins une ligne.' ),
            'items.*.product_id.required' => __( 'Chaque ligne doit être liée à un produit du catalogue.' ),
            'reason.required' => __( 'Indiquez le motif de la modification.' ),
            'reason.min' => __( 'Indiquez le motif de la modification.' ),
        ] );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function history( string $type, int $documentId ): array
    {
        return DocumentRevision::with( 'author' )
            ->where( 'document_type', $type )
            ->where( 'document_id', $documentId )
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
                'refunded_amount' => $revision->refunded_amount,
                'refund_method' => $revision->refund_method,
                'linked' => $revision->linked ?? [],
                'before' => $revision->before,
                'after' => $revision->after,
            ] )
            ->toArray();
    }

    public function store( Request $request )
    {
        $request->validate( [
            'customer_id' => 'required|integer',
            'issue_date' => 'nullable|date',
            'due_date' => 'nullable|date',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|integer',
            'items.*.quantity' => 'required|numeric|gt:0',
            'items.*.unit_price' => 'required|numeric|min:0',
            'payments' => 'nullable|array',
        ], [
            'customer_id.required' => __( 'Veuillez sélectionner un client.' ),
            'items.*.product_id.required' => __( 'Chaque ligne doit être liée à un produit du catalogue.' ),
        ] );

        if ( $quoteId = $request->input( 'quote_id' ) ) {
            $quote = Quote::findOrFail( $quoteId );
            $invoice = $this->invoices->createFromQuote( $quote, $request->except( [ 'quote_id' ] ) );
        } else {
            $invoice = $this->invoices->create( $request->all() );
        }

        return $this->success( sprintf( __( 'Facture %s émise.' ), $invoice->number ), [ 'order_id' => $invoice->order_id, 'number' => $invoice->number ] );
    }

    public function register( Order $order )
    {
        $invoice = $this->invoices->registerOrder( $order );

        return $this->success( sprintf( __( 'Facture %s générée.' ), $invoice->number ), [ 'order_id' => $order->id, 'number' => $invoice->number ] );
    }

    public function addPayment( Request $request, Order $order )
    {
        $request->validate( [
            'identifier' => 'required|string',
            'value' => 'required|numeric|gt:0',
            'payment_date' => 'nullable|date',
            'reference' => 'nullable|string|max:120',
            'bank' => 'nullable|string|max:120',
        ], [
            'value.gt' => __( 'Le montant doit être supérieur à zéro.' ),
        ] );

        $detail = $this->invoices->addPayment( $order, $request->only( [ 'identifier', 'value', 'payment_date', 'reference', 'bank', 'note' ] ) );

        return $this->success( sprintf( __( 'Paiement enregistré (reçu %s).' ), $detail->receipt_number ), [
            'payment_id' => $detail->payment_id,
            'receipt_number' => $detail->receipt_number,
        ] );
    }

    public function payments( Request $request )
    {
        $query = OrderPayment::query()
            ->with( [ 'order.customer' ] )
            ->leftJoin( 'hdental_payment_details as d', 'd.payment_id', '=', 'nexopos_orders_payments.id' )
            ->leftJoin( 'hdental_invoices as inv', 'inv.order_id', '=', 'nexopos_orders_payments.order_id' )
            ->select( 'nexopos_orders_payments.*', 'd.receipt_number', 'd.reference', 'd.bank', 'd.payment_date', 'inv.number as invoice_number' );

        if ( $search = trim( (string) $request->query( 'search' ) ) ) {
            $query->where( function ( $q ) use ( $search ) {
                $q->where( 'd.receipt_number', 'like', "%{$search}%" )
                    ->orWhere( 'd.reference', 'like', "%{$search}%" )
                    ->orWhere( 'inv.number', 'like', "%{$search}%" )
                    ->orWhereHas( 'order.customer', fn( $c ) => $c->where( 'first_name', 'like', "%{$search}%" )->orWhere( 'last_name', 'like', "%{$search}%" ) );
            } );
        }

        if ( $identifier = $request->query( 'identifier' ) ) {
            $query->where( 'nexopos_orders_payments.identifier', $identifier );
        }

        if ( $from = $request->query( 'from' ) ) {
            $query->where( 'nexopos_orders_payments.created_at', '>=', Carbon::parse( $from )->startOfDay() );
        }

        if ( $to = $request->query( 'to' ) ) {
            $query->where( 'nexopos_orders_payments.created_at', '<=', Carbon::parse( $to )->endOfDay() );
        }

        $types = PaymentType::pluck( 'label', 'identifier' );

        $byType = ( clone $query )->reorder()->getQuery();
        $totals = DB::table( DB::raw( '(' . $byType->toSql() . ') as t' ) )
            ->mergeBindings( $byType )
            ->selectRaw( 'identifier, SUM(value) as total, COUNT(*) as count' )
            ->groupBy( 'identifier' )
            ->get()
            ->map( fn( $row ) => [ 'identifier' => $row->identifier, 'label' => $types[ $row->identifier ] ?? $row->identifier, 'total' => (float) $row->total, 'count' => (int) $row->count ] );

        return $this->paginated(
            $query->orderByDesc( 'nexopos_orders_payments.created_at' )->paginate( (int) $request->query( 'per_page', 20 ) ),
            fn( OrderPayment $payment ) => [
                'id' => $payment->id,
                'order_id' => $payment->order_id,
                'receipt_number' => $payment->receipt_number,
                'invoice_number' => $payment->invoice_number ?? ( $payment->order->code ?? null ),
                'customer' => $this->catalog->customerName( $payment->order?->customer ),
                'identifier' => $payment->identifier,
                'label' => $types[ $payment->identifier ] ?? $payment->identifier,
                'value' => (float) $payment->value,
                'reference' => $payment->reference,
                'bank' => $payment->bank,
                'date' => $payment->payment_date ?? Carbon::parse( $payment->created_at )->toDateString(),
            ],
            [ 'totals' => $totals ]
        );
    }
}
