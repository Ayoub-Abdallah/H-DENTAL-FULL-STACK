<?php

namespace App\Services\HDental;

use App\Accounting\AccountingEventCatalog;
use App\Exceptions\NotAllowedException;
use App\Models\AccountingJournal;
use App\Models\CustomerAccountHistory;
use App\Models\HDental\DeliveryNote;
use App\Models\HDental\DeliveryNoteItem;
use App\Models\HDental\DocumentRevision;
use App\Models\HDental\Invoice;
use App\Models\HDental\SaleReturn;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\OrderProduct;
use App\Models\OrderRefund;
use App\Models\PaymentType;
use App\Models\Product;
use App\Models\ProductHistory;
use App\Models\ProductUnitQuantity;
use App\Models\Transaction;
use App\Models\TransactionAccount;
use App\Models\TransactionActionRule;
use App\Models\TransactionHistory;
use App\Services\CustomerService;
use App\Services\ProductService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Changes an issued invoice in place (same number, same payments) and keeps everything that depends on it right:
 *
 * - stock: only the differences leave or come back to the warehouse;
 * - totals and payment status: a paid invoice whose total grows becomes partially paid; when the new total is
 *   lower than what the customer already paid, the difference is refunded or kept as a credit on his account
 *   (recorded as an avoir, so every report counts it);
 * - accounting: a correction entry posts the difference of revenue, receivables and cost of goods sold;
 * - the delivery notes of the invoice follow the new quantities;
 * - every change is kept with its reason, its author and the lines before and after.
 */
class InvoiceRevisionService
{
    const EVENT_REVISION = 'hdental_invoice_revision';

    const EVENT_GIVE_BACK = 'hdental_invoice_give_back';

    const GIVE_BACK_REFUND = 'refund';

    const GIVE_BACK_CREDIT = 'credit';

    public function __construct(
        protected InvoiceService $invoices,
        protected CatalogService $catalog,
        protected DocumentCalculator $calculator,
        protected ProductService $productService,
        protected CustomerService $customerService,
        protected SequenceService $sequences,
        protected AccountingEventCatalog $accounting,
        protected ActivityLogger $logger,
    ) {
        // ...
    }

