<?php

namespace App\Services\HDental;

use App\Exceptions\NotAllowedException;
use App\Models\HDental\Invoice;
use App\Models\HDental\PaymentDetail;
use App\Models\HDental\SaleReturn;
use App\Models\Order;
use App\Models\CustomerAccountHistory;
use App\Models\OrderPayment;
use App\Models\OrderProduct;
use App\Models\OrderProductRefund;
use App\Models\PaymentType;
use App\Models\User;
use App\Services\OrdersService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Ventes (comptoir et facturées): suivi du jour, retours produits et annulations.
 */
class SalesService
{
    public function __construct(
        protected OrdersService $orders,
        protected InvoiceService $invoices,
        protected CatalogService $catalog,
        protected SequenceService $sequences,
        protected ActivityLogger $logger,
    ) {
        // ...
    }

    /**
     * Sellers only see their own sales unless they may read every order.
     */
    public function canReadAll(): bool
    {
        return Gate::any( [ 'nexopos.pos.read-all-orders', 'hdental.manage.company' ] );
    }

    /**
     * @param  array<string, mixed> $filters
     * @return array{0: Carbon, 1: Carbon}
     */
    public function period( array $filters ): array
    {
        $from = ! empty( $filters[ 'from' ] ) ? Carbon::parse( $filters[ 'from' ] ) : ns()->date->copy();
        $to = ! empty( $filters[ 'to' ] ) ? Carbon::parse( $filters[ 'to' ] ) : $from->copy();

        if ( $to->lessThan( $from ) ) {
            [ $from, $to ] = [ $to, $from ];
        }

        return [ $from->copy()->startOfDay(), $to->copy()->endOfDay() ];
    }

    /**
     * @param array<string, mixed> $filters
     */
    public function query( array $filters ): Builder
    {
        [ $from, $to ] = $this->period( $filters );

        $query = Order::query()
            ->whereBetween( 'created_at', [ $from->toDateTimeString(), $to->toDateTimeString() ] )
            ->where( 'payment_status', '<>', Order::PAYMENT_HOLD );

        if ( ! $this->canReadAll() ) {
            $query->where( 'author_id', Auth::id() );
        } elseif ( ! empty( $filters[ 'author_id' ] ) ) {
            $query->where( 'author_id', (int) $filters[ 'author_id' ] );
        }

        if ( ! empty( $filters[ 'search' ] ) ) {
            $term = trim( (string) $filters[ 'search' ] );
            $query->where( function ( Builder $query ) use ( $term ) {
                $query->where( 'code', 'like', '%' . $term . '%' )
                    ->orWhereHas( 'customer', function ( Builder $customer ) use ( $term ) {
                        $customer->where( 'first_name', 'like', '%' . $term . '%' )
                            ->orWhere( 'last_name', 'like', '%' . $term . '%' )
                            ->orWhere( 'phone', 'like', '%' . $term . '%' );
                    } )
                    ->orWhereIn( 'id', Invoice::where( 'number', 'like', '%' . $term . '%' )->select( 'order_id' ) );
            } );
        }

        switch ( $filters[ 'status' ] ?? '' ) {
            case 'paid':
                $query->whereIn( 'payment_status', [ Order::PAYMENT_PAID, Order::PAYMENT_PARTIALLY_REFUNDED ] );
                break;
            case 'due':
                $query->whereIn( 'payment_status', [ Order::PAYMENT_UNPAID, Order::PAYMENT_PARTIALLY, Order::PAYMENT_DUE, Order::PAYMENT_PARTIALLY_DUE ] );
                break;
            case 'returns':
                $query->whereIn( 'id', SaleReturn::select( 'order_id' ) );
                break;
            case 'void':
                $query->where( 'payment_status', Order::PAYMENT_VOID );
                break;
        }

        if ( ! empty( $filters[ 'payment' ] ) ) {
            $query->whereHas( 'payments', fn( Builder $payment ) => $payment->where( 'identifier', $filters[ 'payment' ] ) );
        }

        if ( ( $filters[ 'type' ] ?? '' ) === 'invoice' ) {
            $query->whereIn( 'id', Invoice::select( 'order_id' ) );
        } elseif ( ( $filters[ 'type' ] ?? '' ) === 'counter' ) {
            $query->whereNotIn( 'id', Invoice::where( 'source', '<>', Invoice::SOURCE_POS )->select( 'order_id' ) );
        }

        return $query;
    }

