<?php

namespace App\Services\HDental;

use App\Models\Customer;
use App\Models\HDental\DeliveryNote;
use App\Models\HDental\Invoice;
use App\Models\HDental\Quote;
use App\Models\Order;
use App\Models\OrderProduct;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Data of the H Dental dashboard (KPIs, sales evolution, latest
 * transactions and stock preview), all filtered by period.
 */
class DashboardService
{
    /**
     * Orders that count as revenue.
     *
     * @var array<int, string>
     */
    protected array $revenueStatuses = [
        Order::PAYMENT_PAID,
        Order::PAYMENT_PARTIALLY,
        Order::PAYMENT_UNPAID,
        Order::PAYMENT_DUE,
        Order::PAYMENT_PARTIALLY_DUE,
        Order::PAYMENT_PARTIALLY_REFUNDED,
    ];

    public function __construct(
        protected StockInsightService $stock,
        protected InvoiceService $invoices,
        protected CatalogService $catalog,
    ) {
        // ...
    }

    /**
     * @return array{0: Carbon, 1: Carbon, 2: Carbon, 3: Carbon, 4: string}
     */
    public function range( string $period ): array
    {
        $now = Carbon::parse( ns()->date->toDateTimeString() );

        [ $start, $end, $label ] = match ( $period ) {
            'week' => [ $now->copy()->startOfWeek(), $now->copy()->endOfDay(), 'cette semaine' ],
            'month' => [ $now->copy()->startOfMonth(), $now->copy()->endOfDay(), 'ce mois' ],
            'year' => [ $now->copy()->startOfYear(), $now->copy()->endOfDay(), 'cette année' ],
            default => [ $now->copy()->startOfDay(), $now->copy()->endOfDay(), 'aujourd\'hui' ],
        };

        /**
         * Previous comparable period (same length, just before).
         */
        $length = $start->diffInSeconds( $end );
        $previousEnd = $start->copy()->subSecond();
        $previousStart = $previousEnd->copy()->subSeconds( $length );

        if ( $period === 'today' || $period === '' ) {
            $previousStart = $start->copy()->subDay();
            $previousEnd = $now->copy()->subDay();
        }

        return [ $start, $end, $previousStart, $previousEnd, $label ];
    }

    /**
     * @return array<string, mixed>
     */
    public function data( string $period = 'today', string $chartRange = '7d' ): array
    {
        [ $start, $end, $previousStart, $previousEnd, $label ] = $this->range( $period );

        $sales = $this->revenue( $start, $end );
        $previousSales = $this->revenue( $previousStart, $previousEnd );

        $sold = $this->productsSold( $start, $end );
        $previousSold = $this->productsSold( $previousStart, $previousEnd );

        $now = Carbon::parse( ns()->date->toDateTimeString() );
        $active = $this->activeCustomers( $now->copy()->subDays( 90 ), $now );
        $previousActive = $this->activeCustomers( $now->copy()->subDays( 180 ), $now->copy()->subDays( 90 ) );

        $stockRows = $this->stock->overview();
        $alerts = $stockRows->whereIn( 'status', [ 'low', 'critical', 'out' ] );

        return [
            'period' => [ 'key' => $period, 'label' => $label, 'start' => $start->toDateString(), 'end' => $end->toDateString() ],
            'kpis' => [
                'sales' => [
                    'value' => $sales,
                    'trend' => $this->trend( $sales, $previousSales ),
                    'spark' => $this->spark( 'revenue' ),
                ],
                'products_sold' => [
                    'value' => $sold,
                    'trend' => $this->trend( $sold, $previousSold ),
                    'spark' => $this->spark( 'quantity' ),
                ],
                'active_customers' => [
                    'value' => $active,
                    'trend' => $this->trend( $active, $previousActive ),
                    'spark' => $this->spark( 'customers' ),
                ],
                'low_stock' => [
                    'value' => $alerts->count(),
                    'critical' => $alerts->whereIn( 'status', [ 'critical', 'out' ] )->count(),
                    'spark' => $this->spark( 'orders' ),
                ],
            ],
            'chart' => $this->chart( $chartRange ),
            'transactions' => $this->latestTransactions( 5 ),
            'stock' => $this->stockPreview( $stockRows ),
            'receivables' => $this->receivablesTotal(),
        ];
    }

    public function revenue( Carbon $start, Carbon $end ): float
    {
        return (float) Order::whereIn( 'payment_status', $this->revenueStatuses )
            ->whereBetween( 'created_at', [ $start->toDateTimeString(), $end->toDateTimeString() ] )
            ->sum( 'total' );
    }

    public function productsSold( Carbon $start, Carbon $end ): float
    {
        return (float) OrderProduct::query()
            ->join( 'nexopos_orders as o', 'o.id', '=', 'nexopos_orders_products.order_id' )
            ->whereIn( 'o.payment_status', $this->revenueStatuses )
            ->whereBetween( 'o.created_at', [ $start->toDateTimeString(), $end->toDateTimeString() ] )
            ->sum( 'nexopos_orders_products.quantity' );
    }