    /**
     * What saving the given data would do, without saving: totals, money already received, amount to give back
     * and the delivery notes that will follow the invoice.
     *
     * @param  array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function preview( Invoice $invoice, array $data ): array
    {
        $order = Order::with( [ 'products', 'payments' ] )->findOrFail( $invoice->order_id );
        $this->assertEditable( $order );

        $lines = $this->resolveLines( $order, $data[ 'items' ] ?? [] );
        $totals = $this->totals( $lines, $data, $order );
        $paid = $this->invoices->amountPaid( $order );

        return [
            'total_before' => round( (float) $order->total, 2 ),
            'total_after' => $totals[ 'total' ],
            'paid' => $paid,
            'due_after' => max( 0, round( $totals[ 'total' ] - $paid, 2 ) ),
            'give_back' => max( 0, round( $paid - $totals[ 'total' ], 2 ) ),
            'delivery_notes' => $this->linkedDeliveryNotes( $order )->map( fn( DeliveryNote $note ) => $note->code )->values()->toArray(),
        ];
    }

    /**
     * @param array<string, mixed> $data    items, discount_type, discount_value, shipping, issue_date, due_date, notes,
     *                                      reason, give_back (refund|credit), refund_method
     * @param array<string, mixed> $options from_delivery_note: id of a delivery note being saved by the caller
     */
    public function revise( Invoice $invoice, array $data, array $options = [] ): DocumentRevision
    {
        return DB::transaction( function () use ( $invoice, $data, $options ) {
            /**
             * @var Order $order
             */
            $order = Order::with( [ 'products', 'payments', 'customer' ] )->lockForUpdate()->findOrFail( $invoice->order_id );
            $this->assertEditable( $order );

            $reason = trim( (string) ( $data[ 'reason' ] ?? '' ) );

            if ( mb_strlen( $reason ) < 3 ) {
                throw new NotAllowedException( __( 'Indiquez le motif de la modification (il est conservé dans l\'historique de la facture).' ) );
            }

            $before = $this->snapshot( $invoice, $order );
            $lines = $this->resolveLines( $order, $data[ 'items' ] ?? [] );
            $totals = $this->totals( $lines, $data, $order );
            $paid = $this->invoices->amountPaid( $order );
            $giveBack = round( $paid - $totals[ 'total' ], 2 );
            $giveBackMode = null;

            if ( $giveBack > 0.009 ) {
                $giveBackMode = (string) ( $data[ 'give_back' ] ?? '' );

                if ( ! in_array( $giveBackMode, [ self::GIVE_BACK_REFUND, self::GIVE_BACK_CREDIT ], true ) ) {
                    throw new NotAllowedException( sprintf(
                        __( 'Le client a déjà payé %s, plus que le nouveau total (%s) : choisissez de rembourser la différence de %s ou de la garder en avoir sur son compte.' ),
                        $this->money( $paid ),
                        $this->money( $totals[ 'total' ] ),
                        $this->money( $giveBack )
                    ) );
                }

                if ( $giveBackMode === self::GIVE_BACK_CREDIT && ! $order->customer ) {
                    throw new NotAllowedException( __( 'Cette facture n\'a pas de client : la différence ne peut être que remboursée.' ) );
                }
            }

            $this->assertStock( $order, $lines );

            $accountingBefore = $this->accountingAmounts( $order );
            $cogsDelta = $this->applyLines( $order, $lines );
            $this->applyTotals( $order, $totals, $cogsDelta );

            $issueDate = ! empty( $data[ 'issue_date' ] ) ? Carbon::parse( $data[ 'issue_date' ] ) : Carbon::parse( $invoice->issue_date );
            $dueDate = ! empty( $data[ 'due_date' ] ) ? Carbon::parse( $data[ 'due_date' ] ) : Carbon::parse( $invoice->due_date ?? $issueDate );

            if ( $dueDate->lt( $issueDate ) ) {
                throw new NotAllowedException( __( 'L\'échéance ne peut pas précéder la date d\'émission.' ) );
            }

            $invoice->issue_date = $issueDate->toDateString();
            $invoice->due_date = $dueDate->toDateString();

            if ( array_key_exists( 'notes', $data ) ) {
                $invoice->notes = $data[ 'notes' ];
                $order->note = $data[ 'notes' ];
            }

            $invoice->save();
            $order->final_payment_date = $dueDate->copy()->endOfDay()->toDateTimeString();
            $order->save();

            $saleReturn = null;

            if ( $giveBackMode !== null ) {
                $saleReturn = $this->giveBack( $order, $invoice, $giveBack, $giveBackMode, (string) ( $data[ 'refund_method' ] ?? OrderPayment::PAYMENT_CASH ), $reason );
            }

            $this->refreshPaymentStatus( $order );

            $linked = $this->syncDeliveryNotes( $order, $invoice, (int) ( $options[ 'from_delivery_note' ] ?? 0 ) );

            $revision = new DocumentRevision;
            $revision->document_type = DocumentRevision::TYPE_INVOICE;
            $revision->document_id = $invoice->id;
            $revision->order_id = $order->id;
            $revision->revision = DocumentRevision::where( 'document_type', DocumentRevision::TYPE_INVOICE )->where( 'document_id', $invoice->id )->count() + 1;
            $revision->reason = $reason;
            $revision->before = $before;
            $revision->after = $this->snapshot( $invoice->fresh(), $order->fresh( [ 'products' ] ) );
            $revision->linked = array_filter( [
                'delivery_notes' => $linked,
                'sale_return' => $saleReturn?->number,
            ] );
            $revision->total_before = $before[ 'total' ];
            $revision->total_after = (float) $order->total;
            $revision->refunded_amount = $saleReturn ? $giveBack : 0;
            $revision->refund_method = $saleReturn?->refund_method;
            $revision->author_id = Auth::id();
            $revision->save();

            $this->postRevisionJournal( $revision, $order, $accountingBefore, $this->accountingAmounts( $order ) );

            if ( $saleReturn instanceof SaleReturn ) {
                $this->postGiveBackJournal( $revision, $order, $giveBack, (string) $saleReturn->refund_method );
            }

            if ( $order->customer ) {
                $this->customerService->updateCustomerOwedAmount( $order->customer );
            }

            $this->logger->log( 'updated', 'invoices', sprintf(
                __( 'Facture %s modifiée (%s → %s) : %s' ),
                $invoice->number,
                $this->money( $before[ 'total' ] ),
                $this->money( (float) $order->total ),
                $reason
            ), $invoice, $invoice->number, [
                'order_id' => $order->id,
                'revision' => $revision->revision,
                'delivery_notes' => $linked,
            ] );

            return $revision;
        } );
    }

    public function assertEditable( Order $order ): void
    {
        if ( in_array( $order->payment_status, [ Order::PAYMENT_VOID, Order::PAYMENT_HOLD ], true ) ) {
            throw new NotAllowedException( __( 'Une facture annulée ne peut pas être modifiée.' ) );
        }

        if ( in_array( $order->payment_status, [ Order::PAYMENT_REFUNDED, Order::PAYMENT_PARTIALLY_REFUNDED ], true ) || OrderRefund::where( 'order_id', $order->id )->exists() ) {
            throw new NotAllowedException( __( 'Des produits de cette facture ont déjà été retournés : corrigez les quantités avec un nouveau retour plutôt qu\'en modifiant la facture.' ) );
        }
    }

