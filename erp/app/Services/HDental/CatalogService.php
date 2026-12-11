<?php

namespace App\Services\HDental;

use App\Exceptions\NotAllowedException;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductUnitQuantity;
use Illuminate\Support\Collection;

/**
 * Product lookups shared by the document editors (devis, BL, factures, achats).
 */
class CatalogService
{
    /**
     * Search products by name, reference (SKU) or barcode.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function search( string $term = '', int $limit = 20, ?int $categoryId = null ): Collection
    {
        $term = trim( $term );

        $query = Product::query()
            ->with( [ 'unit_quantities.unit', 'category', 'brand' ] )
            ->where( 'type', '<>', Product::TYPE_GROUPED )
            ->where( 'status', 'available' );

        if ( $term !== '' ) {
            $query->where( function ( $query ) use ( $term ) {
                $query->where( 'name', 'like', '%' . $term . '%' )
                    ->orWhere( 'sku', 'like', '%' . $term . '%' )
                    ->orWhere( 'barcode', 'like', '%' . $term . '%' )
                    ->orWhereHas( 'unit_quantities', fn( $q ) => $q->where( 'barcode', $term ) );
            } );
        }

        if ( $categoryId ) {
            $query->where( 'category_id', $categoryId );
        }

        return $query->orderBy( 'name' )
            ->limit( $limit )
            ->get()
            ->flatMap( fn( Product $product ) => $this->describe( $product ) )
            ->values();
    }

    /**
     * Price at the counter (POS, quotes, delivery notes, invoices): the wholesale price, or the retail
     * price when no wholesale price is set.
     */
    public function counterPrice( ProductUnitQuantity $unitQuantity ): float
    {
        $wholesale = (float) ( $unitQuantity->wholesale_price_gross ?: $unitQuantity->wholesale_price );

        return $wholesale > 0 ? $wholesale : (float) $unitQuantity->sale_price;
    }

    /**
     * Price on the online shop.
     */
    public function retailPrice( ProductUnitQuantity $unitQuantity ): float
    {
        return (float) $unitQuantity->sale_price;
    }

    /**
     * One entry per sellable unit of the product.
     * sale_price is the price used at the counter (wholesale); retail_price the online price.
     *
     * @return array<int, array<string, mixed>>
     */
    public function describe( Product $product ): array
    {
        return $product->unit_quantities
            ->filter( fn( ProductUnitQuantity $unitQuantity ) => $unitQuantity->unit !== null )
            ->map( fn( ProductUnitQuantity $unitQuantity ) => [
                'product_id' => $product->id,
                'unit_quantity_id' => $unitQuantity->id,
                'unit_id' => $unitQuantity->unit_id,
                'unit_name' => $unitQuantity->unit->name,
                'name' => $product->name,
                'sku' => $product->sku,
                'barcode' => $product->barcode,
                'category' => $product->category->name ?? null,
                'brand' => $product->brand->name ?? null,
                'sale_price' => $this->counterPrice( $unitQuantity ),
                'wholesale_price' => $this->counterPrice( $unitQuantity ),
                'retail_price' => $this->retailPrice( $unitQuantity ),
                'cost' => (float) $unitQuantity->cogs,
                'stock' => (float) $unitQuantity->quantity,
                'low_quantity' => (float) $unitQuantity->low_quantity,
                'stock_management' => $product->stock_management === Product::STOCK_MANAGEMENT_ENABLED,
                'category_id' => $product->category_id,
                'thumbnail' => $unitQuantity->preview_url ?: null,
            ] )
            ->values()
            ->toArray();
    }

    /**
     * Normalizes a document line coming from the UI and validates the product/unit.
     *
     * @param  array<string, mixed> $line
     * @return array<string, mixed>
     */
    public function resolveLine( array $line ): array
    {
        $quantity = (float) ( $line[ 'quantity' ] ?? $line[ 'quantity_ordered' ] ?? 0 );

        if ( ! empty( $line[ 'product_id' ] ) ) {
            $product = Product::with( 'unit_quantities.unit' )->find( $line[ 'product_id' ] );

            if ( ! $product instanceof Product ) {
                throw new NotAllowedException( __( 'Un produit sélectionné n\'existe plus.' ) );
            }

            $unitQuantity = $product->unit_quantities->firstWhere( 'id', (int) ( $line[ 'unit_quantity_id' ] ?? 0 ) )
                ?? $product->unit_quantities->firstWhere( 'unit_id', (int) ( $line[ 'unit_id' ] ?? 0 ) )
                ?? $product->unit_quantities->first();

            if ( ! $unitQuantity instanceof ProductUnitQuantity ) {
                throw new NotAllowedException( sprintf( __( 'Le produit « %s » n\'a aucune unité de vente.' ), $product->name ) );
            }

            return [
                'product_id' => $product->id,
                'unit_quantity_id' => $unitQuantity->id,
                'unit_id' => $unitQuantity->unit_id,
                'unit_name' => $unitQuantity->unit->name ?? null,
                'name' => trim( (string) ( $line[ 'name' ] ?? '' ) ) ?: $product->name,
                'sku' => $product->sku,
                'quantity' => $quantity,
                'unit_price' => (float) ( $line[ 'unit_price' ] ?? $this->counterPrice( $unitQuantity ) ),
                'discount_percentage' => (float) ( $line[ 'discount_percentage' ] ?? 0 ),
                'stock_management' => $product->stock_management === Product::STOCK_MANAGEMENT_ENABLED,
            ];
        }

        $name = trim( (string) ( $line[ 'name' ] ?? '' ) );

        if ( $name === '' ) {
            throw new NotAllowedException( __( 'Chaque ligne doit contenir un produit ou une désignation.' ) );
        }

        return [
            'product_id' => null,
            'unit_quantity_id' => null,
            'unit_id' => null,
            'unit_name' => $line[ 'unit_name' ] ?? null,
            'name' => $name,
            'sku' => $line[ 'sku' ] ?? null,
            'quantity' => $quantity,
            'unit_price' => (float) ( $line[ 'unit_price' ] ?? 0 ),
            'discount_percentage' => (float) ( $line[ 'discount_percentage' ] ?? 0 ),
            'stock_management' => false,
        ];
    }

    public function customerOrFail( int $customerId ): Customer
    {
        $customer = Customer::find( $customerId );

        if ( ! $customer instanceof Customer ) {
            throw new NotAllowedException( __( 'Veuillez sélectionner un client valide.' ) );
        }

        return $customer;
    }

    public function customerName( ?Customer $customer ): string
    {
        if ( ! $customer instanceof Customer ) {
            return __( 'Client comptoir' );
        }

        return trim( ( $customer->first_name ?? '' ) . ' ' . ( $customer->last_name ?? '' ) ) ?: $customer->username;
    }
}
