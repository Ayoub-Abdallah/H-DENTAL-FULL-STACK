<?php

namespace App\Services\HDental;

use App\Exceptions\NotAllowedException;
use App\Models\HDental\DeliveryNote;
use App\Models\HDental\DeliveryNoteItem;
use App\Models\HDental\Quote;
use App\Models\Order;
use App\Models\OrderProduct;
use App\Models\Product;
use App\Models\ProductHistory;
use App\Models\ProductUnitQuantity;
use App\Services\ProductService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Bons de livraison: total or partial deliveries of a quote, an invoice
 * or a direct delivery. Stock leaves the warehouse when a BL is validated,
 * unless the goods were already invoiced (the invoice already moved it).
 */
class DeliveryNoteService
{
    public function __construct(
        protected SequenceService $sequences,
        protected CatalogService $catalog,
        protected DocumentCalculator $calculator,
        protected ProductService $productService,
        protected ActivityLogger $logger,
    ) {
        // ...
    }

    /**
     * @param array<string, mixed> $data
     */
    public function save( array $data, ?DeliveryNote $deliveryNote = null ): DeliveryNote
    {
        return DB::transaction( function () use ( $data, $deliveryNote ) {
            $isNew = ! $deliveryNote instanceof DeliveryNote;

            if ( ! $isNew && $deliveryNote->status !== DeliveryNote::STATUS_DRAFT ) {
                throw new NotAllowedException( __( 'Seul un bon de livraison en brouillon peut être modifié.' ) );
            }

            $customer = $this->catalog->customerOrFail( (int) ( $data[ 'customer_id' ] ?? 0 ) );
            $quote = ! empty( $data[ 'quote_id' ] ) ? Quote::find( $data[ 'quote_id' ] ) : null;
            $order = ! empty( $data[ 'order_id' ] ) ? Order::find( $data[ 'order_id' ] ) : null;

            if ( $quote && (int) $quote->customer_id !== (int) $customer->id ) {
                throw new NotAllowedException( __( 'Le devis sélectionné appartient à un autre client.' ) );
            }

            if ( $order && (int) $order->customer_id !== (int) $customer->id ) {
                throw new NotAllowedException( __( 'La facture sélectionnée appartient à un autre client.' ) );
            }

            $deliveryNote = $deliveryNote ?? new DeliveryNote;

            if ( $isNew ) {
                $deliveryNote->code = $this->sequences->next( 'delivery' );
                $deliveryNote->status = DeliveryNote::STATUS_DRAFT;
                $deliveryNote->author_id = Auth::id();
            }

            $deliveryNote->customer_id = $customer->id;
            $deliveryNote->quote_id = $quote?->id;
            $deliveryNote->order_id = $order?->id;
            $deliveryNote->delivery_date = Carbon::parse( $data[ 'delivery_date' ] ?? ns()->date->toDateString() )->toDateString();
            $deliveryNote->delivery_address = $data[ 'delivery_address' ] ?? null;
            $deliveryNote->recipient_name = $data[ 'recipient_name' ] ?? null;
            $deliveryNote->driver_name = $data[ 'driver_name' ] ?? null;
            $deliveryNote->notes = $data[ 'notes' ] ?? null;
            $deliveryNote->save();

            $remaining = $quote ? $this->remainingForQuote( $quote, $deliveryNote->id ) : ( $order ? $this->remainingForOrder( $order, $deliveryNote->id ) : [] );

            $deliveryNote->items()->delete();

            $total = 0;
            $position = 0;

            foreach ( $data[ 'items' ] ?? [] as $raw ) {
                $line = $this->catalog->resolveLine( array_merge( $raw, [ 'quantity' => $raw[ 'quantity_delivered' ] ?? 0 ] ) );
                $delivered = max( 0, (float) ( $raw[ 'quantity_delivered' ] ?? 0 ) );
                $sourceItemId = $raw[ 'source_item_id' ] ?? null;

                if ( $sourceItemId && isset( $remaining[ $sourceItemId ] ) ) {
                    $ordered = $remaining[ $sourceItemId ][ 'ordered' ];

                    if ( $delivered > $remaining[ $sourceItemId ][ 'remaining' ] + 0.00001 ) {
                        throw new NotAllowedException( sprintf(
                            __( 'Quantité livrée trop élevée pour « %s » : reste à livrer %s.' ),
                            $line[ 'name' ],
                            $remaining[ $sourceItemId ][ 'remaining' ]
                        ) );
                    }
                } else {
                    $ordered = max( $delivered, (float) ( $raw[ 'quantity_ordered' ] ?? $delivered ) );
                }

                if ( $delivered <= 0 && ! $sourceItemId ) {
                    continue;
                }

                $item = new DeliveryNoteItem;
                $item->delivery_note_id = $deliveryNote->id;
                $item->source_type = $quote ? 'quote' : ( $order ? 'order' : null );
                $item->source_item_id = $sourceItemId;
                $item->product_id = $line[ 'product_id' ];
                $item->unit_id = $line[ 'unit_id' ];
                $item->unit_quantity_id = $line[ 'unit_quantity_id' ];
                $item->name = $line[ 'name' ];
                $item->sku = $line[ 'sku' ];
                $item->unit_name = $line[ 'unit_name' ];
                $item->quantity_ordered = $ordered;
                $item->quantity_delivered = $delivered;
                $item->unit_price = $line[ 'unit_price' ];
                $item->discount_percentage = $line[ 'discount_percentage' ];
                $item->total = $this->calculator->lineTotal( $delivered, $line[ 'unit_price' ], $line[ 'discount_percentage' ] );
                $item->position = $position++;
                $item->save();

                $total += $item->total;
            }

            if ( $deliveryNote->items()->where( 'quantity_delivered', '>', 0 )->count() === 0 ) {
                throw new NotAllowedException( __( 'Le bon de livraison doit contenir au moins une quantité livrée.' ) );
            }

            $deliveryNote->total = $this->calculator->round( $total );
            $deliveryNote->save();

            $this->logger->log( $isNew ? 'created' : 'updated', 'delivery-notes', sprintf(
                $isNew ? __( 'Bon de livraison %s créé pour %s' ) : __( 'Bon de livraison %s modifié' ),
                $deliveryNote->code,
                $this->catalog->customerName( $customer )
            ), $deliveryNote );

            if ( ! empty( $data[ 'validate' ] ) ) {
                $this->validate( $deliveryNote );
            }

            return $deliveryNote->fresh( [ 'items', 'customer' ] );
        } );
    }