    /**
     * Lines with the product, the unit and, for a line kept from the invoice, its order line.
     *
     * @param  array<int, array<string, mixed>>   $items
     * @return Collection<int, array<string, mixed>>
     */
    public function resolveLines( Order $order, array $items ): Collection
    {
        $existing = $order->products->keyBy( 'id' );
        $used = [];

        $lines = collect( $items )->map( function ( $raw ) use ( $existing, &$used ) {
            $line = $this->catalog->resolveLine( (array) $raw );

            if ( empty( $line[ 'product_id' ] ) ) {
                throw new NotAllowedException( __( 'Chaque ligne de facture doit être liée à un produit du catalogue.' ) );
            }

            $line[ 'quantity' ] = round( max( 0, (float) $line[ 'quantity' ] ), 5 );
            $line[ 'unit_price' ] = round( max( 0, (float) $line[ 'unit_price' ] ), 5 );
            $line[ 'discount_percentage' ] = round( min( 100, max( 0, (float) $line[ 'discount_percentage' ] ) ), 3 );

            $orderProductId = (int) ( $raw[ 'order_product_id' ] ?? 0 );
            $current = $orderProductId ? $existing->get( $orderProductId ) : null;

            $line[ 'order_product_id' ] = $current instanceof OrderProduct
                && ! in_array( $orderProductId, $used, true )
                && (int) $current->product_id === (int) $line[ 'product_id' ]
                && (int) $current->unit_id === (int) $line[ 'unit_id' ]
                ? $orderProductId
                : null;

            if ( $line[ 'order_product_id' ] ) {
                $used[] = $orderProductId;
            }

            return $line;
        } )->filter( fn( $line ) => $line[ 'quantity' ] > 0 )->values();

        if ( $lines->isEmpty() ) {
            throw new NotAllowedException( __( 'La facture doit contenir au moins une ligne avec une quantité positive.' ) );
        }

        return $lines;
    }

    /**
     * @param  Collection<int, array<string, mixed>> $lines
     * @param  array<string, mixed>                  $data
     * @return array{subtotal: float, discount_type: string, discount_value: float, discount_amount: float, shipping: float, total: float}
     */
    public function totals( Collection $lines, array $data, Order $order ): array
    {
        $discountType = ( $data[ 'discount_type' ] ?? $order->discount_type ?? 'percentage' ) === 'flat' ? 'flat' : 'percentage';
        $discountValue = (float) ( $data[ 'discount_value' ] ?? ( $discountType === 'flat' ? $order->discount : $order->discount_percentage ) ?? 0 );
        $computed = $this->calculator->totals( $lines->toArray(), $discountType, $discountValue );
        $shipping = round( max( 0, (float) ( $data[ 'shipping' ] ?? $order->shipping ?? 0 ) ), 2 );

        return [
            'subtotal' => $computed[ 'subtotal' ],
            'discount_type' => $discountType,
            'discount_value' => $discountValue,
            'discount_amount' => $computed[ 'discount_amount' ],
            'shipping' => $shipping,
            'total' => round( $computed[ 'total' ] + $shipping, 2 ),
        ];
    }

    /**
     * The extra quantities must be in stock (products with stock management only).
     *
     * @param Collection<int, array<string, mixed>> $lines
     */
    protected function assertStock( Order $order, Collection $lines ): void
    {
        $needed = [];

        foreach ( $lines as $line ) {
            $key = $line[ 'product_id' ] . '-' . $line[ 'unit_id' ];
            $needed[ $key ] = ( $needed[ $key ] ?? 0 ) + $line[ 'quantity' ];
        }

        foreach ( $order->products as $orderProduct ) {
            $key = $orderProduct->product_id . '-' . $orderProduct->unit_id;
            $needed[ $key ] = ( $needed[ $key ] ?? 0 ) - (float) $orderProduct->quantity;
        }

        foreach ( $needed as $key => $extra ) {
            if ( $extra <= 0.00001 ) {
                continue;
            }

            [ $productId, $unitId ] = array_map( 'intval', explode( '-', $key ) );
            $unitQuantity = ProductUnitQuantity::with( 'product', 'unit' )->where( 'product_id', $productId )->where( 'unit_id', $unitId )->first();

            if ( ! $unitQuantity || $unitQuantity->product?->stock_management !== Product::STOCK_MANAGEMENT_ENABLED ) {
                continue;
            }

            if ( (float) $unitQuantity->quantity + 0.00001 < $extra ) {
                throw new NotAllowedException( sprintf(
                    __( 'Stock insuffisant pour « %s » : il faut %s %s de plus, disponible %s.' ),
                    $unitQuantity->product->name,
                    $this->quantity( $extra ),
                    $unitQuantity->unit->name ?? '',
                    $this->quantity( (float) $unitQuantity->quantity )
                ) );
            }
        }
    }

