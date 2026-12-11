<?php

namespace App\Services\HDental;

use App\Exceptions\NotAllowedException;
use App\Models\CustomerAccountHistory;
use App\Models\HDental\DeliveryNote;
use App\Models\HDental\Invoice;
use App\Models\HDental\Quote;
use App\Models\HDental\SaleReturn;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\PaymentType;
use App\Models\TransactionAccount;
use App\Services\CustomerService;
use App\Services\OrdersService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Cancels a sale or an invoice when the goods come back or the sale did not happen:
 *
 * - the products go back to stock and the sale entries are reversed (NexoPOS void);
 * - the money the customer paid is refunded (cash, cheque…) or kept as a credit on his account, recorded as an
 *   avoir so that payments, receivables and reports count it, and the accounting keeps only that credit;
 * - the delivery notes of the invoice are cancelled (their stock already came back with the invoice) and the
 *   quote it came from can be invoiced again.
 *
 * The invoice keeps its number (legal numbering): it stays visible with the status "Annulée".
 */
class SaleCancellationService
{
    const EVENT_SETTLEMENT = 'hdental_sale_cancellation';

    const GIVE_BACK_REFUND = 'refund';

    const GIVE_BACK_CREDIT = 'credit';

    public function __construct(
        protected OrdersService $orders,
        protected InvoiceService $invoices,
        protected CustomerService $customerService,
        protected SequenceService $sequences,
        protected HDentalAccounting $accounting,
        protected ActivityLogger $logger,
    ) {
        // ...
    }

    /**
     * What cancelling would do: money to give back, documents that follow.
     *
     * @return array<string, mixed>
     */
    public function preview( Order $order ): array
    {
        $this->assertCancellable( $order );

        return [
            'number' => Invoice::where( 'order_id', $order->id )->value( 'number' ),
            'code' => $order->code,
            'total' => round( (float) $order->total, 2 ),
            'kept' => max( 0, $this->invoices->amountPaid( $order ) ),
            'has_customer' => $this->hasRealCustomer( $order ),
            'delivery_notes' => $this->deliveryNotes( $order )->pluck( 'code' )->values()->toArray(),
        ];
    }

    /**
     * @param array<string, mixed> $data reason, give_back (refund|credit), refund_method
     */
    public function cancel( Order $order, array $data ): array
    {
        return DB::transaction( function () use ( $order, $data ) {
            $order = Order::with( [ 'payments', 'customer' ] )->lockForUpdate()->findOrFail( $order->id );
            $this->assertCancellable( $order );

            $reason = trim( (string) ( $data[ 'reason' ] ?? '' ) );

            if ( mb_strlen( $reason ) < 3 ) {
                throw new NotAllowedException( __( 'Indiquez le motif de l\'annulation.' ) );
            }

            $kept = max( 0, $this->invoices->amountPaid( $order ) );
            $mode = null;
            $method = null;

            if ( $kept > 0.009 ) {
                $mode = (string) ( $data[ 'give_back' ] ?? '' );

                if ( ! in_array( $mode, [ self::GIVE_BACK_REFUND, self::GIVE_BACK_CREDIT ], true ) ) {
                    throw new NotAllowedException( sprintf(
                        __( 'Le client a payé %s : choisissez de le rembourser ou de garder cette somme en avoir sur son compte.' ),
                        ns()->currency->define( $kept )->format()
                    ) );
                }

                if ( $mode === self::GIVE_BACK_CREDIT && ! $this->hasRealCustomer( $order ) ) {
                    throw new NotAllowedException( __( 'Cette vente n\'a pas de client identifié : la somme ne peut être que remboursée.' ) );
                }

                $method = $mode === self::GIVE_BACK_CREDIT ? OrderPayment::PAYMENT_ACCOUNT : (string) ( $data[ 'refund_method' ] ?? OrderPayment::PAYMENT_CASH );

                if ( $mode === self::GIVE_BACK_REFUND && ( $method === OrderPayment::PAYMENT_ACCOUNT || ! PaymentType::where( 'identifier', $method )->exists() ) ) {
                    throw new NotAllowedException( __( 'Mode de remboursement invalide.' ) );
                }
            }

            /**
             * What each account must still hold once the sale is cancelled (computed before the void,
             * which reverses every entry of the sale).
             */
            $posted = $this->accounting->saleIsPosted( $order );
            $settlement = $posted ? $this->settlementEntries( $order, $kept, $mode, $method ) : [];

            $this->orders->void( $order, $reason );

            $avoir = null;

            if ( $mode !== null ) {
                $avoir = $this->giveBack( $order, $kept, $mode, (string) $method, $reason );
            }

            if ( $posted && $settlement ) {
                $this->accounting->post( Order::class, $order->id, self::EVENT_SETTLEMENT, sprintf( __( 'Annulation %s : sommes rendues ou en avoir' ), $this->label( $order ) ), $order, $settlement );
            }

            $notes = $this->cancelDeliveryNotes( $order );
            $this->reopenQuote( $order );

            if ( $order->customer ) {
                $this->customerService->updateCustomerOwedAmount( $order->customer );
            }

            $this->logger->log( 'voided', Invoice::where( 'order_id', $order->id )->exists() ? 'invoices' : 'sales', sprintf(
                __( '%s annulée : %s%s' ),
                $this->label( $order ),
                $reason,
                $avoir ? sprintf( $mode === self::GIVE_BACK_CREDIT ? __( ' (%s en avoir sur le compte client)' ) : __( ' (%s remboursés)' ), ns()->currency->define( $kept )->format() ) : ''
            ), $order, $order->code, [ 'delivery_notes' => $notes, 'avoir' => $avoir?->number ] );

            return [
                'kept' => $kept,
                'give_back' => $mode,
                'refund_method' => $method,
                'avoir' => $avoir?->number,
                'delivery_notes' => $notes,
            ];
        } );
    }

