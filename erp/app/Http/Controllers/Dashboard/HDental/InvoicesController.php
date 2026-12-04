<?php

namespace App\Http\Controllers\Dashboard\HDental;

use App\Http\Controllers\DashboardController;
use App\Models\HDental\DeliveryNote;
use App\Models\HDental\Invoice;
use App\Models\HDental\SaleReturn;
use App\Models\HDental\PaymentDetail;
use App\Models\HDental\Quote;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\PaymentType;
use App\Services\HDental\CatalogService;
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
            'issue_date' => Carbon::parse( $order->created_at )->toDateString(),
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
        $order->load( [ 'products.unit', 'payments', 'customer', 'user' ] );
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
            ],
            'subtotal' => (float) $order->subtotal,
            'discount' => (float) $order->discount,
            'discount_type' => $order->discount_type,
            'discount_percentage' => (float) $order->discount_percentage,
            'tax' => app( \App\Services\HDental\DocumentCalculator::class )->taxBreakdown( (float) $order->total ),
            'notes' => $invoice->notes ?? $order->note,
            'author' => $order->user->username ?? null,
            'items' => $order->products->map( fn( $product ) => [
                'id' => $product->id,
                'product_id' => $product->product_id,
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