    /**
     * Validates the delivery: stock exits (when needed) and status computing.
     */
    public function validate( DeliveryNote $deliveryNote ): DeliveryNote
    {
        return DB::transaction( function () use ( $deliveryNote ) {
            if ( $deliveryNote->status !== DeliveryNote::STATUS_DRAFT ) {
                throw new NotAllowedException( __( 'Ce bon de livraison est déjà validé.' ) );
            }

            $deliveryNote->loadMissing( 'items' );

            /**
             * Goods already invoiced left the stock with the invoice.
             */
            if ( empty( $deliveryNote->order_id ) ) {
                $this->assertStockAvailable( $deliveryNote );

                foreach ( $deliveryNote->items as $item ) {
                    $this->moveStock( $item, ProductHistory::ACTION_REMOVED, sprintf( __( 'Sortie de stock — %s' ), $deliveryNote->code ) );
                }

                $deliveryNote->stock_moved = true;
            }

            $deliveryNote->validated_at = now();
            $deliveryNote->status = DeliveryNote::STATUS_DELIVERED;
            $deliveryNote->save();

            $this->refreshStatus( $deliveryNote );

            $this->logger->log( 'validated', 'delivery-notes', sprintf( __( 'Bon de livraison %s validé (%s)' ), $deliveryNote->code, $deliveryNote->status === DeliveryNote::STATUS_PARTIAL ? __( 'livraison partielle' ) : __( 'livraison totale' ) ), $deliveryNote );

            /**
             * A quote being delivered is considered accepted.
             */
            if ( $deliveryNote->quote_id ) {
                $quote = Quote::find( $deliveryNote->quote_id );
                if ( $quote instanceof Quote && in_array( $quote->status, [ Quote::STATUS_DRAFT, Quote::STATUS_SENT ] ) ) {
                    $quote->status = Quote::STATUS_ACCEPTED;
                    $quote->accepted_at = now();
                    $quote->save();
                }
            }

            return $deliveryNote;
        } );
    }