    /**
     * Updates, adds and removes the order lines; only the differences move the stock.
     *
     * @param  Collection<int, array<string, mixed>> $lines
     * @return float                                 difference of cost of goods sold
     */
    protected function applyLines( Order $order, Collection $lines ): float
    {
        $existing = $order->products->keyBy( 'id' );
        $kept = [];
        $cogsDelta = 0.0;

        foreach ( $lines as $position => $line ) {
            $orderProduct = $line[ 'order_product_id' ] ? $existing->get( $line[ 'order_product_id' ] ) : null;

            if ( $orderProduct instanceof OrderProduct ) {
                $kept[] = $orderProduct->id;
                $previousQuantity = (float) $orderProduct->quantity;
                $previousCogs = (float) $orderProduct->total_purchase_price;
                $unitCogs = $previousQuantity > 0 ? $previousCogs / $previousQuantity : $this->unitCogs( $line );
                $difference = round( $line[ 'quantity' ] - $previousQuantity, 5 );

                $this->fillOrderProduct( $orderProduct, $line, $unitCogs );
                $orderProduct->save();

                if ( $difference > 0 ) {
                    $this->moveStock( ProductHistory::ACTION_ADJUSTMENT_SALE, $order, $orderProduct, $difference );
                } elseif ( $difference < 0 ) {
                    $this->moveStock( ProductHistory::ACTION_ADJUSTMENT_RETURN, $order, $orderProduct, abs( $difference ) );
                }

                $cogsDelta += (float) $orderProduct->total_purchase_price - $previousCogs;

                continue;
            }

            $product = Product::find( $line[ 'product_id' ] );
            $orderProduct = new OrderProduct;
            $orderProduct->order_id = $order->id;
            $orderProduct->product_id = $line[ 'product_id' ];
            $orderProduct->unit_id = $line[ 'unit_id' ];
            $orderProduct->unit_quantity_id = $line[ 'unit_quantity_id' ];
            $orderProduct->product_category_id = $product->category_id ?? 0;
            $orderProduct->mode = 'normal';
            $orderProduct->product_type = 'product';
            $orderProduct->tax_group_id = 0;
            $orderProduct->tax_type = 'disabled';
            $orderProduct->status = 'sold';
            $this->fillOrderProduct( $orderProduct, $line, $this->unitCogs( $line ) );
            $orderProduct->save();

            $this->moveStock( ProductHistory::ACTION_SOLD, $order, $orderProduct, $line[ 'quantity' ] );
            $cogsDelta += (float) $orderProduct->total_purchase_price;
        }

        foreach ( $existing as $id => $orderProduct ) {
            if ( in_array( $id, $kept, true ) ) {
                continue;
            }

            $this->moveStock( ProductHistory::ACTION_ADJUSTMENT_RETURN, $order, $orderProduct, (float) $orderProduct->quantity );
            $cogsDelta -= (float) $orderProduct->total_purchase_price;
            $orderProduct->delete();
        }

        return $cogsDelta;
    }

    /**
     * @param array<string, mixed> $line
     */
    protected function fillOrderProduct( OrderProduct $orderProduct, array $line, float $unitCogs ): void
    {
        $gross = $line[ 'quantity' ] * $line[ 'unit_price' ];
        $total = $this->calculator->lineTotal( $line[ 'quantity' ], $line[ 'unit_price' ], $line[ 'discount_percentage' ] );

        $orderProduct->name = $line[ 'name' ];
        $orderProduct->unit_name = $line[ 'unit_name' ] ?? $orderProduct->unit_name;
        $orderProduct->quantity = $line[ 'quantity' ];
        $orderProduct->unit_price = $line[ 'unit_price' ];
        $orderProduct->price_gross = $line[ 'unit_price' ];
        $orderProduct->price_net = $line[ 'unit_price' ];
        $orderProduct->discount_type = 'percentage';
        $orderProduct->discount_percentage = $line[ 'discount_percentage' ];
        $orderProduct->discount = $this->calculator->round( $gross - $total );
        $orderProduct->total_price = $total;
        $orderProduct->total_price_gross = $total;
        $orderProduct->total_price_net = $total;
        $orderProduct->tax_value = 0;
        $orderProduct->total_purchase_price = $this->calculator->round( $unitCogs * $line[ 'quantity' ] );
    }

    /**
     * @param array<string, mixed> $line
     */
    protected function unitCogs( array $line ): float
    {
        return (float) ( ProductUnitQuantity::where( 'product_id', $line[ 'product_id' ] )->where( 'unit_id', $line[ 'unit_id' ] )->value( 'cogs' ) ?? 0 );
    }

    protected function moveStock( string $action, Order $order, OrderProduct $orderProduct, float $quantity ): void
    {
        if ( $quantity <= 0 ) {
            return;
        }

        $this->productService->stockAdjustment( $action, [
            'product_id' => $orderProduct->product_id,
            'unit_id' => $orderProduct->unit_id,
            'unit_price' => $orderProduct->unit_price,
            'quantity' => $quantity,
            'orderProduct' => $orderProduct,
            'order_id' => $order->id,
        ] );
    }

