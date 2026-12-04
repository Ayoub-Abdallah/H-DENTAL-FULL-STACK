<?php

namespace App\Services\HDental;

use App\Exceptions\NotAllowedException;
use App\Models\HDental\PurchaseOrder;
use App\Models\HDental\PurchaseOrderItem;
use App\Models\HDental\Reception;
use App\Models\HDental\ReceptionItem;
use App\Models\Procurement;
use App\Models\ProcurementProduct;
use App\Models\Product;
use App\Models\ProductUnitQuantity;
use App\Models\Provider;
use App\Services\ProcurementService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Achats & import: supplier orders with transport, customs and transit fees,
 * and receptions (ordered vs received quantities, lots, expiry dates).
 * Each reception feeds the NexoPOS stock through a delivered procurement,
 * using the landed unit cost (prix de revient).
 */
class PurchaseService
{
    public function __construct(
        protected SequenceService $sequences,
        protected DocumentCalculator $calculator,
        protected ProcurementService $procurementService,
        protected ActivityLogger $logger,
    ) {
        // ...
    }

    /**
     * @param array<string, mixed> $data
     */
    public function save( array $data, ?PurchaseOrder $purchase = null ): PurchaseOrder
    {
        return DB::transaction( function () use ( $data, $purchase ) {
            $isNew = ! $purchase instanceof PurchaseOrder;

            if ( ! $isNew && ! in_array( $purchase->status, [ PurchaseOrder::STATUS_DRAFT, PurchaseOrder::STATUS_ORDERED ] ) ) {
                throw new NotAllowedException( __( 'Une commande déjà réceptionnée ou annulée ne peut plus être modifiée.' ) );
            }

            $provider = Provider::find( $data[ 'provider_id' ] ?? 0 );

            if ( ! $provider instanceof Provider ) {
                throw new NotAllowedException( __( 'Veuillez sélectionner un fournisseur.' ) );
            }

            $items = collect( $data[ 'items' ] ?? [] )
                ->filter( fn( $item ) => ! empty( $item[ 'product_id' ] ) && (float) ( $item[ 'quantity_ordered' ] ?? 0 ) > 0 )
                ->values();

            if ( $items->isEmpty() ) {
                throw new NotAllowedException( __( 'La commande doit contenir au moins un produit avec une quantité.' ) );
            }

            $purchase = $purchase ?? new PurchaseOrder;

            if ( $isNew ) {
                $orderDate = Carbon::parse( $data[ 'order_date' ] ?? ns()->date->toDateString() );
                $purchase->code = $this->sequences->next( 'purchase', (int) $orderDate->format( 'Y' ) );
                $purchase->author_id = Auth::id();
                $purchase->status = ( $data[ 'status' ] ?? '' ) === PurchaseOrder::STATUS_ORDERED ? PurchaseOrder::STATUS_ORDERED : PurchaseOrder::STATUS_DRAFT;
            }

            $currency = strtoupper( $data[ 'currency' ] ?? 'DZD' );

            $purchase->provider_id = $provider->id;
            $purchase->origin = ( $data[ 'origin' ] ?? 'local' ) === 'import' ? 'import' : 'local';
            $purchase->order_date = Carbon::parse( $data[ 'order_date' ] ?? ns()->date->toDateString() )->toDateString();
            $purchase->expected_date = ! empty( $data[ 'expected_date' ] ) ? Carbon::parse( $data[ 'expected_date' ] )->toDateString() : null;
            $purchase->currency = $currency;
            $purchase->exchange_rate = $currency === 'DZD' ? 1 : max( 0.000001, (float) ( $data[ 'exchange_rate' ] ?? 1 ) );
            $purchase->transport_fees = max( 0, (float) ( $data[ 'transport_fees' ] ?? 0 ) );
            $purchase->customs_fees = max( 0, (float) ( $data[ 'customs_fees' ] ?? 0 ) );
            $purchase->transit_fees = max( 0, (float) ( $data[ 'transit_fees' ] ?? 0 ) );
            $purchase->other_fees = max( 0, (float) ( $data[ 'other_fees' ] ?? 0 ) );
            $purchase->fees_allocation = ( $data[ 'fees_allocation' ] ?? 'value' ) === 'quantity' ? 'quantity' : 'value';
            $purchase->supplier_reference = $data[ 'supplier_reference' ] ?? null;
            $purchase->notes = $data[ 'notes' ] ?? null;
            $purchase->save();

            /**
             * Keep received quantities of existing lines when editing.
             */
            $existing = $purchase->items()->get()->keyBy( 'id' );
            $keptIds = [];

            foreach ( $items as $position => $raw ) {
                $product = Product::with( 'unit_quantities.unit' )->find( $raw[ 'product_id' ] );

                if ( ! $product instanceof Product ) {
                    throw new NotAllowedException( __( 'Un produit de la commande n\'existe plus.' ) );
                }

                if ( $product->stock_management !== Product::STOCK_MANAGEMENT_ENABLED ) {
                    throw new NotAllowedException( sprintf( __( 'Le produit « %s » n\'a pas de gestion de stock.' ), $product->name ) );
                }

                $unitQuantity = $product->unit_quantities->firstWhere( 'unit_id', (int) ( $raw[ 'unit_id' ] ?? 0 ) ) ?? $product->unit_quantities->first();

                $item = ! empty( $raw[ 'id' ] ) && $existing->has( $raw[ 'id' ] ) ? $existing->get( $raw[ 'id' ] ) : new PurchaseOrderItem;

                $quantity = (float) $raw[ 'quantity_ordered' ];

                if ( $item->exists && $quantity < $item->quantity_received ) {
                    throw new NotAllowedException( sprintf( __( 'La quantité commandée de « %s » ne peut pas être inférieure à la quantité déjà reçue.' ), $product->name ) );
                }

                $item->purchase_order_id = $purchase->id;
                $item->product_id = $product->id;
                $item->unit_id = $unitQuantity->unit_id;
                $item->name = $product->name;
                $item->sku = $product->sku;
                $item->unit_name = $unitQuantity->unit->name ?? null;
                $item->quantity_ordered = $quantity;
                $item->unit_price = max( 0, (float) ( $raw[ 'unit_price' ] ?? 0 ) );
                $item->total = $this->calculator->round( $quantity * $item->unit_price );
                $item->position = $position;
                $item->save();

                $keptIds[] = $item->id;
            }

            $purchase->items()->whereNotIn( 'id', $keptIds )->where( 'quantity_received', 0 )->delete();

            $this->refreshTotals( $purchase );

            $this->logger->log( $isNew ? 'created' : 'updated', 'purchases', sprintf(
                $isNew ? __( 'Commande fournisseur %s créée (%s)' ) : __( 'Commande fournisseur %s modifiée (%s)' ),
                $purchase->code,
                $provider->first_name
            ), $purchase );

            return $purchase->fresh( [ 'items', 'provider', 'receptions' ] );
        } );
    }