    public function activeCustomers( Carbon $start, Carbon $end ): int
    {
        $fromOrders = Order::whereIn( 'payment_status', $this->revenueStatuses )
            ->whereBetween( 'created_at', [ $start->toDateTimeString(), $end->toDateTimeString() ] )
            ->whereNotNull( 'customer_id' )
            ->pluck( 'customer_id' );

        $fromQuotes = Quote::whereBetween( 'created_at', [ $start->toDateTimeString(), $end->toDateTimeString() ] )
            ->pluck( 'customer_id' );

        $ids = $fromOrders->merge( $fromQuotes )->unique();

        /**
         * The default walk-in customer is not an "active client".
         */
        $walkIn = (int) ns()->option->get( 'ns_customers_default' );

        return $ids->reject( fn( $id ) => (int) $id === $walkIn )->count();
    }

    /**
     * @return array{value: float, direction: string}
     */
    public function trend( float $current, float $previous ): array
    {
        if ( $previous <= 0 ) {
            return [ 'value' => $current > 0 ? 100.0 : 0.0, 'direction' => $current > 0 ? 'up' : 'flat' ];
        }

        $change = round( ( ( $current - $previous ) / $previous ) * 100, 1 );

        return [ 'value' => abs( $change ), 'direction' => $change > 0 ? 'up' : ( $change < 0 ? 'down' : 'flat' ) ];
    }

    /**
     * Last 14 days series used by the small KPI sparklines.
     *
     * @return array<int, float>
     */
    public function spark( string $metric ): array
    {
        $end = Carbon::parse( ns()->date->toDateTimeString() )->endOfDay();
        $start = $end->copy()->subDays( 13 )->startOfDay();

        $series = match ( $metric ) {
            'quantity' => OrderProduct::query()
                ->join( 'nexopos_orders as o', 'o.id', '=', 'nexopos_orders_products.order_id' )
                ->whereIn( 'o.payment_status', $this->revenueStatuses )
                ->whereBetween( 'o.created_at', [ $start, $end ] )
                ->selectRaw( 'DATE(o.created_at) as day, SUM(nexopos_orders_products.quantity) as value' )
                ->groupBy( 'day' )->pluck( 'value', 'day' ),
            'customers' => Order::whereIn( 'payment_status', $this->revenueStatuses )
                ->whereBetween( 'created_at', [ $start, $end ] )
                ->selectRaw( 'DATE(created_at) as day, COUNT(DISTINCT customer_id) as value' )
                ->groupBy( 'day' )->pluck( 'value', 'day' ),
            'orders' => Order::whereIn( 'payment_status', $this->revenueStatuses )
                ->whereBetween( 'created_at', [ $start, $end ] )
                ->selectRaw( 'DATE(created_at) as day, COUNT(*) as value' )
                ->groupBy( 'day' )->pluck( 'value', 'day' ),
            default => Order::whereIn( 'payment_status', $this->revenueStatuses )
                ->whereBetween( 'created_at', [ $start, $end ] )
                ->selectRaw( 'DATE(created_at) as day, SUM(total) as value' )
                ->groupBy( 'day' )->pluck( 'value', 'day' ),
        };

        return collect( range( 0, 13 ) )
            ->map( fn( $offset ) => (float) ( $series[ $start->copy()->addDays( $offset )->toDateString() ] ?? 0 ) )
            ->toArray();
    }

    /**
     * Sales evolution: 7J / 30J / 90J (daily) and 1A (monthly).
     *
     * @return array{range: string, labels: array<int, string>, values: array<int, float>, total: float}
     */
    public function chart( string $range = '7d' ): array
    {
        $now = Carbon::parse( ns()->date->toDateTimeString() );
        $days = [ '7d' => 7, '30d' => 30, '90d' => 90 ];
        $frenchDays = [ 'Dim', 'Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam' ];
        $frenchMonths = [ 'Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Juin', 'Juil', 'Août', 'Sep', 'Oct', 'Nov', 'Déc' ];

        if ( $range === '1y' ) {
            $start = $now->copy()->subMonths( 11 )->startOfMonth();

            $rows = Order::whereIn( 'payment_status', $this->revenueStatuses )
                ->whereBetween( 'created_at', [ $start, $now->copy()->endOfDay() ] )
                ->selectRaw( "DATE_FORMAT(created_at, '%Y-%m') as bucket, SUM(total) as value" )
                ->groupBy( 'bucket' )->pluck( 'value', 'bucket' );

            $buckets = collect( range( 0, 11 ) )->map( fn( $i ) => $start->copy()->addMonths( $i ) );

            return [
                'range' => $range,
                'labels' => $buckets->map( fn( $d ) => $frenchMonths[ $d->month - 1 ] )->toArray(),
                'full_labels' => $buckets->map( fn( $d ) => $frenchMonths[ $d->month - 1 ] . ' ' . $d->year )->toArray(),
                'values' => $buckets->map( fn( $d ) => round( (float) ( $rows[ $d->format( 'Y-m' ) ] ?? 0 ), 2 ) )->toArray(),
                'total' => round( (float) $rows->sum(), 2 ),
            ];
        }

        $count = $days[ $range ] ?? 7;
        $start = $now->copy()->subDays( $count - 1 )->startOfDay();

        $rows = Order::whereIn( 'payment_status', $this->revenueStatuses )
            ->whereBetween( 'created_at', [ $start, $now->copy()->endOfDay() ] )
            ->selectRaw( 'DATE(created_at) as bucket, SUM(total) as value' )
            ->groupBy( 'bucket' )->pluck( 'value', 'bucket' );

        $buckets = collect( range( 0, $count - 1 ) )->map( fn( $i ) => $start->copy()->addDays( $i ) );

        return [
            'range' => $range,
            'labels' => $buckets->map( fn( $d ) => $count === 7 ? $frenchDays[ $d->dayOfWeek ] : $d->format( 'd/m' ) )->toArray(),
            'full_labels' => $buckets->map( fn( $d ) => $frenchDays[ $d->dayOfWeek ] . ' ' . $d->format( 'd/m/Y' ) )->toArray(),
            'values' => $buckets->map( fn( $d ) => round( (float) ( $rows[ $d->toDateString() ] ?? 0 ), 2 ) )->toArray(),
            'total' => round( (float) $rows->sum(), 2 ),
        ];
    }