    /**
     * @param array{subtotal: float, discount_type: string, discount_value: float, discount_amount: float, shipping: float, total: float} $totals
     */
    protected function applyTotals( Order $order, array $totals, float $cogsDelta ): void
    {
        $order->subtotal = $totals[ 'subtotal' ];
        $order->discount_type = $totals[ 'discount_type' ];
        $order->discount_percentage = $totals[ 'discount_type' ] === 'percentage' ? $totals[ 'discount_value' ] : 0;
        $order->discount = $totals[ 'discount_amount' ];
        $order->shipping = $totals[ 'shipping' ];
        $order->total = $totals[ 'total' ];
        $order->total_without_tax = $totals[ 'subtotal' ];
        $order->total_with_tax = $totals[ 'subtotal' ];
        $order->total_cogs = max( 0, round( (float) $order->total_cogs + $cogsDelta, 5 ) );
        $order->save();
    }

    /**
     * paid / partially paid / unpaid from the money actually kept (payments minus refunds and avoirs).
     */
    public function refreshPaymentStatus( Order $order ): void
    {
        $order->unsetRelation( 'payments' );
        $payments = round( (float) $order->payments()->sum( 'value' ), 2 );
        $kept = $this->invoices->amountPaid( $order );

        $order->tendered = $payments;
        $order->change = round( $kept - (float) $order->total, 2 );
        $order->payment_status = match ( true ) {
            $kept > 0.009 && $kept + 0.009 >= (float) $order->total => Order::PAYMENT_PAID,
            $kept > 0.009 => Order::PAYMENT_PARTIALLY,
            default => Order::PAYMENT_UNPAID,
        };
        $order->save();
    }

    /**
     * Money received beyond the new total: refunded, or kept as a credit on the customer account.
     * Recorded as an avoir on the sale so that payments, receivables and reports count it.
     */
    protected function giveBack( Order $order, Invoice $invoice, float $amount, string $mode, string $refundMethod, string $reason ): SaleReturn
    {
        if ( $mode === self::GIVE_BACK_CREDIT ) {
            $refundMethod = OrderPayment::PAYMENT_ACCOUNT;

            $this->customerService->saveTransaction(
                customer: $order->customer,
                operation: CustomerAccountHistory::OPERATION_REFUND,
                amount: $amount,
                description: sprintf( __( 'Avoir sur la facture %s (modification : %s)' ), $invoice->number, $reason ),
                details: [
                    'order_id' => $order->id,
                    'author_id' => Auth::id(),
                ]
            );
        } elseif ( ! PaymentType::where( 'identifier', $refundMethod )->exists() || $refundMethod === OrderPayment::PAYMENT_ACCOUNT ) {
            throw new NotAllowedException( __( 'Mode de remboursement invalide.' ) );
        }

        $saleReturn = new SaleReturn;
        $saleReturn->number = $this->sequences->next( 'return' );
        $saleReturn->order_id = $order->id;
        $saleReturn->customer_id = $order->customer_id;
        $saleReturn->author_id = Auth::id();
        $saleReturn->refund_method = $refundMethod;
        $saleReturn->returned_value = 0;
        $saleReturn->refunded_amount = $amount;
        $saleReturn->reason = sprintf(
            $mode === self::GIVE_BACK_CREDIT ? __( 'Modification de la facture %s : trop-perçu gardé en avoir sur le compte client. %s' ) : __( 'Modification de la facture %s : trop-perçu remboursé. %s' ),
            $invoice->number,
            $reason
        );
        $saleReturn->lines = [];
        $saleReturn->save();

        return $saleReturn;
    }

