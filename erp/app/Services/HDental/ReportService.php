<?php

namespace App\Services\HDental;

use App\Models\Customer;
use App\Models\HDental\Invoice;
use App\Models\HDental\SaleReturn;
use App\Models\Order;
use Carbon\Carbon;

/**
 * Créances clients: what each customer still owes, with aging buckets.
 */
class ReportService
{
    public function __construct(
        protected InvoiceService $invoices,
        protected CatalogService $catalog,
    ) {
        // ...
    }

    /**
     * @return array<string, mixed>
     */
    public function receivables( ?string $search = null ): array
    {
        $today = Carbon::parse( ns()->date->toDateString() );

        $orders = Order::with( [ 'customer', 'payments' ] )
            ->whereIn( 'payment_status', [ Order::PAYMENT_UNPAID, Order::PAYMENT_PARTIALLY, Order::PAYMENT_DUE, Order::PAYMENT_PARTIALLY_DUE, Order::PAYMENT_PARTIALLY_REFUNDED ] )
            ->get();

        $refunds = SaleReturn::whereIn( 'order_id', $orders->pluck( 'id' ) )
            ->selectRaw( 'order_id, SUM(refunded_amount) as refunded' )
            ->groupBy( 'order_id' )
            ->pluck( 'refunded', 'order_id' );

        $invoiceNumbers = Invoice::whereIn( 'order_id', $orders->pluck( 'id' ) )->get()->keyBy( 'order_id' );

        $documents = $orders->map( function ( Order $order ) use ( $today, $invoiceNumbers, $refunds ) {
            $invoice = $invoiceNumbers->get( $order->id );
            $paid = round( (float) $order->payments->sum( 'value' ) - (float) ( $refunds[ $order->id ] ?? 0 ), 2 );
            $due = max( 0, round( (float) $order->total - $paid, 2 ) );
            $dueDate = $invoice?->due_date ? Carbon::parse( $invoice->due_date ) : ( $order->final_payment_date ? Carbon::parse( $order->final_payment_date ) : Carbon::parse( $order->created_at ) );
            $lateDays = $dueDate->lt( $today ) ? (int) $dueDate->diffInDays( $today ) : 0;

            return [
                'order_id' => $order->id,
                'customer_id' => $order->customer_id,
                'customer' => $this->catalog->customerName( $order->customer ),
                'phone' => $order->customer->phone ?? null,
                'reference' => $invoice->number ?? $order->code,
                'issue_date' => Carbon::parse( $order->created_at )->toDateString(),
                'due_date' => $dueDate->toDateString(),
                'total' => (float) $order->total,
                'paid' => $paid,
                'due' => $due,
                'late_days' => $lateDays,
                'bucket' => match ( true ) {
                    $lateDays === 0 => 'current',
                    $lateDays <= 30 => 'd30',
                    $lateDays <= 60 => 'd60',
                    $lateDays <= 90 => 'd90',
                    default => 'd90plus',
                },
                'status' => $this->invoices->statusFor( $order, $invoice ),
            ];
        } )->filter( fn( $document ) => $document[ 'due' ] > 0 );

        if ( $search ) {
            $term = mb_strtolower( $search );
            $documents = $documents->filter( fn( $d ) => str_contains( mb_strtolower( $d[ 'customer' ] . ' ' . $d[ 'reference' ] ), $term ) );
        }

        $customers = $documents->groupBy( 'customer_id' )->map( function ( $docs ) {
            $first = $docs->first();

            return [
                'customer_id' => $first[ 'customer_id' ],
                'customer' => $first[ 'customer' ],
                'phone' => $first[ 'phone' ],
                'documents' => $docs->count(),
                'total' => round( $docs->sum( 'total' ), 2 ),
                'paid' => round( $docs->sum( 'paid' ), 2 ),
                'due' => round( $docs->sum( 'due' ), 2 ),
                'overdue' => round( $docs->where( 'late_days', '>', 0 )->sum( 'due' ), 2 ),
                'oldest_due_date' => $docs->min( 'due_date' ),
                'max_late_days' => $docs->max( 'late_days' ),
                'buckets' => [
                    'current' => round( $docs->where( 'bucket', 'current' )->sum( 'due' ), 2 ),
                    'd30' => round( $docs->where( 'bucket', 'd30' )->sum( 'due' ), 2 ),
                    'd60' => round( $docs->where( 'bucket', 'd60' )->sum( 'due' ), 2 ),
                    'd90' => round( $docs->where( 'bucket', 'd90' )->sum( 'due' ), 2 ),
                    'd90plus' => round( $docs->where( 'bucket', 'd90plus' )->sum( 'due' ), 2 ),
                ],
            ];
        } )->sortByDesc( 'due' )->values();

        return [
            'summary' => [
                'total_due' => round( $documents->sum( 'due' ), 2 ),
                'overdue' => round( $documents->where( 'late_days', '>', 0 )->sum( 'due' ), 2 ),
                'customers' => $customers->count(),
                'documents' => $documents->count(),
                'buckets' => [
                    'current' => round( $documents->where( 'bucket', 'current' )->sum( 'due' ), 2 ),
                    'd30' => round( $documents->where( 'bucket', 'd30' )->sum( 'due' ), 2 ),
                    'd60' => round( $documents->where( 'bucket', 'd60' )->sum( 'due' ), 2 ),
                    'd90' => round( $documents->where( 'bucket', 'd90' )->sum( 'due' ), 2 ),
                    'd90plus' => round( $documents->where( 'bucket', 'd90plus' )->sum( 'due' ), 2 ),
                ],
            ],
            'customers' => $customers->toArray(),
            'documents' => $documents->sortBy( 'due_date' )->values()->toArray(),
        ];
    }
}
