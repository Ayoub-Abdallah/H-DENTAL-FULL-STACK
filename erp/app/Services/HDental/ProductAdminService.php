<?php

namespace App\Services\HDental;

use App\Exceptions\NotAllowedException;
use App\Models\HDental\Brand;
use App\Models\OrderProduct;
use App\Models\ProcurementProduct;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductHistory;
use App\Models\ProductUnitQuantity;
use App\Models\Unit;
use App\Models\UnitGroup;
use App\Services\ProductService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Fiche produit H Dental: création / modification à partir d'un formulaire
 * simple (référence, code-barres, catégorie, marque, unités, prix, seuil,
 * péremption, images), traduit vers le moteur produit NexoPOS.
 */
class ProductAdminService
{
    public function __construct(
        protected ProductService $products,
        protected StockInsightService $insights,
        protected ActivityLogger $logger,
    ) {
        // ...
    }

    /**
     * @param  array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function list( array $filters, int $page = 1, int $perPage = 20 ): array
    {
        $query = Product::query()
            ->with( [ 'unit_quantities.unit', 'category', 'brand', 'galleries' ] )
            ->excludeVariations()
            ->where( 'type', '<>', Product::TYPE_GROUPED );

        if ( ! empty( $filters[ 'search' ] ) ) {
            $term = trim( (string) $filters[ 'search' ] );
            $query->where( function ( Builder $query ) use ( $term ) {
                $query->where( 'name', 'like', '%' . $term . '%' )
                    ->orWhere( 'sku', 'like', '%' . $term . '%' )
                    ->orWhere( 'barcode', 'like', '%' . $term . '%' );
            } );
        }

        if ( ! empty( $filters[ 'category_id' ] ) ) {
            $query->where( 'category_id', (int) $filters[ 'category_id' ] );
        }

        if ( ! empty( $filters[ 'brand_id' ] ) ) {
            $query->where( 'brand_id', (int) $filters[ 'brand_id' ] );
        }

        if ( in_array( $filters[ 'status' ] ?? '', [ 'available', 'unavailable' ] ) ) {
            $query->where( 'status', $filters[ 'status' ] );
        }

        $sort = $filters[ 'sort' ] ?? 'name';
        $query->orderBy( in_array( $sort, [ 'name', 'sku', 'created_at' ] ) ? $sort : 'name', $sort === 'created_at' ? 'desc' : 'asc' );

        $rows = $query->get()->map( fn( Product $product ) => $this->row( $product ) );

        if ( in_array( $filters[ 'stock' ] ?? '', [ 'out', 'low', 'ok' ] ) ) {
            $rows = $rows->filter( function ( $row ) use ( $filters ) {
                return match ( $filters[ 'stock' ] ) {
                    'out' => $row[ 'stock_status' ] === 'out',
                    'low' => in_array( $row[ 'stock_status' ], [ 'low', 'critical' ] ),
                    'ok' => $row[ 'stock_status' ] === 'ok',
                };
            } );
        }

        $total = $rows->count();

        return [
            'data' => $rows->forPage( max( 1, $page ), $perPage )->values(),
            'meta' => [
                'total' => $total,
                'per_page' => $perPage,
                'current_page' => max( 1, $page ),
                'last_page' => max( 1, (int) ceil( $total / $perPage ) ),
            ],
            'counts' => [
                'all' => Product::excludeVariations()->where( 'type', '<>', Product::TYPE_GROUPED )->count(),
                'available' => Product::excludeVariations()->where( 'type', '<>', Product::TYPE_GROUPED )->where( 'status', 'available' )->count(),
                'unavailable' => Product::excludeVariations()->where( 'type', '<>', Product::TYPE_GROUPED )->where( 'status', 'unavailable' )->count(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function row( Product $product ): array
    {
        $main = $product->unit_quantities->first();
        $stock = (float) $product->unit_quantities->sum( 'quantity' );
        $threshold = $main ? $this->insights->threshold( $main ) : 0;
        $featured = $product->galleries->firstWhere( 'featured', 1 ) ?? $product->galleries->first();

        return [
            'id' => $product->id,
            'name' => $product->name,
            'sku' => $product->sku,
            'barcode' => $product->barcode,
            'thumbnail' => $featured->url ?? ( $main->preview_url ?? null ) ?: null,
            'category' => $product->category->name ?? null,
            'category_id' => $product->category_id,
            'brand' => $product->brand->name ?? null,
            'units' => $product->unit_quantities->map( fn( ProductUnitQuantity $unitQuantity ) => [
                'unit_quantity_id' => $unitQuantity->id,
                'unit_id' => $unitQuantity->unit_id,
                'name' => $unitQuantity->unit->name ?? '',
                'sale_price' => app( CatalogService::class )->counterPrice( $unitQuantity ),
                'retail_price' => (float) $unitQuantity->sale_price,
                'cost' => (float) $unitQuantity->cogs,
                'stock' => (float) $unitQuantity->quantity,
            ] )->values(),
            'unit' => $main->unit->name ?? '',
            'sale_price' => $main ? app( CatalogService::class )->counterPrice( $main ) : 0.0,
            'retail_price' => (float) ( $main->sale_price ?? 0 ),
            'cost' => (float) ( $main->cogs ?? 0 ),
            'stock' => $stock,
            'low_quantity' => $threshold,
            'stock_status' => $product->stock_management === Product::STOCK_MANAGEMENT_ENABLED && $main ? $this->insights->statusFor( (float) $main->quantity, $threshold ) : 'ok',
            'stock_management' => $product->stock_management === Product::STOCK_MANAGEMENT_ENABLED,
            'status' => $product->status,
            'expires' => (bool) $product->expires,
            'updated_at' => $product->updated_at ? \Carbon\Carbon::parse( $product->updated_at )->toDateTimeString() : null,
        ];
    }

    /**
     * Everything the product form needs.
     *
     * @return array<string, mixed>
     */
    public function options(): array
    {
        return [
            'categories' => ProductCategory::orderBy( 'name' )->get( [ 'id', 'name', 'parent_id' ] ),
            'brands' => Brand::orderBy( 'name' )->get( [ 'id', 'name' ] ),
            'unit_groups' => UnitGroup::with( [ 'units' => fn( $query ) => $query->orderBy( 'value' ) ] )->orderBy( 'name' )->get()->map( fn( UnitGroup $group ) => [
                'id' => $group->id,
                'name' => $group->name,
                'units' => $group->units->map( fn( Unit $unit ) => [ 'id' => $unit->id, 'name' => $unit->name, 'value' => (float) $unit->value, 'base_unit' => (bool) $unit->base_unit ] )->values(),
            ] ),
            'default_unit_group' => UnitGroup::where( 'name', 'Conditionnements' )->value( 'id' ) ?? UnitGroup::value( 'id' ),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function show( Product $product ): array
    {
        $product->load( [ 'unit_quantities.unit', 'galleries', 'category', 'brand' ] );
        $retailConfirmed = (bool) \App\Models\HDental\WebListing::where( 'product_id', $product->id )->value( 'retail_confirmed' );
        $catalog = app( CatalogService::class );

        return [
            'id' => $product->id,
            'name' => $product->name,
            'sku' => $product->sku,
            'barcode' => $product->barcode,
            'barcode_type' => $product->barcode_type ?: 'code128',
            'category_id' => $product->category_id,
            'brand_id' => $product->brand_id,
            'description' => strip_tags( (string) $product->description ),
            'status' => $product->status,
            'stock_management' => $product->stock_management === Product::STOCK_MANAGEMENT_ENABLED,
            'expires' => (bool) $product->expires,
            'on_expiration' => $product->on_expiration ?: 'prevent_sales',
            'unit_group_id' => $product->unit_group,
            'units' => $product->unit_quantities->map( fn( ProductUnitQuantity $unitQuantity ) => [
                'unit_id' => $unitQuantity->unit_id,
                'wholesale_price' => (float) $unitQuantity->wholesale_price_edit ?: $catalog->counterPrice( $unitQuantity ),
                /**
                 * Same as the wholesale price and never confirmed: shown empty so that the team sets it.
                 */
                'retail_price' => abs( $catalog->retailPrice( $unitQuantity ) - $catalog->counterPrice( $unitQuantity ) ) < 0.005 && ! $retailConfirmed
                    ? null
                    : ( (float) $unitQuantity->sale_price_edit ?: (float) $unitQuantity->sale_price ),
                'cost' => (float) $unitQuantity->cogs,
                'low_quantity' => (float) $unitQuantity->low_quantity,
                'stock' => (float) $unitQuantity->quantity,
            ] )->values(),
            'images' => $product->galleries->sortByDesc( 'featured' )->map( fn( $image ) => [
                'url' => $image->url,
                'featured' => (bool) $image->featured,
            ] )->values(),
            'has_history' => $this->hasHistory( $product ),
            'web' => app( WebCatalogService::class )->forEditor( $product ),
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function save( array $data, ?Product $product = null ): Product
    {
        $units = collect( $data[ 'units' ] ?? [] )->filter( fn( $unit ) => ! empty( $unit[ 'unit_id' ] ) )->values();

        if ( $units->isEmpty() ) {
            throw new NotAllowedException( __( 'Ajoutez au moins une unité de vente avec son prix.' ) );
        }

        if ( $units->pluck( 'unit_id' )->unique()->count() !== $units->count() ) {
            throw new NotAllowedException( __( 'Chaque unité de vente ne peut apparaître qu\'une seule fois.' ) );
        }

        $group = UnitGroup::find( (int) ( $data[ 'unit_group_id' ] ?? 0 ) );

        if ( ! $group instanceof UnitGroup ) {
            throw new NotAllowedException( __( 'Choisissez un groupe d\'unités valide.' ) );
        }

        $groupUnitIds = Unit::where( 'group_id', $group->id )->pluck( 'id' )->map( fn( $id ) => (int) $id );

        foreach ( $units as $unit ) {
            if ( ! $groupUnitIds->contains( (int) $unit[ 'unit_id' ] ) ) {
                throw new NotAllowedException( __( 'Une unité choisie n\'appartient pas au groupe d\'unités du produit.' ) );
            }
        }

        if ( ! empty( $data[ 'sku' ] ) ) {
            $duplicate = Product::where( 'sku', $data[ 'sku' ] )->when( $product, fn( $query ) => $query->where( 'id', '<>', $product->id ) )->exists();

            if ( $duplicate ) {
                throw new NotAllowedException( sprintf( __( 'La référence « %s » est déjà utilisée par un autre produit.' ), $data[ 'sku' ] ) );
            }
        }

        if ( ! empty( $data[ 'barcode' ] ) ) {
            $duplicate = Product::where( 'barcode', $data[ 'barcode' ] )->when( $product, fn( $query ) => $query->where( 'id', '<>', $product->id ) )->exists();

            if ( $duplicate ) {
                throw new NotAllowedException( sprintf( __( 'Le code-barres « %s » est déjà utilisé par un autre produit.' ), $data[ 'barcode' ] ) );
            }
        }

        /**
         * New products get a readable reference (HD-0131) and a valid EAN-13.
         */
        if ( ! $product instanceof Product ) {
            if ( empty( $data[ 'sku' ] ) ) {
                $data[ 'sku' ] = $this->nextReference();
            }

            if ( empty( $data[ 'barcode' ] ) ) {
                $data[ 'barcode' ] = $this->nextBarcode();
                $data[ 'barcode_type' ] = 'ean13';
            }
        }

        $images = collect( $data[ 'images' ] ?? [] )->filter( fn( $image ) => ! empty( $image[ 'url' ] ) )->values();
        $featuredIndex = max( 0, (int) $images->search( fn( $image ) => ! empty( $image[ 'featured' ] ) ) );
        $images = $images->map( fn( $image, $index ) => [ 'url' => $image[ 'url' ], 'featured' => $index === $featuredIndex ? 1 : 0 ] );
        $preview = $images->firstWhere( 'featured', 1 )[ 'url' ] ?? '';

        $payload = [
            'name' => trim( (string) $data[ 'name' ] ),
            'product_type' => 'product',
            'sku' => trim( (string) ( $data[ 'sku' ] ?? '' ) ),
            'barcode' => trim( (string) ( $data[ 'barcode' ] ?? '' ) ),
            'barcode_type' => $data[ 'barcode_type' ] ?? 'code128',
            'category_id' => (int) $data[ 'category_id' ],
            'brand_id' => ! empty( $data[ 'brand_id' ] ) ? (int) $data[ 'brand_id' ] : null,
            'description' => (string) ( $data[ 'description' ] ?? '' ),
            'type' => Product::TYPE_MATERIALIZED,
            'status' => ( $data[ 'status' ] ?? 'available' ) === 'unavailable' ? 'unavailable' : 'available',
            'stock_management' => ( $data[ 'stock_management' ] ?? true ) ? Product::STOCK_MANAGEMENT_ENABLED : Product::STOCK_MANAGEMENT_DISABLED,
            'expires' => ! empty( $data[ 'expires' ] ),
            'on_expiration' => ( $data[ 'on_expiration' ] ?? 'prevent_sales' ) === 'allow_sales' ? 'allow_sales' : 'prevent_sales',
            'accurate_tracking' => false,
            'tax_group_id' => null,
            'tax_type' => 'inclusive',
            'images' => $images->toArray(),
            'groups' => [],
            'units' => [
                'unit_group' => $group->id,
                'selling_group' => $units->map( fn( $unit ) => [
                    'unit_id' => (int) $unit[ 'unit_id' ],
                    'wholesale_price_edit' => max( 0, (float) ( $unit[ 'wholesale_price' ] ?? $unit[ 'sale_price' ] ?? 0 ) ),
                    'sale_price_edit' => (float) ( $unit[ 'retail_price' ] ?? 0 ) > 0
                        ? (float) $unit[ 'retail_price' ]
                        : max( 0, (float) ( $unit[ 'wholesale_price' ] ?? $unit[ 'sale_price' ] ?? 0 ) ),
                    'cogs' => max( 0, (float) ( $unit[ 'cost' ] ?? 0 ) ),
                    'low_quantity' => max( 0, (float) ( $unit[ 'low_quantity' ] ?? 0 ) ),
                    'stock_alert_enabled' => (float) ( $unit[ 'low_quantity' ] ?? 0 ) > 0,
                    'preview_url' => $preview,
                    'visible' => true,
                ] )->toArray(),
            ],
        ];

        return DB::transaction( function () use ( $payload, $product, $data, $units ) {
            if ( $product instanceof Product ) {
                $removed = $product->unit_quantities()->whereNotIn( 'unit_id', $units->pluck( 'unit_id' ) )->get();

                if ( $removed->contains( fn( $unitQuantity ) => (float) $unitQuantity->quantity > 0 ) ) {
                    throw new NotAllowedException( __( 'Impossible de retirer une unité qui a encore du stock.' ) );
                }

                $this->products->update( $product, $payload );
                $removed->each( fn( $unitQuantity ) => $unitQuantity->delete() );
                $product->refresh();

                return $product;
            }

            $product = $this->products->create( $payload )[ 'data' ][ 'product' ];

            /**
             * Optional opening stock for the main unit.
             */
            $opening = (float) ( $data[ 'opening_stock' ] ?? 0 );

            if ( $opening > 0 && $payload[ 'stock_management' ] === Product::STOCK_MANAGEMENT_ENABLED ) {
                $main = $units->first();
                $this->products->stockAdjustment( ProductHistory::ACTION_ADDED, [
                    'product_id' => $product->id,
                    'unit_id' => (int) $main[ 'unit_id' ],
                    'quantity' => $opening,
                    'unit_price' => (float) ( $main[ 'cost' ] ?? 0 ),
                    'total_price' => $opening * (float) ( $main[ 'cost' ] ?? 0 ),
                    'description' => __( 'Stock initial' ),
                ] );
            }

            return $product->fresh();
        } );
    }

    public function nextReference(): string
    {
        $highest = Product::where( 'sku', 'like', 'HD-%' )
            ->pluck( 'sku' )
            ->map( fn( $sku ) => (int) preg_replace( '/\D/', '', $sku ) )
            ->max() ?? 100;

        do {
            $sku = sprintf( 'HD-%04d', ++$highest );
        } while ( Product::where( 'sku', $sku )->exists() );

        return $sku;
    }

    public function nextBarcode(): string
    {
        do {
            $digits = '613' . str_pad( (string) random_int( 0, 999999999 ), 9, '0', STR_PAD_LEFT );
            $sum = 0;

            foreach ( str_split( $digits ) as $index => $digit ) {
                $sum += (int) $digit * ( $index % 2 === 0 ? 1 : 3 );
            }

            $barcode = $digits . ( ( 10 - ( $sum % 10 ) ) % 10 );
        } while ( Product::where( 'barcode', $barcode )->exists() );

        return $barcode;
    }

    public function hasHistory( Product $product ): bool
    {
        return OrderProduct::where( 'product_id', $product->id )->exists()
            || ProcurementProduct::where( 'product_id', $product->id )->exists();
    }

    /**
     * Products with sales or purchases are archived instead of deleted.
     */
    public function delete( Product $product ): string
    {
        if ( $this->hasHistory( $product ) ) {
            $product->status = 'unavailable';
            $product->save();

            $this->logger->log( 'archived', 'products', sprintf( __( 'Produit %s archivé' ), $product->name ), $product, $product->name );

            return 'archived';
        }

        $name = $product->name;
        $this->products->deleteProductRelations( $product );
        $this->products->deleteProduct( $product );

        $this->logger->log( 'deleted', 'products', sprintf( __( 'Produit %s supprimé' ), $name ), null, $name );

        return 'deleted';
    }
}