    /**
     * Partial (some quantities remain) or delivered (everything shipped).
     */
    public function refreshStatus( DeliveryNote $deliveryNote ): void
    {
        if ( ! in_array( $deliveryNote->status, [ DeliveryNote::STATUS_PARTIAL, DeliveryNote::STATUS_DELIVERED ] ) ) {
            return;
        }

        $remaining = [];

        if ( $deliveryNote->quote_id && $quote = Quote::find( $deliveryNote->quote_id ) ) {
            $remaining = $this->remainingForQuote( $quote );
        } elseif ( $deliveryNote->order_id && $order = Order::find( $deliveryNote->order_id ) ) {
            $remaining = $this->remainingForOrder( $order );
        } else {
            $deliveryNote->loadMissing( 'items' );
            $remaining = $deliveryNote->items->map( fn( $item ) => [
                'remaining' => max( 0, $item->quantity_ordered - $item->quantity_delivered ),
            ] )->toArray();
        }

        $hasRemaining = collect( $remaining )->contains( fn( $line ) => $line[ 'remaining' ] > 0.00001 );

        $deliveryNote->status = $hasRemaining ? DeliveryNote::STATUS_PARTIAL : DeliveryNote::STATUS_DELIVERED;
        $deliveryNote->save();
    }

    /**
     * Cancels a delivery note and returns the stock when it was moved.
     */
    public function cancel( DeliveryNote $deliveryNote ): DeliveryNote
    {
        return DB::transaction( function () use ( $deliveryNote ) {
            if ( $deliveryNote->status === DeliveryNote::STATUS_INVOICED || $deliveryNote->invoiced_order_id ) {
                throw new NotAllowedException( __( 'Un bon de livraison facturé ne peut pas être annulé. Annulez d\'abord la facture.' ) );
            }

            if ( $deliveryNote->status === DeliveryNote::STATUS_CANCELLED ) {
                throw new NotAllowedException( __( 'Ce bon de livraison est déjà annulé.' ) );
            }

            if ( $deliveryNote->stock_moved ) {
                foreach ( $deliveryNote->items as $item ) {
                    $this->moveStock( $item, ProductHistory::ACTION_RETURNED, sprintf( __( 'Annulation — %s' ), $deliveryNote->code ) );
                }

                $deliveryNote->stock_moved = false;
            }

            $deliveryNote->status = DeliveryNote::STATUS_CANCELLED;
            $deliveryNote->save();

            $this->logger->log( 'cancelled', 'delivery-notes', sprintf( __( 'Bon de livraison %s annulé' ), $deliveryNote->code ), $deliveryNote );

            /**
             * Other notes of the same source may become "partial" again.
             */
            DeliveryNote::where( 'id', '<>', $deliveryNote->id )
                ->where( function ( $query ) use ( $deliveryNote ) {
                    $query->when( $deliveryNote->quote_id, fn( $q ) => $q->where( 'quote_id', $deliveryNote->quote_id ) )
                        ->when( $deliveryNote->order_id, fn( $q ) => $q->where( 'order_id', $deliveryNote->order_id ) );
                } )
                ->when( ! $deliveryNote->quote_id && ! $deliveryNote->order_id, fn( $q ) => $q->whereRaw( '1 = 0' ) )
                ->whereIn( 'status', [ DeliveryNote::STATUS_PARTIAL, DeliveryNote::STATUS_DELIVERED ] )
                ->get()
                ->each( fn( $note ) => $this->refreshStatus( $note ) );

            return $deliveryNote;
        } );
    }