    public function assertCancellable( Order $order ): void
    {
        if ( $order->payment_status === Order::PAYMENT_VOID ) {
            throw new NotAllowedException( __( 'Cette vente est déjà annulée.' ) );
        }

        if ( $order->payment_status === Order::PAYMENT_HOLD ) {
            throw new NotAllowedException( __( 'Une vente en attente se supprime depuis le point de vente.' ) );
        }
    }

    protected function hasRealCustomer( Order $order ): bool
    {
        return $order->customer !== null && ! str_starts_with( (string) $order->customer->email, 'comptoir@' );
    }

    protected function label( Order $order ): string
    {
        $number = Invoice::where( 'order_id', $order->id )->value( 'number' );

        return $number ? sprintf( __( 'Facture %s' ), $number ) : sprintf( __( 'Vente %s' ), $order->code );
    }

    /**
     * Money the customer paid and gets back: an avoir on the sale (refund, or credit on his account).
     */
    protected function giveBack( Order $order, float $amount, string $mode, string $method, string $reason ): SaleReturn
    {
        if ( $mode === self::GIVE_BACK_CREDIT ) {
            $this->customerService->saveTransaction(
                customer: $order->customer,
                operation: CustomerAccountHistory::OPERATION_REFUND,
                amount: $amount,
                description: sprintf( __( 'Avoir : annulation de %s' ), $this->label( $order ) ),
                details: [ 'order_id' => $order->id, 'author_id' => Auth::id() ],
            );
        }

        $avoir = new SaleReturn;
        $avoir->number = $this->sequences->next( 'return' );
        $avoir->order_id = $order->id;
        $avoir->customer_id = $order->customer_id;
        $avoir->author_id = Auth::id();
        $avoir->refund_method = $method;
        $avoir->returned_value = 0;
        $avoir->refunded_amount = $amount;
        $avoir->reason = sprintf(
            $mode === self::GIVE_BACK_CREDIT ? __( 'Annulation de %s : somme gardée en avoir sur le compte client. %s' ) : __( 'Annulation de %s : somme remboursée. %s' ),
            $this->label( $order ),
            $reason
        );
        $avoir->lines = [];
        $avoir->save();

        return $avoir;
    }

    /**
     * After the void every entry of the sale is reversed. The customer's money is then either gone (refund,
     * possibly with another payment type than the one used) or held for him (credit on his account): these
     * entries put each account where it must be.
     *
     * @return array<int, array{0: TransactionAccount, 1: string, 2: float}>
     */
    protected function settlementEntries( Order $order, float $kept, ?string $mode, ?string $method ): array
    {
        $entries = [];
        $add = function ( string $identifier, float $amount, bool $outgoing = false ) use ( &$entries ) {
            $mapping = $this->accounting->paymentAccount( $identifier );

            if ( $mapping === null ) {
                return false;
            }

            [ $account, $incomingEffect ] = $mapping;
            $entries[] = [ $account, $outgoing ? ( $incomingEffect === 'increase' ? 'decrease' : 'increase' ) : $incomingEffect, $amount ];

            return true;
        };

        foreach ( $order->payments->groupBy( 'identifier' ) as $identifier => $payments ) {
            if ( ! $add( (string) $identifier, (float) $payments->sum( 'value' ) ) ) {
                return [];
            }
        }

        foreach ( SaleReturn::where( 'order_id', $order->id )->where( 'refunded_amount', '>', 0 )->get() as $previous ) {
            if ( ! $add( (string) ( $previous->refund_method ?: OrderPayment::PAYMENT_CASH ), (float) $previous->refunded_amount, true ) ) {
                return [];
            }
        }

        if ( $mode !== null && $kept > 0 && ! $add( (string) $method, $kept, true ) ) {
            return [];
        }

        return $entries;
    }

    /**
     * @return \Illuminate\Support\Collection<int, DeliveryNote>
     */
    protected function deliveryNotes( Order $order )
    {
        return DeliveryNote::where( function ( $query ) use ( $order ) {
            $query->where( 'invoiced_order_id', $order->id )->orWhere( 'order_id', $order->id );
        } )->where( 'status', '<>', DeliveryNote::STATUS_CANCELLED )->orderBy( 'id' )->get();
    }

    /**
     * The goods of the invoice came back to stock with it: its delivery notes are cancelled without moving the
     * stock again.
     *
     * @return array<int, string>
     */
    protected function cancelDeliveryNotes( Order $order ): array
    {
        $label = $this->label( $order );
        $codes = [];

        foreach ( $this->deliveryNotes( $order ) as $note ) {
            $note->status = DeliveryNote::STATUS_CANCELLED;
            $note->stock_moved = false;
            $note->notes = trim( ( $note->notes ? $note->notes . "\n" : '' ) . sprintf( __( 'Annulé avec la %s (marchandise reprise en stock par la facture).' ), mb_strtolower( $label ) ) );
            $note->save();
            $codes[] = $note->code;
        }

        return $codes;
    }

    /**
     * A quote converted into this invoice can be invoiced again.
     */
    protected function reopenQuote( Order $order ): void
    {
        Quote::where( 'converted_order_id', $order->id )->get()->each( function ( Quote $quote ) {
            $quote->converted_order_id = null;
            $quote->status = Quote::STATUS_ACCEPTED;
            $quote->save();
        } );
    }
}