    public function refreshTotals( PurchaseOrder $purchase ): void
    {
        $subtotal = (float) $purchase->items()->sum( 'total' );
        $fees = $purchase->transport_fees + $purchase->customs_fees + $purchase->transit_fees + $purchase->other_fees;

        $purchase->subtotal = $this->calculator->round( $subtotal );
        $purchase->total_fees = $this->calculator->round( $fees );
        $purchase->total = $this->calculator->round( $subtotal * $purchase->exchange_rate + $fees );
        $purchase->save();
    }

    /**
     * Landed unit cost (prix de revient, DZD) per order line:
     * unit price × exchange rate + share of the fees per unit.
     *
     * @return array<int, array{unit_price_dzd: float, fees_per_unit: float, landed_unit_cost: float}>
     */
    public function landedCosts( PurchaseOrder $purchase ): array
    {
        $purchase->loadMissing( 'items' );

        $fees = $purchase->transport_fees + $purchase->customs_fees + $purchase->transit_fees + $purchase->other_fees;
        $totalValue = $purchase->items->sum( fn( $item ) => $item->quantity_ordered * $item->unit_price );
        $totalQuantity = $purchase->items->sum( 'quantity_ordered' );

        return $purchase->items->mapWithKeys( function ( PurchaseOrderItem $item ) use ( $purchase, $fees, $totalValue, $totalQuantity ) {
            $unitPriceDzd = $item->unit_price * $purchase->exchange_rate;

            if ( $purchase->fees_allocation === 'quantity' ) {
                $feesPerUnit = $totalQuantity > 0 ? $fees / $totalQuantity : 0;
            } else {
                $lineShare = $totalValue > 0 ? ( $item->quantity_ordered * $item->unit_price ) / $totalValue : 0;
                $feesPerUnit = $item->quantity_ordered > 0 ? ( $fees * $lineShare ) / $item->quantity_ordered : 0;
            }

            return [
                $item->id => [
                    'unit_price_dzd' => round( $unitPriceDzd, 4 ),
                    'fees_per_unit' => round( $feesPerUnit, 4 ),
                    'landed_unit_cost' => round( $unitPriceDzd + $feesPerUnit, 2 ),
                ],
            ];
        } )->toArray();
    }

