<?php

namespace App\Services\HDental;

use App\Models\HDental\ReceptionItem;
use App\Models\ProcurementProduct;
use App\Models\Product;
use App\Models\ProductUnitQuantity;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Stock overview, alert levels (OK / Faible / Critique / Rupture) and
 * lot & expiry tracking (FEFO estimation of the remaining quantity per lot).
 */
class StockInsightService
{
    public function __construct( protected CompanyService $company )
    {
        // ...
    }

    public function threshold( ProductUnitQuantity $unitQuantity ): float
    {
        $low = (float) $unitQuantity->low_quantity;

        return $low > 0 ? $low : (float) $this->company->get( 'hd_low_stock_default', 10 );
    }

    public function statusFor( float $quantity, float $threshold ): string
    {
        if ( $quantity <= 0 ) {
            return 'out';
        }

        if ( $quantity <= $threshold * 0.5 ) {
            return 'critical';
        }

        if ( $quantity <= $threshold ) {
            return 'low';
        }

        return 'ok';
    }

    /**
     * Visual fill of the stock bar (0..1).
     */
    public function fillRatio( float $quantity, float $threshold ): float
    {
        if ( $quantity <= 0 ) {
            return 0;
        }

        return round( min( 1, $quantity / ( $quantity + 2 * max( 1, $threshold ) ) ), 3 );
    }

    /**
     * @param  array<string, mixed>                  $filters
     * @return Collection<int, array<string, mixed>>
     */
    public function overview( array $filters = [] ): Collection
    {
        $query = ProductUnitQuantity::query()
            ->with( [ 'product.category', 'product.brand', 'unit' ] )
            ->whereHas( 'product', function ( $query ) use ( $filters ) {
                $query->where( 'stock_management', Product::STOCK_MANAGEMENT_ENABLED )
                    ->where( 'type', '<>', Product::TYPE_GROUPED );

                if ( ! empty( $filters[ 'search' ] ) ) {
                    $term = $filters[ 'search' ];
                    $query->where( fn( $q ) => $q->where( 'name', 'like', "%{$term}%" )
                        ->orWhere( 'sku', 'like', "%{$term}%" )
                        ->orWhere( 'barcode', 'like', "%{$term}%" ) );
                }

                if ( ! empty( $filters[ 'category_id' ] ) ) {
                    $query->where( 'category_id', $filters[ 'category_id' ] );
                }

                if ( ! empty( $filters[ 'brand_id' ] ) ) {
                    $query->where( 'brand_id', $filters[ 'brand_id' ] );
                }
            } );

        $rows = $query->get()->map( function ( ProductUnitQuantity $unitQuantity ) {
            $quantity = (float) $unitQuantity->quantity;
            $threshold = $this->threshold( $unitQuantity );

            return [
                'product_id' => $unitQuantity->product_id,
                'unit_quantity_id' => $unitQuantity->id,
                'name' => $unitQuantity->product->name,
                'sku' => $unitQuantity->product->sku,
                'barcode' => $unitQuantity->product->barcode,
                'category' => $unitQuantity->product->category->name ?? null,
                'brand' => $unitQuantity->product->brand->name ?? null,
                'unit' => $unitQuantity->unit->name ?? '',
                'quantity' => $quantity,
                'threshold' => $threshold,
                'status' => $this->statusFor( $quantity, $threshold ),
                'ratio' => $this->fillRatio( $quantity, $threshold ),
                'cost' => (float) $unitQuantity->cogs,
                'sale_price' => app( CatalogService::class )->counterPrice( $unitQuantity ),
                'value' => round( max( 0, $quantity ) * (float) $unitQuantity->cogs, 2 ),
                'thumbnail' => $unitQuantity->preview_url ?: null,
            ];
        } );

        if ( ! empty( $filters[ 'status' ] ) ) {
            $statuses = $filters[ 'status' ] === 'alert' ? [ 'low', 'critical', 'out' ] : [ $filters[ 'status' ] ];
            $rows = $rows->filter( fn( $row ) => in_array( $row[ 'status' ], $statuses ) );
        }

        $severity = [ 'out' => 0, 'critical' => 1, 'low' => 2, 'ok' => 3 ];

        return $rows->sortBy( [
            fn( $a, $b ) => $severity[ $a[ 'status' ] ] <=> $severity[ $b[ 'status' ] ],
            fn( $a, $b ) => strcmp( $a[ 'name' ], $b[ 'name' ] ),
        ] )->values();
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $rows = $this->overview();
        $lots = $this->lots();

        return [
            'references' => $rows->count(),
            'value' => round( $rows->sum( 'value' ), 2 ),
            'units' => $rows->sum( fn( $row ) => max( 0, $row[ 'quantity' ] ) ),
            'ok' => $rows->where( 'status', 'ok' )->count(),
            'low' => $rows->where( 'status', 'low' )->count(),
            'critical' => $rows->where( 'status', 'critical' )->count(),
            'out' => $rows->where( 'status', 'out' )->count(),
            'alerts' => $rows->whereIn( 'status', [ 'low', 'critical', 'out' ] )->count(),
            'expiring_lots' => $lots->where( 'expiry_status', 'soon' )->where( 'remaining', '>', 0 )->count(),
            'expired_lots' => $lots->where( 'expiry_status', 'expired' )->where( 'remaining', '>', 0 )->count(),
        ];
    }