    public function delete( DeliveryNote $deliveryNote ): void
    {
        if ( $deliveryNote->status !== DeliveryNote::STATUS_DRAFT ) {
            throw new NotAllowedException( __( 'Seul un bon de livraison en brouillon peut être supprimé. Utilisez l\'annulation sinon.' ) );
        }

        $this->logger->log( 'deleted', 'delivery-notes', sprintf( __( 'Bon de livraison %s supprimé' ), $deliveryNote->code ), $deliveryNote );

        $deliveryNote->items()->delete();
        $deliveryNote->delete();
    }

    /**
     * Before an invoice records the sale of goods already shipped by a BL,
     * the BL hands the quantities back so that the order deducts them once.
     */
    public function releaseStockForInvoicing( DeliveryNote $deliveryNote ): void
    {
        if ( ! $deliveryNote->stock_moved ) {
            return;
        }

        foreach ( $deliveryNote->items as $item ) {
            $this->moveStock( $item, ProductHistory::ACTION_ADDED, sprintf( __( 'Transfert vers facture — %s' ), $deliveryNote->code ) );
        }

        $deliveryNote->stock_moved = false;
        $deliveryNote->save();
    }

    /**
     * Ordered / delivered / remaining quantities per quote line.
     *
     * @return array<int, array{ordered: float, delivered: float, remaining: float}>
     */
    public function remainingForQuote( Quote $quote, ?int $ignoreDeliveryNoteId = null ): array
    {
        $quote->loadMissing( 'items' );

        $delivered = $this->deliveredQuantities( 'quote_id', $quote->id, $ignoreDeliveryNoteId );

        return $quote->items->mapWithKeys( fn( $item ) => [
            $item->id => [
                'ordered' => (float) $item->quantity,
                'delivered' => (float) ( $delivered[ $item->id ] ?? 0 ),
                'remaining' => max( 0, (float) $item->quantity - (float) ( $delivered[ $item->id ] ?? 0 ) ),
            ],
        ] )->toArray();
    }

    /**
     * @return array<int, array{ordered: float, delivered: float, remaining: float}>
     */
    public function remainingForOrder( Order $order, ?int $ignoreDeliveryNoteId = null ): array
    {
        $delivered = $this->deliveredQuantities( 'order_id', $order->id, $ignoreDeliveryNoteId );

        return OrderProduct::where( 'order_id', $order->id )->get()->mapWithKeys( fn( $item ) => [
            $item->id => [
                'ordered' => (float) $item->quantity,
                'delivered' => (float) ( $delivered[ $item->id ] ?? 0 ),
                'remaining' => max( 0, (float) $item->quantity - (float) ( $delivered[ $item->id ] ?? 0 ) ),
            ],
        ] )->toArray();
    }

    /**
     * Lines pre-filled for a new BL coming from a quote or an invoice.
     *
     * @return array<int, array<string, mixed>>
     */
    public function linesForSource( ?Quote $quote = null, ?Order $order = null ): array
    {
        if ( $quote ) {
            $remaining = $this->remainingForQuote( $quote );

            return $quote->items->map( fn( $item ) => [
                'source_item_id' => $item->id,
                'product_id' => $item->product_id,
                'unit_quantity_id' => $item->unit_quantity_id,
                'unit_id' => $item->unit_id,
                'name' => $item->name,
                'sku' => $item->sku,
                'unit_name' => $item->unit_name,
                'unit_price' => (float) $item->unit_price,
                'discount_percentage' => (float) $item->discount_percentage,
                'quantity_ordered' => $remaining[ $item->id ][ 'ordered' ],
                'quantity_already_delivered' => $remaining[ $item->id ][ 'delivered' ],
                'quantity_remaining' => $remaining[ $item->id ][ 'remaining' ],
                'quantity_delivered' => $remaining[ $item->id ][ 'remaining' ],
            ] )->values()->toArray();
        }

        if ( $order ) {
            $remaining = $this->remainingForOrder( $order );

            return OrderProduct::with( 'unit' )->where( 'order_id', $order->id )->get()->map( fn( $item ) => [
                'source_item_id' => $item->id,
                'product_id' => $item->product_id,
                'unit_quantity_id' => $item->unit_quantity_id,
                'unit_id' => $item->unit_id,
                'name' => $item->name,
                'sku' => $item->product->sku ?? null,
                'unit_name' => $item->unit_name ?? ( $item->unit->name ?? null ),
                'unit_price' => (float) $item->unit_price,
                'discount_percentage' => (float) $item->discount_percentage,
                'quantity_ordered' => $remaining[ $item->id ][ 'ordered' ],
                'quantity_already_delivered' => $remaining[ $item->id ][ 'delivered' ],
                'quantity_remaining' => $remaining[ $item->id ][ 'remaining' ],
                'quantity_delivered' => $remaining[ $item->id ][ 'remaining' ],
            ] )->values()->toArray();
        }

        return [];
    }