    /**
     * @param  array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function list( array $filters, int $perPage = 20 ): array
    {
        $paginator = $this->query( $filters )
            ->with( [ 'customer', 'user', 'payments' ] )
            ->withCount( 'products' )
            ->orderByDesc( 'created_at' )
            ->orderByDesc( 'id' )
            ->paginate( $perPage );

        $orderIds = collect( $paginator->items() )->pluck( 'id' );
        $context = $this->context( $orderIds );

        return [
            'data' => collect( $paginator->items() )->map( fn( Order $order ) => $this->row( $order, $context ) )->values(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ];
    }

    /**
     * Invoices and returns of a batch of orders, loaded once.
     *
     * @param  Collection<int, int>  $orderIds
     * @return array<string, Collection>
     */
    protected function context( Collection $orderIds ): array
    {
        return [
            'invoices' => Invoice::whereIn( 'order_id', $orderIds )->get()->keyBy( 'order_id' ),
            'returns' => SaleReturn::whereIn( 'order_id', $orderIds )->get()->groupBy( 'order_id' ),
            'payment_labels' => PaymentType::pluck( 'label', 'identifier' ),
        ];
    }

    /**
     * @param  array<string, Collection> $context
     * @return array<string, mixed>
     */
    public function row( Order $order, array $context ): array
    {
        $invoice = $context[ 'invoices' ]->get( $order->id );
        $returns = $context[ 'returns' ]->get( $order->id, collect() );
        $refunded = (float) $returns->sum( 'refunded_amount' );
        $paid = round( (float) $order->payments->sum( 'value' ) - $refunded, 2 );
        $total = (float) $order->total;

        return [
            'id' => $order->id,
            'code' => $order->code,
            'created_at' => $this->stamp( $order->created_at ),
            'customer' => [
                'id' => $order->customer_id,
                'name' => $this->catalog->customerName( $order->customer ),
                'phone' => $order->customer?->phone,
                'walk_in' => (int) $order->customer_id === (int) ns()->option->get( 'ns_customers_default' ),
            ],
            'author' => $order->user ? ( trim( ( $order->user->first_name ?? '' ) . ' ' . ( $order->user->last_name ?? '' ) ) ?: $order->user->username ) : '—',
            'items_count' => (int) ( $order->products_count ?? 0 ),
            'total' => $total,
            'paid' => $paid,
            'due' => max( 0, round( $total - $paid, 2 ) ),
            'returned_value' => (float) $returns->sum( 'returned_value' ),
            'returns_count' => $returns->count(),
            'status' => $this->statusFor( $order, $total, $paid ),
            'payment_methods' => $order->payments->pluck( 'identifier' )->unique()->map( fn( $identifier ) => $context[ 'payment_labels' ][ $identifier ] ?? $identifier )->values(),
            'invoice_number' => $invoice?->number,
            'invoice_source' => $invoice?->source,
        ];
    }

    public function statusFor( Order $order, float $total, float $paid ): string
    {
        if ( $order->payment_status === Order::PAYMENT_VOID ) {
            return 'void';
        }

        if ( $order->payment_status === Order::PAYMENT_REFUNDED || ( $total <= 0.009 && $order->refunds()->exists() ) ) {
            return 'refunded';
        }

        if ( $paid >= $total - 0.01 ) {
            return 'paid';
        }

        return $paid > 0.009 ? 'partial' : 'unpaid';
    }