    public function markOrdered( PurchaseOrder $purchase ): PurchaseOrder
    {
        if ( $purchase->status !== PurchaseOrder::STATUS_DRAFT ) {
            throw new NotAllowedException( __( 'Seule une commande en brouillon peut être passée.' ) );
        }

        $purchase->status = PurchaseOrder::STATUS_ORDERED;
        $purchase->save();

        $this->logger->log( 'status', 'purchases', sprintf( __( 'Commande fournisseur %s envoyée au fournisseur' ), $purchase->code ), $purchase );

        return $purchase;
    }

    public function cancel( PurchaseOrder $purchase ): PurchaseOrder
    {
        if ( $purchase->receptions()->exists() ) {
            throw new NotAllowedException( __( 'Une commande déjà (partiellement) réceptionnée ne peut pas être annulée.' ) );
        }

        $purchase->status = PurchaseOrder::STATUS_CANCELLED;
        $purchase->save();

        $this->logger->log( 'cancelled', 'purchases', sprintf( __( 'Commande fournisseur %s annulée' ), $purchase->code ), $purchase );

        return $purchase;
    }

    public function delete( PurchaseOrder $purchase ): void
    {
        if ( $purchase->receptions()->exists() ) {
            throw new NotAllowedException( __( 'Impossible de supprimer une commande ayant des réceptions.' ) );
        }

        $this->logger->log( 'deleted', 'purchases', sprintf( __( 'Commande fournisseur %s supprimée' ), $purchase->code ), $purchase );

        $purchase->items()->delete();
        $purchase->delete();
    }