    /**
     * Delivery notes of the invoice follow its lines:
     * - notes invoiced by it take its quantities (stock stays with the invoice);
     * - notes delivering it never deliver more than it now holds.
     *
     * @return array<int, string> codes of the delivery notes changed
     */
    public function syncDeliveryNotes( Order $order, Invoice $invoice, int $skipDeliveryNoteId = 0 ): array
    {
        $changed = [];
        $lines = OrderProduct::where( 'order_id', $order->id )->orderBy( 'id' )->get();

        /**
         * Notes billed by this invoice: their lines become the invoice lines, spread over the notes
         * (a note keeps what it held, the extra goes to the most recent one).
         */
        $invoiced = DeliveryNote::with( 'items' )
            ->where( 'invoiced_order_id', $order->id )
            ->when( $skipDeliveryNoteId, fn( $query ) => $query->where( 'id', '<>', $skipDeliveryNoteId ) )
            ->orderBy( 'id' )
            ->get();

        if ( $invoiced->isNotEmpty() && ! $skipDeliveryNoteId ) {
            $remaining = $lines->mapWithKeys( fn( OrderProduct $line ) => [ $line->id => (float) $line->quantity ] )->toArray();
            $lineByKey = $lines->groupBy( fn( OrderProduct $line ) => $line->product_id . '-' . $line->unit_id );

            foreach ( $invoiced as $note ) {
                $noteChanged = false;

                foreach ( $note->items as $item ) {
                    $candidates = $lineByKey->get( $item->product_id . '-' . $item->unit_id, collect() );
                    $take = 0.0;
                    $source = null;

                    foreach ( $candidates as $candidate ) {
                        if ( ( $remaining[ $candidate->id ] ?? 0 ) > 0 ) {
                            $source = $candidate;
                            $take = min( (float) $item->quantity_delivered, $remaining[ $candidate->id ] );
                            $remaining[ $candidate->id ] -= $take;
                            break;
                        }
                    }

                    if ( abs( $take - (float) $item->quantity_delivered ) > 0.00001 || ( $source && $this->priceDiffers( $item, $source ) ) ) {
                        $this->fillDeliveryItem( $item, $take, $source );
                        $noteChanged = true;
                    }
                }

                $changed[ $note->id ] = $noteChanged;
            }

            /**
             * Quantities the notes did not hold yet go to the most recent note.
             */
            $last = $invoiced->last();

            foreach ( $lines as $line ) {
                $extra = round( $remaining[ $line->id ] ?? 0, 5 );

                if ( $extra <= 0.00001 ) {
                    continue;
                }

                $item = $last->items->first( fn( DeliveryNoteItem $item ) => (int) $item->product_id === (int) $line->product_id && (int) $item->unit_id === (int) $line->unit_id );

                if ( $item instanceof DeliveryNoteItem ) {
                    $this->fillDeliveryItem( $item, (float) $item->quantity_delivered + $extra, $line );
                } else {
                    $item = new DeliveryNoteItem;
                    $item->delivery_note_id = $last->id;
                    $item->product_id = $line->product_id;
                    $item->unit_id = $line->unit_id;
                    $item->unit_quantity_id = $line->unit_quantity_id;
                    $item->name = $line->name;
                    $item->sku = Product::where( 'id', $line->product_id )->value( 'sku' );
                    $item->unit_name = $line->unit_name;
                    $item->position = (int) $last->items->max( 'position' ) + 1;
                    $this->fillDeliveryItem( $item, $extra, $line );
                    $last->items->push( $item );
                }

                $changed[ $last->id ] = true;
            }

            foreach ( $invoiced as $note ) {
                $this->refreshDeliveryTotal( $note );
            }
        }

        /**
         * Notes delivering this invoice (stock already left with the invoice): a line removed or reduced
         * below what was delivered reduces the most recent deliveries.
         */
        $deliveries = DeliveryNote::with( 'items' )
            ->where( 'order_id', $order->id )
            ->whereIn( 'status', [ DeliveryNote::STATUS_DRAFT, DeliveryNote::STATUS_PARTIAL, DeliveryNote::STATUS_DELIVERED ] )
            ->when( $skipDeliveryNoteId, fn( $query ) => $query->where( 'id', '<>', $skipDeliveryNoteId ) )
            ->orderByDesc( 'id' )
            ->get();

        if ( $deliveries->isNotEmpty() ) {
            $quantities = $lines->mapWithKeys( fn( OrderProduct $line ) => [ $line->id => (float) $line->quantity ] )->toArray();
            $validated = $deliveries->filter( fn( DeliveryNote $note ) => $note->status !== DeliveryNote::STATUS_DRAFT );
            $delivered = [];

            foreach ( $deliveries as $note ) {
                foreach ( $note->items as $item ) {
                    if ( $note->status !== DeliveryNote::STATUS_DRAFT ) {
                        $delivered[ $item->source_item_id ] = ( $delivered[ $item->source_item_id ] ?? 0 ) + (float) $item->quantity_delivered;
                    }
                }
            }

            foreach ( $deliveries as $note ) {
                $noteChanged = false;

                foreach ( $note->items as $item ) {
                    $available = $quantities[ $item->source_item_id ] ?? 0;
                    $line = $lines->firstWhere( 'id', $item->source_item_id );
                    $excess = $note->status === DeliveryNote::STATUS_DRAFT
                        ? max( 0, (float) $item->quantity_delivered - max( 0, $available - ( $delivered[ $item->source_item_id ] ?? 0 ) ) )
                        : max( 0, ( $delivered[ $item->source_item_id ] ?? 0 ) - $available );
                    $excess = min( $excess, (float) $item->quantity_delivered );

                    if ( $excess > 0.00001 ) {
                        if ( $note->status !== DeliveryNote::STATUS_DRAFT ) {
                            $delivered[ $item->source_item_id ] -= $excess;
                        }

                        $item->quantity_delivered = round( (float) $item->quantity_delivered - $excess, 5 );
                        $noteChanged = true;
                    }

                    if ( $line instanceof OrderProduct && ( abs( (float) $item->quantity_ordered - (float) $line->quantity ) > 0.00001 || $this->priceDiffers( $item, $line ) ) ) {
                        $item->quantity_ordered = (float) $line->quantity;
                        $item->unit_price = (float) $line->unit_price;
                        $item->discount_percentage = (float) $line->discount_percentage;
                        $noteChanged = true;
                    } elseif ( ! $line instanceof OrderProduct && (float) $item->quantity_ordered > 0 ) {
                        $item->quantity_ordered = 0;
                        $noteChanged = true;
                    }

                    if ( $noteChanged ) {
                        $item->total = $this->calculator->lineTotal( (float) $item->quantity_delivered, (float) $item->unit_price, (float) $item->discount_percentage );
                        $item->save();
                    }
                }

                if ( $noteChanged ) {
                    $note->unsetRelation( 'items' );
                    $this->refreshDeliveryTotal( $note );
                    $changed[ $note->id ] = true;

                    if ( $note->status !== DeliveryNote::STATUS_DRAFT && $note->items()->where( 'quantity_delivered', '>', 0 )->count() === 0 ) {
                        $note->status = DeliveryNote::STATUS_CANCELLED;
                        $note->notes = trim( ( $note->notes ? $note->notes . "\n" : '' ) . sprintf( __( 'Annulé : plus rien à livrer après la modification de la facture %s.' ), $invoice->number ) );
                        $note->save();
                    }
                }
            }

            foreach ( $validated as $note ) {
                $note->refresh();

                if ( in_array( $note->status, [ DeliveryNote::STATUS_PARTIAL, DeliveryNote::STATUS_DELIVERED ], true ) ) {
                    app( DeliveryNoteService::class )->refreshStatus( $note );
                }
            }
        }

        return DeliveryNote::whereIn( 'id', array_keys( array_filter( $changed ) ) )->orderBy( 'id' )->pluck( 'code' )->toArray();
    }