    /**
     * Mixed feed of sales, invoices, delivery notes and quotes.
     *
     * @return array<int, array<string, mixed>>
     */
    public function latestTransactions( int $limit = 5 ): array
    {
        $invoiceByOrder = Invoice::whereIn( 'order_id', Order::latest( 'created_at' )->limit( $limit * 2 )->pluck( 'id' ) )->get()->keyBy( 'order_id' );

        $orders = Order::with( 'customer' )
            ->whereNotIn( 'payment_status', [ Order::PAYMENT_HOLD ] )
            ->latest( 'created_at' )
            ->limit( $limit )
            ->get()
            ->map( function ( Order $order ) use ( $invoiceByOrder ) {
                $invoice = $invoiceByOrder->get( $order->id ) ?? Invoice::where( 'order_id', $order->id )->first();
                $status = $this->invoices->statusFor( $order, $invoice );

                return [
                    'type' => $invoice ? 'invoice' : 'sale',
                    'reference' => $invoice->number ?? $order->code,
                    'customer' => $this->catalog->customerName( $order->customer ),
                    'amount' => (float) $order->total,
                    'date' => Carbon::parse( $order->created_at )->toDateTimeString(),
                    'status' => $status,
                    'url' => $invoice ? ns()->url( '/dashboard/factures/' . $order->id ) : ns()->url( '/dashboard/orders/invoice/' . $order->id ),
                ];
            } );

        $deliveries = DeliveryNote::with( 'customer' )
            ->latest( 'created_at' )
            ->limit( $limit )
            ->get()
            ->map( fn( DeliveryNote $note ) => [
                'type' => 'delivery',
                'reference' => $note->code,
                'customer' => $this->catalog->customerName( $note->customer ),
                'amount' => (float) $note->total,
                'date' => Carbon::parse( $note->created_at )->toDateTimeString(),
                'status' => 'delivery:' . $note->status,
                'url' => ns()->url( '/dashboard/bons-de-livraison/' . $note->id ),
            ] );

        $quotes = Quote::with( 'customer' )
            ->latest( 'created_at' )
            ->limit( $limit )
            ->get()
            ->map( fn( Quote $quote ) => [
                'type' => 'quote',
                'reference' => $quote->code,
                'customer' => $this->catalog->customerName( $quote->customer ),
                'amount' => (float) $quote->total,
                'date' => Carbon::parse( $quote->created_at )->toDateTimeString(),
                'status' => 'quote:' . $quote->status,
                'url' => ns()->url( '/dashboard/devis/' . $quote->id ),
            ] );

        return $orders->concat( $deliveries )->concat( $quotes )
            ->sortByDesc( 'date' )
            ->take( $limit )
            ->values()
            ->toArray();
    }

    /**
     * @param  Collection<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    public function stockPreview( Collection $rows ): array
    {
        $alerts = $rows->whereIn( 'status', [ 'out', 'critical', 'low' ] )->take( 2 );
        $healthy = $rows->where( 'status', 'ok' )->sortByDesc( 'quantity' )->take( 4 - $alerts->count() );

        return $healthy->concat( $alerts )
            ->sortBy( fn( $row ) => [ 'ok' => 0, 'low' => 1, 'critical' => 2, 'out' => 3 ][ $row[ 'status' ] ] . $row[ 'name' ] )
            ->values()
            ->toArray();
    }

    public function receivablesTotal(): float
    {
        return (float) Order::whereIn( 'payment_status', [ Order::PAYMENT_UNPAID, Order::PAYMENT_PARTIALLY, Order::PAYMENT_DUE, Order::PAYMENT_PARTIALLY_DUE ] )
            ->get( [ 'id', 'total' ] )
            ->sum( fn( Order $order ) => $this->invoices->amountDue( $order ) );
    }
}
