<?php

namespace App\Services\HDental;

use App\Exceptions\NotAllowedException;
use App\Models\HDental\DeliveryNote;
use App\Models\HDental\DeliveryNoteItem;
use App\Models\HDental\DocumentRevision;
use App\Models\HDental\Invoice;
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
            $deliveryNote->tax_rate = $this->tvaRateFor( $data, $isNew ? null : $deliveryNote, $quote, $order );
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
     * TVA shown on a delivery note: the user's choice, else the rate of the devis / facture it delivers,
     * else the setting « TVA sur les bons de livraison » (off by default).
     *
     * @param array<string, mixed> $data
     */
    protected function tvaRateFor( array $data, ?DeliveryNote $existing, ?Quote $quote, ?Order $order ): float
    {
        $tva = app( TvaService::class );
        $current = $existing?->tax_rate;

        if ( $current === null && ! array_key_exists( 'apply_tva', $data ) ) {
            if ( $quote instanceof Quote ) {
                return (float) $quote->tax_rate;
            }

            if ( $order instanceof Order ) {
                return $tva->orderRate( $order );
            }
        }

        return $tva->rateFor( TvaService::DOC_DELIVERY, $data, $current !== null ? (float) $current : null );
    }

    /**
     * Totals of a delivery note (its total is HT; TVA on top when it has a rate).
     *
     * @return array{total_without_tax: float, tax_rate: float, tax_amount: float, total: float}
     */
    public function totals( DeliveryNote $deliveryNote ): array
    {
        return $this->calculator->taxOnTop( (float) $deliveryNote->total, (float) $deliveryNote->tax_rate );
    }

    /**
     * What saving changes to a validated delivery note would do: the invoice that has to follow it and its new
     * total, and the money to give back when that invoice was already paid beyond its new total.
     *
     * @param  array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function previewRevision( DeliveryNote $deliveryNote, array $data ): array
    {
        $deliveryNote->loadMissing( 'items' );
        $items = $this->revisedItems( $deliveryNote, $data[ 'items' ] ?? [] );
        $plan = $this->invoicePlan( $deliveryNote, $items );

        $result = [
            'invoice' => null,
            'invoice_update' => false,
            'can_invoice' => $this->canBeInvoiced( $deliveryNote ),
        ];

        if ( $plan !== null ) {
            $preview = app( InvoiceRevisionService::class )->preview( $plan[ 'invoice' ], [ 'items' => $plan[ 'items' ] ] );
            $result = array_merge( $result, $preview, [
                'invoice' => $plan[ 'invoice' ]->number,
                'invoice_order_id' => $plan[ 'invoice' ]->order_id,
                'invoice_update' => true,
            ] );
        } elseif ( $deliveryNote->invoiced_order_id || $deliveryNote->order_id ) {
            $result[ 'invoice' ] = Invoice::where( 'order_id', $deliveryNote->invoiced_order_id ?: $deliveryNote->order_id )->value( 'number' );
        }

        return $result;
    }

    /**
     * Changes a delivery note that was already validated (or invoiced):
     * - stock follows the differences when the note moved it;
     * - an invoiced note updates its invoice with the same quantities and prices;
     * - a note delivering an invoice may deliver more than invoiced only when the invoice is updated too.
     *
     * @param array<string, mixed> $data items, delivery_date, delivery_address, recipient_name, driver_name, notes,
     *                                   reason, update_invoice, give_back, refund_method
     */
    public function revise( DeliveryNote $deliveryNote, array $data ): DeliveryNote
    {
        if ( $deliveryNote->status === DeliveryNote::STATUS_DRAFT ) {
            return $this->save( array_merge( [ 'customer_id' => $deliveryNote->customer_id, 'quote_id' => $deliveryNote->quote_id, 'order_id' => $deliveryNote->order_id ], $data ), $deliveryNote );
        }

        return DB::transaction( function () use ( $deliveryNote, $data ) {
            if ( $deliveryNote->status === DeliveryNote::STATUS_CANCELLED ) {
                throw new NotAllowedException( __( 'Un bon de livraison annulé ne peut pas être modifié.' ) );
            }

            $reason = trim( (string) ( $data[ 'reason' ] ?? '' ) );

            if ( mb_strlen( $reason ) < 3 ) {
                throw new NotAllowedException( __( 'Indiquez le motif de la modification (il est conservé dans l\'historique du bon de livraison).' ) );
            }

            $deliveryNote->load( 'items' );
            $before = $this->snapshot( $deliveryNote );
            $items = $this->revisedItems( $deliveryNote, $data[ 'items' ] ?? [] );
            $plan = $this->invoicePlan( $deliveryNote, $items );

            if ( $plan !== null && empty( $data[ 'update_invoice' ] ) ) {
                throw new NotAllowedException( sprintf(
                    $deliveryNote->invoiced_order_id
                        ? __( 'Ce bon de livraison est facturé sur %s : confirmez la mise à jour de la facture avec les nouvelles quantités.' )
                        : __( 'Les quantités livrées dépassent la facture %s : confirmez la mise à jour de la facture.' ),
                    $plan[ 'invoice' ]->number
                ) );
            }

            /**
             * A note that took the goods out of the warehouse moves only the differences.
             */
            if ( $deliveryNote->stock_moved ) {
                $this->moveDifferences( $deliveryNote, $items );
            }

            $deliveryNote->delivery_date = Carbon::parse( $data[ 'delivery_date' ] ?? $deliveryNote->delivery_date )->toDateString();

            foreach ( [ 'delivery_address', 'recipient_name', 'driver_name', 'notes' ] as $field ) {
                if ( array_key_exists( $field, $data ) ) {
                    $deliveryNote->$field = $data[ $field ];
                }
            }

            if ( array_key_exists( 'apply_tva', $data ) ) {
                $deliveryNote->tax_rate = app( TvaService::class )->rateFor( TvaService::DOC_DELIVERY, $data, (float) $deliveryNote->tax_rate );
            }

            $deliveryNote->save();
            $this->replaceItems( $deliveryNote, $items );

            $invoiceNumber = null;

            if ( $plan !== null ) {
                app( InvoiceRevisionService::class )->revise( $plan[ 'invoice' ], [
                    'items' => $plan[ 'items' ],
                    'reason' => sprintf( __( 'Bon de livraison %s modifié : %s' ), $deliveryNote->code, $reason ),
                    'give_back' => $data[ 'give_back' ] ?? null,
                    'refund_method' => $data[ 'refund_method' ] ?? null,
                ], [ 'from_delivery_note' => $deliveryNote->id ] );

                $invoiceNumber = $plan[ 'invoice' ]->number;

                /**
                 * Lines added to a note delivering an invoice now point to the new invoice lines.
                 */
                if ( $deliveryNote->order_id ) {
                    $this->linkToInvoiceLines( $deliveryNote );
                }
            }

            $deliveryNote->refresh();

            if ( in_array( $deliveryNote->status, [ DeliveryNote::STATUS_PARTIAL, DeliveryNote::STATUS_DELIVERED ], true ) ) {
                $this->refreshStatus( $deliveryNote );
            }

            $after = $this->snapshot( $deliveryNote->fresh( 'items' ) );

            $revision = new DocumentRevision;
            $revision->document_type = DocumentRevision::TYPE_DELIVERY_NOTE;
            $revision->document_id = $deliveryNote->id;
            $revision->order_id = $deliveryNote->invoiced_order_id ?: $deliveryNote->order_id;
            $revision->revision = DocumentRevision::where( 'document_type', DocumentRevision::TYPE_DELIVERY_NOTE )->where( 'document_id', $deliveryNote->id )->count() + 1;
            $revision->reason = $reason;
            $revision->before = $before;
            $revision->after = $after;
            $revision->linked = array_filter( [ 'invoice' => $invoiceNumber ] );
            $revision->total_before = $before[ 'total' ];
            $revision->total_after = $after[ 'total' ];
            $revision->author_id = Auth::id();
            $revision->save();

            $this->logger->log( 'updated', 'delivery-notes', sprintf(
                __( 'Bon de livraison %s modifié%s : %s' ),
                $deliveryNote->code,
                $invoiceNumber ? sprintf( __( ' (facture %s mise à jour)' ), $invoiceNumber ) : '',
                $reason
            ), $deliveryNote, $deliveryNote->code, [ 'revision' => $revision->revision ] );

            return $deliveryNote->fresh( [ 'items', 'customer' ] );
        } );
    }

    /**
     * A validated note not invoiced yet, which does not come from an invoice, can be invoiced.
     */
    public function canBeInvoiced( DeliveryNote $deliveryNote ): bool
    {
        return $deliveryNote->isValidated()
            && $deliveryNote->status !== DeliveryNote::STATUS_INVOICED
            && ! $deliveryNote->invoiced_order_id
            && ! $deliveryNote->order_id;
    }

    /**
     * New lines of a validated note, checked against what its quote still allows.
     *
     * @param  array<int, array<string, mixed>> $raw
     * @return array<int, array<string, mixed>>
     */
    protected function revisedItems( DeliveryNote $deliveryNote, array $raw ): array
    {
        $quote = $deliveryNote->quote_id ? Quote::find( $deliveryNote->quote_id ) : null;
        $remaining = $quote ? $this->remainingForQuote( $quote, $deliveryNote->id ) : [];
        $items = [];

        foreach ( $raw as $line ) {
            $resolved = $this->catalog->resolveLine( array_merge( $line, [ 'quantity' => $line[ 'quantity_delivered' ] ?? 0 ] ) );
            $delivered = round( max( 0, (float) ( $line[ 'quantity_delivered' ] ?? 0 ) ), 5 );
            $sourceItemId = $line[ 'source_item_id' ] ?? null;

            if ( $quote && $sourceItemId && isset( $remaining[ $sourceItemId ] ) && $delivered > $remaining[ $sourceItemId ][ 'remaining' ] + 0.00001 ) {
                throw new NotAllowedException( sprintf(
                    __( 'Quantité livrée trop élevée pour « %s » : le devis n\'en prévoit plus que %s. Modifiez d\'abord le devis.' ),
                    $resolved[ 'name' ],
                    $remaining[ $sourceItemId ][ 'remaining' ]
                ) );
            }

            if ( $delivered <= 0 && ! $sourceItemId ) {
                continue;
            }

            if ( empty( $resolved[ 'product_id' ] ) && ( $deliveryNote->invoiced_order_id || $deliveryNote->order_id ) ) {
                throw new NotAllowedException( __( 'Un bon de livraison lié à une facture ne contient que des produits du catalogue.' ) );
            }

            $items[] = array_merge( $resolved, [
                'source_item_id' => $sourceItemId,
                'quantity_delivered' => $delivered,
                'quantity_ordered' => $quote && $sourceItemId && isset( $remaining[ $sourceItemId ] )
                    ? $remaining[ $sourceItemId ][ 'ordered' ]
                    : max( $delivered, (float) ( $line[ 'quantity_ordered' ] ?? $delivered ) ),
            ] );
        }

        if ( collect( $items )->where( 'quantity_delivered', '>', 0 )->isEmpty() ) {
            throw new NotAllowedException( __( 'Le bon de livraison doit contenir au moins une quantité livrée. Pour tout retirer, annulez-le.' ) );
        }

        return $items;
    }

    /**
     * The invoice lines a note change implies, or null when the invoice does not have to change.
     *
     * @param  array<int, array<string, mixed>>                                         $items
     * @return array{invoice: Invoice, items: array<int, array<string, mixed>>}|null
     */
    protected function invoicePlan( DeliveryNote $deliveryNote, array $items ): ?array
    {
        $orderId = $deliveryNote->invoiced_order_id ?: $deliveryNote->order_id;
        $invoice = $orderId ? Invoice::where( 'order_id', $orderId )->first() : null;

        if ( ! $invoice instanceof Invoice ) {
            return null;
        }

        $lines = OrderProduct::where( 'order_id', $orderId )->orderBy( 'id' )->get()->map( fn( OrderProduct $line ) => [
            'order_product_id' => $line->id,
            'product_id' => $line->product_id,
            'unit_id' => $line->unit_id,
            'unit_quantity_id' => $line->unit_quantity_id,
            'name' => $line->name,
            'quantity' => (float) $line->quantity,
            'unit_price' => (float) $line->unit_price,
            'discount_percentage' => (float) $line->discount_percentage,
        ] )->values()->toArray();
        $original = $lines;

        if ( $deliveryNote->invoiced_order_id ) {
            /**
             * The invoice billed this note: it takes the same differences of quantities and the new prices.
             */
            $old = $deliveryNote->items->groupBy( fn( $item ) => $item->product_id . '-' . $item->unit_id );
            $new = collect( $items )->groupBy( fn( $item ) => $item[ 'product_id' ] . '-' . $item[ 'unit_id' ] );

            foreach ( $old->keys()->merge( $new->keys() )->unique() as $key ) {
                $difference = round( (float) collect( $new->get( $key, [] ) )->sum( 'quantity_delivered' ) - (float) $old->get( $key, collect() )->sum( 'quantity_delivered' ), 5 );
                $priced = collect( $new->get( $key, [] ) )->first();

                foreach ( $lines as $index => $line ) {
                    if ( $line[ 'product_id' ] . '-' . $line[ 'unit_id' ] !== $key ) {
                        continue;
                    }

                    if ( $priced ) {
                        $lines[ $index ][ 'unit_price' ] = (float) $priced[ 'unit_price' ];
                        $lines[ $index ][ 'discount_percentage' ] = (float) $priced[ 'discount_percentage' ];
                    }

                    if ( $difference > 0 ) {
                        $lines[ $index ][ 'quantity' ] += $difference;
                        $difference = 0;
                    } elseif ( $difference < 0 ) {
                        $taken = min( $lines[ $index ][ 'quantity' ], abs( $difference ) );
                        $lines[ $index ][ 'quantity' ] -= $taken;
                        $difference += $taken;
                    }
                }

                if ( $difference > 0 && $priced ) {
                    $lines[] = [
                        'product_id' => $priced[ 'product_id' ],
                        'unit_id' => $priced[ 'unit_id' ],
                        'unit_quantity_id' => $priced[ 'unit_quantity_id' ],
                        'name' => $priced[ 'name' ],
                        'quantity' => $difference,
                        'unit_price' => (float) $priced[ 'unit_price' ],
                        'discount_percentage' => (float) $priced[ 'discount_percentage' ],
                    ];
                }
            }
        } else {
            /**
             * The note delivers the invoice: the invoice grows only where deliveries exceed it.
             */
            $delivered = $this->deliveredQuantities( 'order_id', $orderId, $deliveryNote->id );

            foreach ( $items as $item ) {
                if ( $item[ 'source_item_id' ] ) {
                    $index = collect( $lines )->search( fn( $line ) => (int) ( $line[ 'order_product_id' ] ?? 0 ) === (int) $item[ 'source_item_id' ] );

                    if ( $index === false ) {
                        continue;
                    }

                    $total = ( $delivered[ $item[ 'source_item_id' ] ] ?? 0 ) + $item[ 'quantity_delivered' ];

                    if ( $total > $lines[ $index ][ 'quantity' ] + 0.00001 ) {
                        $lines[ $index ][ 'quantity' ] = $total;
                    }
                } elseif ( $item[ 'quantity_delivered' ] > 0 ) {
                    $lines[] = [
                        'product_id' => $item[ 'product_id' ],
                        'unit_id' => $item[ 'unit_id' ],
                        'unit_quantity_id' => $item[ 'unit_quantity_id' ],
                        'name' => $item[ 'name' ],
                        'quantity' => $item[ 'quantity_delivered' ],
                        'unit_price' => (float) $item[ 'unit_price' ],
                        'discount_percentage' => (float) $item[ 'discount_percentage' ],
                    ];
                }
            }
        }

        $normalize = fn( array $rows ) => collect( $rows )->filter( fn( $line ) => $line[ 'quantity' ] > 0.00001 )->map( fn( $line ) => [
            (int) ( $line[ 'order_product_id' ] ?? 0 ),
            $line[ 'product_id' ] . '-' . $line[ 'unit_id' ],
            round( $line[ 'quantity' ], 5 ),
            round( $line[ 'unit_price' ], 5 ),
            round( $line[ 'discount_percentage' ], 3 ),
        ] )->values()->toArray();

        if ( $normalize( $lines ) === $normalize( $original ) ) {
            return null;
        }

        return [ 'invoice' => $invoice, 'items' => array_values( $lines ) ];
    }

    /**
     * @param array<int, array<string, mixed>> $items
     */
    protected function moveDifferences( DeliveryNote $deliveryNote, array $items ): void
    {
        $old = $deliveryNote->items->groupBy( fn( $item ) => $item->product_id . '-' . $item->unit_id );
        $new = collect( $items )->filter( fn( $item ) => ! empty( $item[ 'product_id' ] ) )->groupBy( fn( $item ) => $item[ 'product_id' ] . '-' . $item[ 'unit_id' ] );
        $moves = [];

        foreach ( $old->keys()->merge( $new->keys() )->unique() as $key ) {
            if ( str_starts_with( (string) $key, '-' ) ) {
                continue;
            }

            $difference = round( (float) collect( $new->get( $key, [] ) )->sum( 'quantity_delivered' ) - (float) $old->get( $key, collect() )->sum( 'quantity_delivered' ), 5 );

            if ( abs( $difference ) > 0.00001 ) {
                $sample = collect( $new->get( $key, [] ) )->first() ?? $old->get( $key )->first()->toArray();
                $moves[] = [ $sample, $difference ];
            }
        }

        foreach ( $moves as [ $sample, $difference ] ) {
            if ( $difference > 0 ) {
                $unitQuantity = ProductUnitQuantity::with( 'product', 'unit' )->where( 'product_id', $sample[ 'product_id' ] )->where( 'unit_id', $sample[ 'unit_id' ] )->first();

                if ( $unitQuantity && $unitQuantity->product?->stock_management === Product::STOCK_MANAGEMENT_ENABLED && (float) $unitQuantity->quantity + 0.00001 < $difference ) {
                    throw new NotAllowedException( sprintf(
                        __( 'Stock insuffisant pour « %s » : il faut %s de plus, disponible %s.' ),
                        $unitQuantity->product->name,
                        $difference,
                        (float) $unitQuantity->quantity
                    ) );
                }
            }
        }

        foreach ( $moves as [ $sample, $difference ] ) {
            $this->adjustStock(
                (int) $sample[ 'product_id' ],
                (int) $sample[ 'unit_id' ],
                (float) $sample[ 'unit_price' ],
                abs( $difference ),
                $difference > 0 ? ProductHistory::ACTION_REMOVED : ProductHistory::ACTION_ADDED,
                sprintf( __( 'Modification — %s' ), $deliveryNote->code )
            );
        }
    }

    /**
     * @param array<int, array<string, mixed>> $items
     */
    protected function replaceItems( DeliveryNote $deliveryNote, array $items ): void
    {
        $deliveryNote->items()->delete();
        $total = 0;

        foreach ( array_values( $items ) as $position => $line ) {
            $item = new DeliveryNoteItem;
            $item->delivery_note_id = $deliveryNote->id;
            $item->source_type = $deliveryNote->quote_id ? 'quote' : ( $deliveryNote->order_id ? 'order' : null );
            $item->source_item_id = $line[ 'source_item_id' ];
            $item->product_id = $line[ 'product_id' ];
            $item->unit_id = $line[ 'unit_id' ];
            $item->unit_quantity_id = $line[ 'unit_quantity_id' ];
            $item->name = $line[ 'name' ];
            $item->sku = $line[ 'sku' ];
            $item->unit_name = $line[ 'unit_name' ];
            $item->quantity_ordered = $line[ 'quantity_ordered' ];
            $item->quantity_delivered = $line[ 'quantity_delivered' ];
            $item->unit_price = $line[ 'unit_price' ];
            $item->discount_percentage = $line[ 'discount_percentage' ];
            $item->total = $this->calculator->lineTotal( $line[ 'quantity_delivered' ], $line[ 'unit_price' ], $line[ 'discount_percentage' ] );
            $item->position = $position;
            $item->save();

            $total += $item->total;
        }

        $deliveryNote->total = $this->calculator->round( $total );
        $deliveryNote->save();
    }

    protected function linkToInvoiceLines( DeliveryNote $deliveryNote ): void
    {
        $lines = OrderProduct::where( 'order_id', $deliveryNote->order_id )->orderByDesc( 'id' )->get();

        foreach ( $deliveryNote->items()->get() as $item ) {
            $line = $item->source_item_id ? $lines->firstWhere( 'id', $item->source_item_id ) : null;
            $line = $line ?? $lines->first( fn( OrderProduct $line ) => (int) $line->product_id === (int) $item->product_id && (int) $line->unit_id === (int) $item->unit_id );

            if ( $line instanceof OrderProduct ) {
                $item->source_item_id = $line->id;
                $item->source_type = 'order';
                $item->quantity_ordered = (float) $line->quantity;
                $item->save();
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshot( DeliveryNote $deliveryNote ): array
    {
        return [
            'delivery_date' => optional( $deliveryNote->delivery_date )->format( 'Y-m-d' ) ?? (string) $deliveryNote->delivery_date,
            'status' => $deliveryNote->status,
            'total' => round( (float) $deliveryNote->total, 2 ),
            'lines' => $deliveryNote->items->map( fn( DeliveryNoteItem $item ) => [
                'product_id' => $item->product_id,
                'name' => $item->name,
                'unit_name' => $item->unit_name,
                'quantity_ordered' => (float) $item->quantity_ordered,
                'quantity_delivered' => (float) $item->quantity_delivered,
                'unit_price' => (float) $item->unit_price,
                'discount_percentage' => (float) $item->discount_percentage,
                'total' => (float) $item->total,
            ] )->values()->toArray(),
        ];
    }

    protected function adjustStock( int $productId, int $unitId, float $unitPrice, float $quantity, string $action, string $description ): void
    {
        $product = Product::find( $productId );

        if ( ! $product instanceof Product || $product->stock_management !== Product::STOCK_MANAGEMENT_ENABLED || $quantity <= 0 ) {
            return;
        }

        $this->productService->stockAdjustment( $action, [
            'product_id' => $productId,
            'unit_id' => $unitId,
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'total_price' => $this->calculator->round( $unitPrice * $quantity ),
            'description' => $description,
        ] );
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
                /**
                 * "Added" mirrors the "removed" of the validation (stock and inventory value).
                 */
                foreach ( $deliveryNote->items as $item ) {
                    $this->moveStock( $item, ProductHistory::ACTION_ADDED, sprintf( __( 'Annulation — %s' ), $deliveryNote->code ) );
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
    public function linesForSource( ?Quote $quote = null, ?Order $order = null, ?int $ignoreDeliveryNoteId = null ): array
    {
        if ( $quote ) {
            $remaining = $this->remainingForQuote( $quote, $ignoreDeliveryNoteId );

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
            $remaining = $this->remainingForOrder( $order, $ignoreDeliveryNoteId );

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