    /**
     * @return Collection<int, DeliveryNote>
     */
    public function linkedDeliveryNotes( Order $order ): Collection
    {
        return DeliveryNote::where( function ( $query ) use ( $order ) {
            $query->where( 'invoiced_order_id', $order->id )
                ->orWhere( fn( $q ) => $q->where( 'order_id', $order->id )->where( 'status', '<>', DeliveryNote::STATUS_CANCELLED ) );
        } )->orderBy( 'id' )->get();
    }

    protected function priceDiffers( DeliveryNoteItem $item, OrderProduct $line ): bool
    {
        return abs( (float) $item->unit_price - (float) $line->unit_price ) > 0.00001
            || abs( (float) $item->discount_percentage - (float) $line->discount_percentage ) > 0.00001;
    }

    protected function fillDeliveryItem( DeliveryNoteItem $item, float $quantity, ?OrderProduct $line ): void
    {
        $item->quantity_delivered = round( $quantity, 5 );
        $item->quantity_ordered = max( (float) $item->quantity_ordered, $item->quantity_delivered );

        if ( $line instanceof OrderProduct ) {
            $item->unit_price = (float) $line->unit_price;
            $item->discount_percentage = (float) $line->discount_percentage;
        }

        $item->total = $this->calculator->lineTotal( $item->quantity_delivered, (float) $item->unit_price, (float) $item->discount_percentage );
        $item->save();
    }

