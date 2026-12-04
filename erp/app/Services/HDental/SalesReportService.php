<?php

namespace App\Services\HDental;

use App\Models\Customer;
use App\Models\HDental\SaleReturn;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\OrderProduct;
use App\Models\PaymentType;
use App\Models\ProductCategory;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;

/**
 * Rapport des ventes et marges sur une période: synthèse, évolution
 * journalière, meilleurs produits, catégories, clients, paiements, vendeurs.
 */
class SalesReportService
{
    /**
     * @var array<int, string>
     */
    protected array $statuses = [
        Order::PAYMENT_PAID,
        Order::PAYMENT_PARTIALLY,
        Order::PAYMENT_UNPAID,
        Order::PAYMENT_DUE,
        Order::PAYMENT_PARTIALLY_DUE,
        Order::PAYMENT_PARTIALLY_REFUNDED,
    ];

    public function __construct( protected CatalogService $catalog )
    {
        // ...
    }

    /**
     * @return array<string, mixed>
     */
    public function build( string $from, string $to ): array
    {
        $start = Carbon::parse( $from )->startOfDay();
        $end = Carbon::parse( $to )->endOfDay();

        if ( $end->lessThan( $start ) ) {
            [ $start, $end ] = [ $end->copy()->startOfDay(), $start->copy()->endOfDay() ];
        }

        $orders = Order::whereIn( 'payment_status', $this->statuses )
            ->whereBetween( 'created_at', [ $start->toDateTimeString(), $end->toDateTimeString() ] )
            ->get( [ 'id', 'total', 'discount', 'customer_id', 'author_id', 'created_at' ] );
        $orderIds = $orders->pluck( 'id' );

        $lines = OrderProduct::whereIn( 'order_id', $orderIds )->get( [ 'order_id', 'product_id', 'product_category_id', 'name', 'quantity', 'total_price', 'total_purchase_price' ] );
        $revenue = (float) $orders->sum( 'total' );
        $linesTotal = (float) $lines->sum( 'total_price' );
        $cost = (float) $lines->sum( 'total_purchase_price' );
        $margin = $revenue - $cost;

        $returns = SaleReturn::whereBetween( 'created_at', [ $start->toDateTimeString(), $end->toDateTimeString() ] )->get();

        /**
         * Order-level discounts are spread over the lines when computing
         * per-product and per-category revenue.
         */
        $ratio = $linesTotal > 0 ? $revenue / $linesTotal : 1;

        $daily = collect( CarbonPeriod::create( $start->copy()->startOfDay(), $end->copy()->startOfDay() ) )->map( function ( Carbon $day ) use ( $orders, $lines ) {
            $dayOrders = $orders->filter( fn( $order ) => Carbon::parse( $order->created_at )->isSameDay( $day ) );
            $dayLines = $lines->whereIn( 'order_id', $dayOrders->pluck( 'id' ) );
            $dayRevenue = (float) $dayOrders->sum( 'total' );

            return [
                'date' => $day->toDateString(),
                'revenue' => round( $dayRevenue, 2 ),
                'margin' => round( $dayRevenue - (float) $dayLines->sum( 'total_purchase_price' ), 2 ),
                'count' => $dayOrders->count(),
            ];
        } )->values();

        $products = $lines->groupBy( fn( $line ) => $line->product_id ?: 'free-' . $line->name )->map( function ( $group ) use ( $ratio ) {
            $first = $group->first();
            $sales = (float) $group->sum( 'total_price' ) * $ratio;
            $cost = (float) $group->sum( 'total_purchase_price' );

            return [
                'product_id' => $first->product_id,
                'name' => $first->name,
                'quantity' => round( (float) $group->sum( 'quantity' ), 2 ),
                'revenue' => round( $sales, 2 ),
                'cost' => round( $cost, 2 ),
                'margin' => round( $sales - $cost, 2 ),
                'margin_rate' => $sales > 0 ? round( ( $sales - $cost ) / $sales * 100, 1 ) : 0,
                'orders' => $group->pluck( 'order_id' )->unique()->count(),
            ];
        } )->sortByDesc( 'revenue' )->values();

        $categoryNames = ProductCategory::pluck( 'name', 'id' );
        $categories = $lines->groupBy( 'product_category_id' )->map( function ( $group, $categoryId ) use ( $ratio, $categoryNames ) {
            $sales = (float) $group->sum( 'total_price' ) * $ratio;
            $cost = (float) $group->sum( 'total_purchase_price' );

            return [
                'id' => (int) $categoryId,
                'name' => $categoryNames[ $categoryId ] ?? __( 'Sans catégorie' ),
                'quantity' => round( (float) $group->sum( 'quantity' ), 2 ),
                'revenue' => round( $sales, 2 ),
                'margin' => round( $sales - $cost, 2 ),
            ];
        } )->sortByDesc( 'revenue' )->values();

        $walkIn = (int) ns()->option->get( 'ns_customers_default' );
        $customerModels = Customer::whereIn( 'id', $orders->pluck( 'customer_id' )->unique() )->get()->keyBy( 'id' );
        $customers = $orders->groupBy( 'customer_id' )->map( fn( $group, $customerId ) => [
            'id' => (int) $customerId,
            'name' => $this->catalog->customerName( $customerModels->get( $customerId ) ),
            'walk_in' => (int) $customerId === $walkIn,
            'count' => $group->count(),
            'revenue' => round( (float) $group->sum( 'total' ), 2 ),
        ] )->sortByDesc( 'revenue' )->values();

        $labels = PaymentType::pluck( 'label', 'identifier' );
        $payments = OrderPayment::whereBetween( 'created_at', [ $start->toDateTimeString(), $end->toDateTimeString() ] )
            ->select( 'identifier', DB::raw( 'SUM(value) as amount' ), DB::raw( 'COUNT(*) as count' ) )
            ->groupBy( 'identifier' )
            ->get()
            ->map( fn( $payment ) => [
                'identifier' => $payment->identifier,
                'label' => $labels[ $payment->identifier ] ?? $payment->identifier,
                'amount' => round( (float) $payment->amount, 2 ),
                'count' => (int) $payment->count,
            ] )->sortByDesc( 'amount' )->values();

        $users = User::whereIn( 'id', $orders->pluck( 'author_id' )->unique() )->get()->keyBy( 'id' );
        $sellers = $orders->groupBy( 'author_id' )->map( function ( $group, $authorId ) use ( $users ) {
            $user = $users->get( $authorId );

            return [
                'id' => (int) $authorId,
                'name' => $user ? ( trim( ( $user->first_name ?? '' ) . ' ' . ( $user->last_name ?? '' ) ) ?: $user->username ) : '—',
                'count' => $group->count(),
                'revenue' => round( (float) $group->sum( 'total' ), 2 ),
            ];
        } )->sortByDesc( 'revenue' )->values();

        return [
            'from' => $start->toDateString(),
            'to' => $end->toDateString(),
            'summary' => [
                'revenue' => round( $revenue, 2 ),
                'cost' => round( $cost, 2 ),
                'margin' => round( $margin, 2 ),
                'margin_rate' => $revenue > 0 ? round( $margin / $revenue * 100, 1 ) : 0,
                'orders' => $orders->count(),
                'items' => round( (float) $lines->sum( 'quantity' ), 2 ),
                'average' => $orders->count() ? round( $revenue / $orders->count(), 2 ) : 0,
                'discounts' => round( (float) $orders->sum( 'discount' ), 2 ),
                'collected' => round( (float) $payments->sum( 'amount' ) - (float) $returns->sum( 'refunded_amount' ), 2 ),
                'returns' => round( (float) $returns->sum( 'returned_value' ), 2 ),
                'returns_count' => $returns->count(),
                'customers' => $orders->pluck( 'customer_id' )->unique()->count(),
            ],
            'daily' => $daily,
            'products' => $products->take( 50 )->values(),
            'categories' => $categories,
            'customers' => $customers->take( 20 )->values(),
            'payments' => $payments,
            'sellers' => $sellers,
        ];
    }
}