    /**
     * Totals of the period: revenue, collected amounts per payment method,
     * returns and per-seller breakdown.
     *
     * @param  array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function summary( array $filters ): array
    {
        [ $from, $to ] = $this->period( $filters );
        $base = $this->query( array_merge( $filters, [ 'status' => '' ] ) );

        $orders = ( clone $base )->where( 'payment_status', '<>', Order::PAYMENT_VOID )
            ->get( [ 'id', 'total', 'author_id', 'created_at' ] );
        $orderIds = $orders->pluck( 'id' );
        $voidCount = ( clone $base )->where( 'payment_status', Order::PAYMENT_VOID )->count();

        $returns = SaleReturn::whereIn( 'order_id', $orderIds )->get();
        $refunded = (float) $returns->sum( 'refunded_amount' );

        $payments = OrderPayment::whereIn( 'order_id', $orderIds )
            ->select( 'identifier', DB::raw( 'SUM(value) as amount' ), DB::raw( 'COUNT(*) as count' ) )
            ->groupBy( 'identifier' )
            ->get();
        $labels = PaymentType::pluck( 'label', 'identifier' );
        $collected = (float) $payments->sum( 'amount' );
        $revenue = (float) $orders->sum( 'total' );

        $sellers = $orders->groupBy( 'author_id' )->map( function ( Collection $group, $authorId ) {
            $user = User::find( $authorId );

            return [
                'id' => (int) $authorId,
                'name' => $user ? ( trim( ( $user->first_name ?? '' ) . ' ' . ( $user->last_name ?? '' ) ) ?: $user->username ) : '—',
                'count' => $group->count(),
                'total' => round( (float) $group->sum( 'total' ), 2 ),
            ];
        } )->sortByDesc( 'total' )->values();

        $hourly = [];
        if ( $from->isSameDay( $to ) ) {
            for ( $hour = 7; $hour <= 20; $hour++ ) {
                $hourly[ $hour ] = 0;
            }
            foreach ( $orders as $order ) {
                $hour = (int) Carbon::parse( $order->created_at )->format( 'G' );
                $hourly[ $hour ] = round( ( $hourly[ $hour ] ?? 0 ) + (float) $order->total, 2 );
            }
            ksort( $hourly );
        }

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'count' => $orders->count(),
            'void_count' => $voidCount,
            'revenue' => round( $revenue, 2 ),
            'collected' => round( $collected - $refunded, 2 ),
            'due' => round( max( 0, $revenue - ( $collected - $refunded ) ), 2 ),
            'average' => $orders->count() > 0 ? round( $revenue / $orders->count(), 2 ) : 0,
            'returns_count' => $returns->count(),
            'returns_value' => round( (float) $returns->sum( 'returned_value' ), 2 ),
            'refunded' => round( $refunded, 2 ),
            'payments' => $payments->map( fn( $payment ) => [
                'identifier' => $payment->identifier,
                'label' => $labels[ $payment->identifier ] ?? $payment->identifier,
                'amount' => round( (float) $payment->amount, 2 ),
                'count' => (int) $payment->count,
            ] )->sortByDesc( 'amount' )->values(),
            'sellers' => $sellers,
            'hourly' => collect( $hourly )->map( fn( $value, $hour ) => [ 'hour' => (int) $hour, 'total' => $value ] )->values(),
        ];
    }

    /**
     * Full sale record for the detail panel.
     *
     * @return array<string, mixed>
     */
    public function detail( Order $order ): array
    {
        $this->assertVisible( $order );

        $order->load( [ 'customer', 'user', 'payments', 'products.unit' ] );
        $context = $this->context( collect( [ $order->id ] ) );
        $row = $this->row( $order, $context );

        $refundedQuantities = OrderProductRefund::where( 'order_id', $order->id )
            ->select( 'order_product_id', DB::raw( 'SUM(quantity) as quantity' ) )
            ->groupBy( 'order_product_id' )
            ->pluck( 'quantity', 'order_product_id' );

        $details = PaymentDetail::whereIn( 'payment_id', $order->payments->pluck( 'id' ) )->get()->keyBy( 'payment_id' );
        $labels = $context[ 'payment_labels' ];

        return array_merge( $row, [
            'note' => $order->note,
            'subtotal' => (float) $order->subtotal,
            'discount' => (float) $order->discount,
            'change' => $context[ 'returns' ]->get( $order->id, collect() )->isEmpty() ? max( 0, (float) $order->change ) : 0,
            'voidance_reason' => $order->voidance_reason,
            'lines' => $order->products->map( function ( OrderProduct $product ) use ( $refundedQuantities ) {
                $quantity = (float) $product->quantity;
                $returned = (float) ( $refundedQuantities[ $product->id ] ?? 0 );

                return [
                    'id' => $product->id,
                    'product_id' => $product->product_id,
                    'unit_quantity_id' => $product->unit_quantity_id,
                    'unit_id' => $product->unit_id,
                    'name' => $product->name,
                    'unit' => $product->unit->name ?? '',
                    'quantity' => $quantity,
                    'returned_quantity' => $returned,
                    'sold_quantity' => $quantity + $returned,
                    'unit_price' => (float) $product->unit_price,
                    'discount' => (float) $product->discount,
                    'total' => (float) $product->total_price,
                    'unit_value' => $quantity > 0 ? round( (float) $product->total_price / $quantity, 2 ) : (float) $product->unit_price,
                ];
            } )->values(),
            'payments' => $order->payments->map( fn( OrderPayment $payment ) => [
                'id' => $payment->id,
                'identifier' => $payment->identifier,
                'label' => $labels[ $payment->identifier ] ?? $payment->identifier,
                'value' => (float) $payment->value,
                'date' => $this->stamp( $payment->created_at ),
                'receipt_number' => $details->get( $payment->id )?->receipt_number,
                'reference' => $details->get( $payment->id )?->reference,
            ] )->values(),
            'returns' => $context[ 'returns' ]->get( $order->id, collect() )->sortByDesc( 'id' )->map( fn( SaleReturn $return ) => [
                'id' => $return->id,
                'number' => $return->number,
                'date' => $this->stamp( $return->created_at ),
                'returned_value' => $return->returned_value,
                'refunded_amount' => $return->refunded_amount,
                'refund_method' => $return->refund_method ? ( $labels[ $return->refund_method ] ?? $return->refund_method ) : null,
                'reason' => $return->reason,
                'lines' => $return->lines,
            ] )->values(),
            'can' => [
                'return' => Gate::allows( 'hdental.return.sales' ) && ! in_array( $order->payment_status, [ Order::PAYMENT_VOID, Order::PAYMENT_REFUNDED ] ),
                'void' => Gate::allows( 'hdental.void.sales' ) && $order->payment_status !== Order::PAYMENT_VOID,
                'pay' => Gate::allows( 'nexopos.make-payment.orders' ) && $order->payment_status !== Order::PAYMENT_VOID && $row[ 'due' ] > 0.009,
                'invoice' => Gate::allows( 'hdental.create.invoices' ) && $row[ 'invoice_number' ] === null && $order->payment_status !== Order::PAYMENT_VOID,
            ],
        ] );
    }