    protected function refreshDeliveryTotal( DeliveryNote $note ): void
    {
        $note->total = $this->calculator->round( (float) DeliveryNoteItem::where( 'delivery_note_id', $note->id )->sum( 'total' ) );
        $note->save();
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshot( Invoice $invoice, Order $order ): array
    {
        return [
            'issue_date' => optional( $invoice->issue_date )->format( 'Y-m-d' ) ?? (string) $invoice->issue_date,
            'due_date' => optional( $invoice->due_date )->format( 'Y-m-d' ) ?? (string) $invoice->due_date,
            'subtotal' => round( (float) $order->subtotal, 2 ),
            'discount' => round( (float) $order->discount, 2 ),
            'shipping' => round( (float) $order->shipping, 2 ),
            'total' => round( (float) $order->total, 2 ),
            'paid' => $this->invoices->amountPaid( $order ),
            'lines' => $order->products->map( fn( OrderProduct $line ) => [
                'order_product_id' => $line->id,
                'product_id' => $line->product_id,
                'name' => $line->name,
                'unit_name' => $line->unit_name,
                'quantity' => (float) $line->quantity,
                'unit_price' => (float) $line->unit_price,
                'discount_percentage' => (float) $line->discount_percentage,
                'total' => (float) $line->total_price,
            ] )->values()->toArray(),
        ];
    }

    /**
     * Amounts the "order finalized" accounting rule works with.
     *
     * @return array<string, float>
     */
    protected function accountingAmounts( Order $order ): array
    {
        $total = (float) $order->total;
        $tax = (float) $order->total_tax_value;

        return [
            'total' => $total,
            'net_sale' => max( 0, $total - $tax ),
            'tax' => $tax,
            'cogs' => (float) $order->total_cogs,
        ];
    }

    /**
     * Correction entry: the difference of every line of the sale entry (receivables, revenue, tax, cost of goods
     * sold, inventory), in the opposite direction when the amount went down.
     *
     * @param array<string, float> $before
     * @param array<string, float> $after
     */
    protected function postRevisionJournal( DocumentRevision $revision, Order $order, array $before, array $after ): void
    {
        $saleEntryPosted = AccountingJournal::where( 'source_type', Order::class )
            ->where( 'source_id', (string) $order->id )
            ->where( 'event', AccountingEventCatalog::ORDER_FINALIZED )
            ->where( 'status', AccountingJournal::STATUS_POSTED )
            ->exists();

        $rule = TransactionActionRule::where( 'on', AccountingEventCatalog::ORDER_FINALIZED )->where( 'active', true )->with( 'lines.account' )->first();

        if ( ! $saleEntryPosted || ! $rule instanceof TransactionActionRule ) {
            return;
        }

        $entries = [];

        foreach ( $rule->lines as $line ) {
            $difference = round( ( $after[ $line->amount_source ] ?? 0 ) - ( $before[ $line->amount_source ] ?? 0 ), 5 );

            if ( abs( $difference ) < 0.00001 || ! $line->account instanceof TransactionAccount ) {
                continue;
            }

            $operation = $this->accounting->operation( $line->account->category_identifier, $line->effect );

            if ( $difference < 0 ) {
                $operation = $operation === TransactionHistory::OPERATION_DEBIT ? TransactionHistory::OPERATION_CREDIT : TransactionHistory::OPERATION_DEBIT;
            }

            $entries[] = [ $line->account, $operation, abs( $difference ) ];
        }

        $this->postEntries( $revision, self::EVENT_REVISION, sprintf( __( 'Modification facture %s (révision %d)' ), Invoice::where( 'order_id', $order->id )->value( 'number' ), $revision->revision ), $order, $entries, $rule->id );
    }

    /**
     * Money given back: receivables go up again, the cash (refund) or the customer credit (avoir) go down.
     */
    protected function postGiveBackJournal( DocumentRevision $revision, Order $order, float $amount, string $method ): void
    {
        $receivables = TransactionAccount::where( 'system_identifier', 'accounts_receivable' )->first();
        $payment = $this->paymentAccount( $method );

        if ( ! $receivables instanceof TransactionAccount || $payment === null ) {
            return;
        }

        [ $account, $incomingEffect ] = $payment;
        $outgoingEffect = $incomingEffect === 'increase' ? 'decrease' : 'increase';

        $this->postEntries( $revision, self::EVENT_GIVE_BACK, sprintf( __( 'Trop-perçu facture %s' ), Invoice::where( 'order_id', $order->id )->value( 'number' ) ), $order, [
            [ $receivables, $this->accounting->operation( $receivables->category_identifier, 'increase' ), $amount ],
            [ $account, $this->accounting->operation( $account->category_identifier, $outgoingEffect ), $amount ],
        ] );
    }

    /**
     * @return array{0: TransactionAccount, 1: string}|null account and effect of money coming in with that payment type
     */
    protected function paymentAccount( string $identifier ): ?array
    {
        $paymentType = PaymentType::where( 'identifier', $identifier )->first();

        if ( $paymentType?->accounting_account_id ) {
            $account = TransactionAccount::find( $paymentType->accounting_account_id );

            return $account ? [ $account, $paymentType->accounting_incoming_effect ?? 'increase' ] : null;
        }

        [ $systemIdentifier, $effect ] = match ( $identifier ) {
            OrderPayment::PAYMENT_CASH => [ 'cash', 'increase' ],
            OrderPayment::PAYMENT_BANK => [ 'bank', 'increase' ],
            OrderPayment::PAYMENT_ACCOUNT => [ 'customer_deposits', 'decrease' ],
            default => [ 'payment_clearing', 'increase' ],
        };

        $account = TransactionAccount::where( 'system_identifier', $systemIdentifier )->first();

        return $account ? [ $account, $effect ] : null;
    }

    /**
     * @param array<int, array{0: TransactionAccount, 1: string, 2: float}> $entries
     */
    protected function postEntries( DocumentRevision $revision, string $event, string $name, Order $order, array $entries, ?int $ruleId = null ): void
    {
        if ( count( $entries ) < 2 ) {
            return;
        }

        $journal = AccountingJournal::create( [
            'source_type' => DocumentRevision::class,
            'source_id' => (string) $revision->id,
            'event' => $event,
            'rule_id' => $ruleId,
            'name' => $name,
            'status' => AccountingJournal::STATUS_POSTED,
            'author_id' => Auth::id() ?: $order->author_id,
            'posted_at' => ns()->date->toDateTimeString(),
        ] );

        foreach ( $entries as [ $account, $operation, $value ] ) {
            TransactionHistory::create( [
                'journal_id' => $journal->id,
                'rule_id' => $ruleId,
                'operation' => $operation,
                'transaction_account_id' => $account->id,
                'order_id' => $order->id,
                'name' => $name,
                'type' => Transaction::TYPE_INDIRECT,
                'status' => TransactionHistory::STATUS_ACTIVE,
                'value' => round( $value, 5 ),
                'trigger_date' => $journal->posted_at,
                'author_id' => $journal->author_id,
            ] );
        }
    }

    protected function money( float $value ): string
    {
        return ns()->currency->define( $value )->format();
    }

    protected function quantity( float $value ): string
    {
        return rtrim( rtrim( number_format( $value, 3, ',', ' ' ), '0' ), ',' );
    }
}