    /**
     * @return array<int, float>
     */
    protected function deliveredQuantities( string $column, int $id, ?int $ignoreDeliveryNoteId = null ): array
    {
        return DeliveryNoteItem::query()
            ->join( 'hdental_delivery_notes as dn', 'dn.id', '=', 'hdental_delivery_note_items.delivery_note_id' )
            ->where( 'dn.' . $column, $id )
            ->whereIn( 'dn.status', [ DeliveryNote::STATUS_PARTIAL, DeliveryNote::STATUS_DELIVERED, DeliveryNote::STATUS_INVOICED ] )
            ->when( $ignoreDeliveryNoteId, fn( $q ) => $q->where( 'dn.id', '<>', $ignoreDeliveryNoteId ) )
            ->groupBy( 'hdental_delivery_note_items.source_item_id' )
            ->selectRaw( 'hdental_delivery_note_items.source_item_id as source_item_id, SUM(hdental_delivery_note_items.quantity_delivered) as delivered' )
            ->pluck( 'delivered', 'source_item_id' )
            ->map( fn( $value ) => (float) $value )
            ->toArray();
    }

    protected function assertStockAvailable( DeliveryNote $deliveryNote ): void
    {
        $required = $deliveryNote->items
            ->filter( fn( $item ) => $item->product_id && $item->unit_quantity_id && $item->quantity_delivered > 0 )
            ->groupBy( 'unit_quantity_id' )
            ->map( fn( $items ) => $items->sum( 'quantity_delivered' ) );

        foreach ( $required as $unitQuantityId => $quantity ) {
            $unitQuantity = ProductUnitQuantity::with( 'product', 'unit' )->find( $unitQuantityId );

            if ( ! $unitQuantity || $unitQuantity->product?->stock_management !== Product::STOCK_MANAGEMENT_ENABLED ) {
                continue;
            }

            if ( (float) $unitQuantity->quantity + 0.00001 < $quantity ) {
                throw new NotAllowedException( sprintf(
                    __( 'Stock insuffisant pour « %s » : disponible %s %s, demandé %s.' ),
                    $unitQuantity->product->name,
                    (float) $unitQuantity->quantity,
                    $unitQuantity->unit->name ?? '',
                    $quantity
                ) );
            }
        }
    }

    protected function moveStock( DeliveryNoteItem $item, string $action, string $description ): void
    {
        if ( ! $item->product_id || $item->quantity_delivered <= 0 ) {
            return;
        }

        $product = Product::find( $item->product_id );

        if ( ! $product instanceof Product || $product->stock_management !== Product::STOCK_MANAGEMENT_ENABLED ) {
            return;
        }

        $this->productService->stockAdjustment( $action, [
            'product_id' => $item->product_id,
            'unit_id' => $item->unit_id,
            'quantity' => $item->quantity_delivered,
            'unit_price' => $item->unit_price,
            'total_price' => $this->calculator->round( $item->unit_price * $item->quantity_delivered ),
            'description' => $description,
        ] );
    }
}