    /**
     * Records a reception: received quantities enter the stock with their
     * lot number, expiry date and landed cost.
     *
     * @param array<string, mixed> $data
     */
    public function receive( PurchaseOrder $purchase, array $data ): Reception
    {
        return DB::transaction( function () use ( $purchase, $data ) {
            if ( in_array( $purchase->status, [ PurchaseOrder::STATUS_CANCELLED, PurchaseOrder::STATUS_RECEIVED ] ) ) {
                throw new NotAllowedException( __( 'Cette commande est clôturée.' ) );
            }

            $purchase->load( 'items', 'provider' );
            $costs = $this->landedCosts( $purchase );

            $lines = collect( $data[ 'items' ] ?? [] )
                ->filter( fn( $line ) => (float) ( $line[ 'quantity' ] ?? 0 ) > 0 )
                ->values();

            if ( $lines->isEmpty() ) {
                throw new NotAllowedException( __( 'Saisissez au moins une quantité reçue.' ) );
            }

            $receptionDate = Carbon::parse( $data[ 'reception_date' ] ?? ns()->date->toDateString() );

            $reception = new Reception;
            $reception->code = $this->sequences->next( 'reception', (int) $receptionDate->format( 'Y' ) );
            $reception->purchase_order_id = $purchase->id;
            $reception->reception_date = $receptionDate->toDateString();
            $reception->supplier_delivery_reference = $data[ 'supplier_delivery_reference' ] ?? null;
            $reception->notes = $data[ 'notes' ] ?? null;
            $reception->author_id = Auth::id();
            $reception->save();

            $procurementProducts = [];
            $receptionItems = [];
            $totalCost = 0;

            foreach ( $lines as $line ) {
                /**
                 * @var PurchaseOrderItem|null $item
                 */
                $item = $purchase->items->firstWhere( 'id', (int) ( $line[ 'purchase_order_item_id' ] ?? 0 ) );

                if ( ! $item instanceof PurchaseOrderItem ) {
                    throw new NotAllowedException( __( 'Une ligne réceptionnée n\'appartient pas à cette commande.' ) );
                }

                $quantity = (float) $line[ 'quantity' ];
                $remaining = $item->quantity_ordered - $item->quantity_received;

                if ( $quantity > $remaining + 0.00001 ) {
                    throw new NotAllowedException( sprintf( __( 'Quantité reçue trop élevée pour « %s » (reste %s).' ), $item->name, $remaining ) );
                }

                $expiration = ! empty( $line[ 'expiration_date' ] ) ? Carbon::parse( $line[ 'expiration_date' ] )->toDateString() : null;
                $unitCost = $costs[ $item->id ][ 'landed_unit_cost' ] ?? $item->unit_price;

                $receptionItem = new ReceptionItem;
                $receptionItem->reception_id = $reception->id;
                $receptionItem->purchase_order_item_id = $item->id;
                $receptionItem->product_id = $item->product_id;
                $receptionItem->unit_id = $item->unit_id;
                $receptionItem->quantity = $quantity;
                $receptionItem->lot_number = trim( (string) ( $line[ 'lot_number' ] ?? '' ) ) ?: null;
                $receptionItem->expiration_date = $expiration;
                $receptionItem->unit_cost = $unitCost;
                $receptionItem->save();

                $receptionItems[] = $receptionItem;

                $item->quantity_received = $item->quantity_received + $quantity;
                $item->save();

                $lineTotal = $this->calculator->round( $unitCost * $quantity );
                $totalCost += $lineTotal;

                $procurementProducts[] = [
                    'product_id' => $item->product_id,
                    'unit_id' => $item->unit_id,
                    'quantity' => $quantity,
                    'purchase_price' => $unitCost,
                    'gross_purchase_price' => $unitCost,
                    'net_purchase_price' => $unitCost,
                    'total_purchase_price' => $lineTotal,
                    'tax_group_id' => 0,
                    'tax_type' => 'inclusive',
                    'tax_value' => 0,
                    'expiration_date' => $expiration,
                ];
            }

            /**
             * Weighted average cost (PMP): computed with the stock known
             * before the reception enters the warehouse.
             */
            $previousStock = collect( $procurementProducts )->mapWithKeys( function ( $line ) {
                $unitQuantity = ProductUnitQuantity::where( 'product_id', $line[ 'product_id' ] )->where( 'unit_id', $line[ 'unit_id' ] )->first();

                return [ $line[ 'product_id' ] . '-' . $line[ 'unit_id' ] => [
                    'quantity' => max( 0, (float) ( $unitQuantity->quantity ?? 0 ) ),
                    'cogs' => (float) ( $unitQuantity->cogs ?? 0 ),
                ] ];
            } );

            $result = $this->procurementService->create( [
                'name' => sprintf( '%s — %s', $reception->code, $purchase->code ),
                'general' => [
                    'provider_id' => $purchase->provider_id,
                    'payment_status' => Procurement::PAYMENT_UNPAID,
                    'delivery_status' => Procurement::DELIVERED,
                    'automatic_approval' => 1,
                    'invoice_reference' => $purchase->supplier_reference ?: $purchase->code,
                    'invoice_date' => $receptionDate->toDateString(),
                    'description' => sprintf( __( 'Réception %s de la commande %s' ), $reception->code, $purchase->code ),
                ],
                'products' => $procurementProducts,
            ] );

            /**
             * @var Procurement $procurement
             */
            $procurement = $result[ 'data' ][ 'procurement' ];
            $reception->procurement_id = $procurement->id;
            $reception->total_cost = $this->calculator->round( $totalCost );
            $reception->save();

            /**
             * Link each reception line to the procured product (lot tracking).
             */
            $procured = ProcurementProduct::where( 'procurement_id', $procurement->id )->orderBy( 'id' )->get()->values();

            foreach ( $receptionItems as $index => $receptionItem ) {
                $procurementProduct = $procured[ $index ] ?? null;

                if ( $procurementProduct instanceof ProcurementProduct ) {
                    $receptionItem->procurement_product_id = $procurementProduct->id;
                    $receptionItem->save();

                    if ( $receptionItem->lot_number ) {
                        ProcurementProduct::where( 'id', $procurementProduct->id )->update( [ 'lot_number' => $receptionItem->lot_number ] );
                    }
                }
            }

            collect( $procurementProducts )->groupBy( fn( $line ) => $line[ 'product_id' ] . '-' . $line[ 'unit_id' ] )->each( function ( $lines, $key ) use ( $previousStock ) {
                $received = $lines->sum( 'quantity' );
                $receivedValue = $lines->sum( fn( $line ) => $line[ 'quantity' ] * $line[ 'purchase_price' ] );
                $before = $previousStock[ $key ];
                $totalQuantity = $before[ 'quantity' ] + $received;

                if ( $totalQuantity <= 0 ) {
                    return;
                }

                [ $productId, $unitId ] = explode( '-', $key );

                ProductUnitQuantity::where( 'product_id', $productId )->where( 'unit_id', $unitId )->update( [
                    'cogs' => round( ( $before[ 'quantity' ] * $before[ 'cogs' ] + $receivedValue ) / $totalQuantity, 2 ),
                ] );
            } );

            $purchase->refresh();
            $purchase->load( 'items' );
            $complete = $purchase->items->every( fn( $item ) => $item->quantity_received + 0.00001 >= $item->quantity_ordered );
            $purchase->status = $complete ? PurchaseOrder::STATUS_RECEIVED : PurchaseOrder::STATUS_PARTIALLY_RECEIVED;
            $purchase->save();

            $this->logger->log( 'received', 'purchases', sprintf(
                __( 'Réception %s enregistrée pour la commande %s (%s)' ),
                $reception->code,
                $purchase->code,
                $complete ? __( 'complète' ) : __( 'partielle' )
            ), $reception, null, [ 'procurement_id' => $procurement->id ] );

            return $reception->fresh( [ 'items.product', 'purchaseOrder' ] );
        } );
    }
}