    /**
     * Records a product return: stock goes back (unless damaged), the sale
     * total decreases and any amount already paid above the new total is
     * given back with the chosen method.
     *
     * @param array<string, mixed> $data
     */
    public function returnProducts( Order $order, array $data ): SaleReturn
    {
        $this->assertVisible( $order );

        if ( in_array( $order->payment_status, [ Order::PAYMENT_VOID, Order::PAYMENT_REFUNDED, Order::PAYMENT_HOLD ] ) ) {
            throw new NotAllowedException( __( 'Cette vente ne peut plus faire l\'objet d\'un retour.' ) );
        }

        $lines = collect( $data[ 'lines' ] ?? [] )
            ->filter( fn( $line ) => (float) ( $line[ 'quantity' ] ?? 0 ) > 0 )
            ->values();

        if ( $lines->isEmpty() ) {
            throw new NotAllowedException( __( 'Indiquez au moins une quantité à retourner.' ) );
        }

        $method = (string) ( $data[ 'refund_method' ] ?? 'cash-payment' );

        if ( ! PaymentType::where( 'identifier', $method )->exists() ) {
            throw new NotAllowedException( __( 'Mode de remboursement invalide.' ) );
        }

        return DB::transaction( function () use ( $order, $lines, $method, $data ) {
            $order->load( 'payments' );

            $previousRefunds = (float) SaleReturn::where( 'order_id', $order->id )->sum( 'refunded_amount' );
            $netPaid = round( (float) $order->payments->sum( 'value' ) - $previousRefunds, 2 );

            $products = [];
            $snapshot = [];
            $returnedValue = 0;

            foreach ( $lines as $line ) {
                $orderProduct = OrderProduct::where( 'order_id', $order->id )->find( (int) ( $line[ 'order_product_id' ] ?? 0 ) );

                if ( ! $orderProduct instanceof OrderProduct ) {
                    throw new NotAllowedException( __( 'Un article retourné ne fait pas partie de cette vente.' ) );
                }

                $quantity = (float) $line[ 'quantity' ];

                if ( $quantity > (float) $orderProduct->quantity + 0.0001 ) {
                    throw new NotAllowedException( sprintf(
                        __( 'Quantité retournée trop élevée pour « %s » (maximum %s).' ),
                        $orderProduct->name,
                        rtrim( rtrim( number_format( (float) $orderProduct->quantity, 2, ',', '' ), '0' ), ',' )
                    ) );
                }

                $unitValue = (float) $orderProduct->quantity > 0
                    ? round( (float) $orderProduct->total_price / (float) $orderProduct->quantity, 5 )
                    : (float) $orderProduct->unit_price;
                $unitValue = min( $unitValue, (float) $orderProduct->unit_price );
                $condition = ( $line[ 'condition' ] ?? 'unspoiled' ) === 'damaged' ? OrderProductRefund::CONDITION_DAMAGED : OrderProductRefund::CONDITION_UNSPOILED;

                $products[] = [
                    'id' => $orderProduct->id,
                    'quantity' => $quantity,
                    'unit_price' => $unitValue,
                    'condition' => $condition,
                    'description' => (string) ( $data[ 'reason' ] ?? '' ),
                ];

                $lineValue = round( $unitValue * $quantity, 2 );
                $returnedValue += $lineValue;

                $snapshot[] = [
                    'order_product_id' => $orderProduct->id,
                    'product_id' => $orderProduct->product_id,
                    'name' => $orderProduct->name,
                    'unit' => $orderProduct->unit->name ?? '',
                    'quantity' => $quantity,
                    'unit_value' => round( $unitValue, 2 ),
                    'total' => $lineValue,
                    'condition' => $condition,
                ];
            }

            /**
             * Lines are HT: a sale with TVA on top gives back the TVA of the returned lines too.
             */
            $tvaRate = app( TvaService::class )->orderRate( $order );

            if ( $tvaRate > 0 ) {
                $returnedValue = round( $returnedValue * ( 1 + $tvaRate / 100 ), 2 );
            }

            /**
             * Money to give back = what was kept beyond the new total. With "Avoir sur le compte client" NexoPOS
             * credits the customer account with the amount passed as total (it used to receive 0).
             */
            $expectedRefund = max( 0, round( $netPaid - ( (float) $order->total - $returnedValue ), 2 ) );
            $creditsAccount = $method === OrderPayment::PAYMENT_ACCOUNT && $expectedRefund > 0;

            $result = $this->orders->refundOrder( $order, [
                'payment' => [ 'identifier' => $method === OrderPayment::PAYMENT_ACCOUNT && ! $creditsAccount ? OrderPayment::PAYMENT_CASH : $method ],
                'refund_shipping' => false,
                'total' => $creditsAccount ? $expectedRefund : 0,
                'products' => $products,
            ] );

            $order->refresh();
            $this->orders->refreshOrder( $order );
            $order->refresh();

            $newTotal = (float) $order->total;
            $refundedAmount = max( 0, round( $netPaid - $newTotal, 2 ) );

            /**
             * The customer account must hold exactly what is owed (rounding of discounts).
             */
            if ( $creditsAccount && abs( $refundedAmount - $expectedRefund ) > 0.009 && $order->customer ) {
                app( \App\Services\CustomerService::class )->saveTransaction(
                    customer: $order->customer,
                    operation: $refundedAmount > $expectedRefund ? CustomerAccountHistory::OPERATION_REFUND : CustomerAccountHistory::OPERATION_DEDUCT,
                    amount: abs( $refundedAmount - $expectedRefund ),
                    description: __( 'Ajustement de l\'avoir du retour' ),
                    details: [ 'order_id' => $order->id, 'author_id' => Auth::id() ],
                );
            }

            $saleReturn = new SaleReturn;
            $saleReturn->number = $this->sequences->next( 'return' );
            $saleReturn->order_id = $order->id;
            $saleReturn->order_refund_id = $result[ 'data' ][ 'orderRefund' ]->id ?? null;
            $saleReturn->customer_id = $order->customer_id;
            $saleReturn->author_id = Auth::id();
            $saleReturn->refund_method = $refundedAmount > 0 ? $method : null;
            $saleReturn->returned_value = round( $returnedValue, 2 );
            $saleReturn->refunded_amount = $refundedAmount;
            $saleReturn->reason = $data[ 'reason' ] ?? null;
            $saleReturn->lines = $snapshot;
            $saleReturn->save();

            $this->logger->log( 'returned', 'sales', sprintf(
                __( 'Retour %s sur la vente %s : %s (remboursé %s)' ),
                $saleReturn->number,
                $order->code,
                ns()->currency->define( $saleReturn->returned_value )->format(),
                ns()->currency->define( $refundedAmount )->format()
            ), $order, $order->code );

            return $saleReturn;
        } );
    }

    /**
     * Cancels a sale: its products go back to stock.
     */
    /**
     * Cancels a sale: its products go back to stock, the money paid is refunded or kept as a customer credit,
     * its delivery notes are cancelled (see SaleCancellationService).
     *
     * @param  array<string, mixed> $options give_back (refund|credit), refund_method
     * @return array<string, mixed>
     */
    public function void( Order $order, string $reason, array $options = [] ): array
    {
        $this->assertVisible( $order );

        return app( SaleCancellationService::class )->cancel( $order, array_merge( $options, [ 'reason' => $reason ] ) );
    }

    public function updateNote( Order $order, ?string $note ): void
    {
        $this->assertVisible( $order );

        $order->note = $note;
        $order->save();
    }

    protected function stamp( mixed $value ): ?string
    {
        return $value ? Carbon::parse( $value )->toDateTimeString() : null;
    }

    protected function assertVisible( Order $order ): void
    {
        if ( ! $this->canReadAll() && (int) $order->author_id !== (int) Auth::id() ) {
            throw new NotAllowedException( __( 'Vous ne pouvez consulter que vos propres ventes.' ) );
        }
    }
}