    /**
     * Lots known from receptions (and procurements with a lot or expiry date).
     * Remaining quantities are estimated FEFO: the earliest expiring lots
     * are considered consumed first.
     *
     * @param  array<string, mixed>                  $filters
     * @return Collection<int, array<string, mixed>>
     */
    public function lots( array $filters = [] ): Collection
    {
        $alertDays = (int) $this->company->get( 'hd_expiry_alert_days', 90 );
        $today = Carbon::parse( ns()->date->toDateString() );

        $procured = ProcurementProduct::query()
            ->with( [ 'product.brand', 'unit', 'procurement.provider' ] )
            ->where( function ( $query ) {
                $query->whereNotNull( 'lot_number' )->orWhereNotNull( 'expiration_date' );
            } )
            ->whereHas( 'procurement', fn( $q ) => $q->whereIn( 'delivery_status', [ 'stocked', 'delivered' ] ) )
            ->get();

        $receptionItems = ReceptionItem::with( 'reception' )
            ->whereIn( 'procurement_product_id', $procured->pluck( 'id' ) )
            ->get()
            ->keyBy( 'procurement_product_id' );

        $stock = ProductUnitQuantity::query()
            ->whereIn( 'product_id', $procured->pluck( 'product_id' )->unique() )
            ->get()
            ->mapWithKeys( fn( $uq ) => [ $uq->product_id . '-' . $uq->unit_id => (float) $uq->quantity ] );

        $lots = $procured->groupBy( fn( $p ) => $p->product_id . '-' . $p->unit_id )->flatMap( function ( Collection $group, string $key ) use ( $stock, $receptionItems, $today, $alertDays ) {
            /**
             * FEFO: allocate the current stock to the latest-expiring lots first.
             */
            $available = max( 0, $stock[ $key ] ?? 0 );

            return $group->sortByDesc( fn( $p ) => $p->expiration_date ? Carbon::parse( $p->expiration_date )->timestamp : PHP_INT_MAX )
                ->map( function ( ProcurementProduct $procurementProduct ) use ( &$available, $receptionItems, $today, $alertDays ) {
                    $remaining = min( (float) $procurementProduct->quantity, $available );
                    $available -= $remaining;

                    $expiry = $procurementProduct->expiration_date ? Carbon::parse( $procurementProduct->expiration_date ) : null;
                    $days = $expiry ? $today->diffInDays( $expiry, false ) : null;

                    $expiryStatus = match ( true ) {
                        $expiry === null => 'none',
                        $days < 0 => 'expired',
                        $days <= $alertDays => 'soon',
                        default => 'ok',
                    };

                    $receptionItem = $receptionItems->get( $procurementProduct->id );

                    return [
                        'id' => $procurementProduct->id,
                        'product_id' => $procurementProduct->product_id,
                        'name' => $procurementProduct->product->name ?? $procurementProduct->name,
                        'sku' => $procurementProduct->product->sku ?? null,
                        'brand' => $procurementProduct->product->brand->name ?? null,
                        'unit' => $procurementProduct->unit->name ?? '',
                        'lot_number' => $procurementProduct->lot_number ?: ( $receptionItem->lot_number ?? null ),
                        'expiration_date' => $expiry?->toDateString(),
                        'days_left' => $days !== null ? (int) $days : null,
                        'expiry_status' => $expiryStatus,
                        'received' => (float) $procurementProduct->quantity,
                        'remaining' => round( $remaining, 3 ),
                        'unit_cost' => (float) $procurementProduct->purchase_price,
                        'provider' => $procurementProduct->procurement->provider->first_name ?? null,
                        'reception_code' => $receptionItem->reception->code ?? null,
                        'received_at' => optional( $procurementProduct->created_at )->toDateString(),
                    ];
                } );
        } );

        if ( ! empty( $filters[ 'search' ] ) ) {
            $term = mb_strtolower( $filters[ 'search' ] );
            $lots = $lots->filter( fn( $lot ) => str_contains( mb_strtolower( $lot[ 'name' ] . ' ' . $lot[ 'sku' ] . ' ' . $lot[ 'lot_number' ] ), $term ) );
        }

        if ( ! empty( $filters[ 'expiry' ] ) ) {
            $lots = $lots->where( 'expiry_status', $filters[ 'expiry' ] );
        }

        if ( ! empty( $filters[ 'in_stock' ] ) ) {
            $lots = $lots->where( 'remaining', '>', 0 );
        }

        return $lots->sortBy( fn( $lot ) => $lot[ 'expiration_date' ] ?? '9999-12-31' )->values();
    }
}
