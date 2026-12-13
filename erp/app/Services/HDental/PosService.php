<?php

namespace App\Services\HDental;

use App\Exceptions\NotAllowedException;
use App\Models\Order;
use App\Models\PaymentType;
use App\Models\ProductUnitQuantity;
use App\Services\OrdersService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Counter sale (vente au comptoir): finalised directly from the POS,
 * without quote or delivery note. Stock, customer and payments are
 * updated by the NexoPOS order engine.
 */
class PosService
{
    public function __construct(
        protected OrdersService $orders,
        protected CatalogService $catalog,
        protected DocumentCalculator $calculator,
        protected CompanyService $company,
        protected InvoiceService $invoices,
        protected ActivityLogger $logger,
    ) {
        // ...
    }

    /**
     * Highest discount (percent) the current user may grant.
     */
    public function maxDiscount(): float
    {
        if ( Gate::allows( 'hdental.manage.company' ) ) {
            return 100;
        }

        return max( 0, (float) $this->company->get( 'hd_max_seller_discount', 10 ) );
    }

    /**
     * Only authorised users may change the catalogue price at the counter.
     */
    public function canEditPrice(): bool
    {
        return Gate::any( [ 'hdental.pos.edit-price', 'hdental.manage.company' ] );
    }

    /**
     * @param  array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function sale( array $data ): array
    {
        app( ClockGuard::class )->assertSane();

        return DB::transaction( function () use ( $data ) {
            $customerId = (int) ( $data[ 'customer_id' ] ?? 0 ) ?: (int) ns()->option->get( 'ns_customers_default' );
            $customer = $this->catalog->customerOrFail( $customerId );

            $canEditPrice = $this->canEditPrice();

            $lines = collect( $data[ 'items' ] ?? [] )
                ->map( function ( $line ) use ( $canEditPrice ) {
                    $resolved = $this->catalog->resolveLine( $line );

                    /**
                     * Without the permission, the price always comes from the catalogue.
                     */
                    if ( ! $canEditPrice && $resolved[ 'product_id' ] ) {
                        $unitQuantity = ProductUnitQuantity::find( $resolved[ 'unit_quantity_id' ] );
                        $resolved[ 'unit_price' ] = $unitQuantity ? $this->catalog->counterPrice( $unitQuantity ) : 0.0;
                    }

                    if ( $resolved[ 'unit_price' ] < 0 ) {
                        throw new NotAllowedException( __( 'Le prix unitaire ne peut pas être négatif.' ) );
                    }

                    return $resolved;
                } )
                ->filter( fn( $line ) => $line[ 'quantity' ] > 0 )
                ->values();

            if ( $lines->isEmpty() ) {
                throw new NotAllowedException( __( 'Le panier est vide.' ) );
            }

            $maxDiscount = $this->maxDiscount();
            $discountType = ( $data[ 'discount_type' ] ?? 'percentage' ) === 'flat' ? 'flat' : 'percentage';
            $discountValue = max( 0, (float) ( $data[ 'discount_value' ] ?? 0 ) );
            /**
             * Counter prices are retail prices: no TVA unless « TVA à la caisse » is on (or chosen for this sale).
             */
            $tvaRate = app( TvaService::class )->rateFor( TvaService::DOC_POS, $data );
            $totals = $this->calculator->totals( $lines->toArray(), $discountType, $discountValue, $tvaRate );

            $grossTotal = $lines->sum( fn( $line ) => $line[ 'quantity' ] * $line[ 'unit_price' ] );
            $effectiveDiscount = $grossTotal > 0 ? ( ( $grossTotal - $totals[ 'total_without_tax' ] ) / $grossTotal ) * 100 : 0;

            if ( $effectiveDiscount > $maxDiscount + 0.01 ) {
                throw new NotAllowedException( sprintf( __( 'Remise non autorisée : maximum %s %% pour votre rôle.' ), rtrim( rtrim( number_format( $maxDiscount, 2, ',', '' ), '0' ), ',' ) ) );
            }

            $allowed = PaymentType::active()->pluck( 'identifier' )->toArray();
            $payments = collect( $data[ 'payments' ] ?? [] )
                ->filter( fn( $payment ) => (float) ( $payment[ 'value' ] ?? 0 ) > 0 )
                ->values();

            foreach ( $payments as $payment ) {
                if ( ! in_array( $payment[ 'identifier' ] ?? '', $allowed ) ) {
                    throw new NotAllowedException( __( 'Mode de paiement invalide ou désactivé.' ) );
                }
            }

            $paid = (float) $payments->sum( 'value' );
            $change = 0;

            /**
             * Cash handed over above the total is returned as change.
             */
            if ( $paid > $totals[ 'total' ] ) {
                $change = round( $paid - $totals[ 'total' ], 2 );
                $excess = $change;
                $payments = $payments->map( function ( $payment ) use ( &$excess ) {
                    if ( $excess > 0 && $payment[ 'identifier' ] === 'cash-payment' ) {
                        $reduce = min( $excess, (float) $payment[ 'value' ] );
                        $payment[ 'value' ] = (float) $payment[ 'value' ] - $reduce;
                        $excess -= $reduce;
                    }

                    return $payment;
                } )->filter( fn( $payment ) => (float) $payment[ 'value' ] > 0 )->values();

                if ( $excess > 0.009 ) {
                    throw new NotAllowedException( __( 'Le montant encaissé dépasse le total (seules les espèces peuvent rendre la monnaie).' ) );
                }
            }

            if ( $payments->sum( 'value' ) < $totals[ 'total' ] - 0.01 && $customerId === (int) ns()->option->get( 'ns_customers_default' ) ) {
                throw new NotAllowedException( __( 'Une vente à crédit nécessite un client identifié.' ) );
            }

            $payload = array_merge( app( TvaService::class )->orderPayload( $totals[ 'total_without_tax' ], $tvaRate ), [
                'customer_id' => $customer->id,
                'type' => [ 'identifier' => Order::TYPE_TAKEAWAY ],
                'discount_type' => $discountType,
                'discount_percentage' => $discountType === 'percentage' ? $discountValue : 0,
                'discount' => $totals[ 'discount_amount' ],
                'subtotal' => $totals[ 'subtotal' ],
                'shipping' => 0,
                'coupons' => [],
                'note' => $data[ 'note' ] ?? null,
                'author_id' => Auth::id(),
                'products' => $lines->map( fn( $line ) => [
                    'product_id' => $line[ 'product_id' ],
                    'unit_quantity_id' => $line[ 'unit_quantity_id' ],
                    'unit_id' => $line[ 'unit_id' ],
                    'name' => $line[ 'name' ],
                    'quantity' => $line[ 'quantity' ],
                    'unit_price' => $line[ 'unit_price' ],
                    'discount_type' => 'percentage',
                    'discount_percentage' => $line[ 'discount_percentage' ],
                    'discount' => $this->calculator->round( $line[ 'quantity' ] * $line[ 'unit_price' ] * $line[ 'discount_percentage' ] / 100 ),
                    'total_price' => $this->calculator->lineTotal( $line[ 'quantity' ], $line[ 'unit_price' ], $line[ 'discount_percentage' ] ),
                    'mode' => 'normal',
                    'product_type' => 'product',
                ] )->toArray(),
                'payments' => $payments->map( fn( $payment ) => [ 'identifier' => $payment[ 'identifier' ], 'value' => (float) $payment[ 'value' ] ] )->toArray(),
            ] );

            if ( $payments->isEmpty() ) {
                $payload[ 'payment_status' ] = Order::PAYMENT_UNPAID;
            }

            $order = $this->orders->create( $payload )[ 'data' ][ 'order' ];

            if ( $change > 0 ) {
                $order->change = $change;
                $order->tendered = $paid;
                $order->save();
            }

            /**
             * Bank references (cheque number, transfer id) on the receipts.
             */
            $order->load( 'payments' );
            foreach ( $order->payments->values() as $index => $orderPayment ) {
                $this->invoices->saveDetails( $orderPayment, $payments[ $index ] ?? [] );
            }

            $invoice = ! empty( $data[ 'with_invoice' ] ) ? $this->invoices->registerOrder( $order ) : null;

            $this->logger->log( 'created', 'sales', sprintf(
                __( 'Vente comptoir %s (%s) pour %s' ),
                $order->code,
                ns()->currency->define( (float) $order->total )->format(),
                $this->catalog->customerName( $customer )
            ), $order, $order->code );

            return [
                'order_id' => $order->id,
                'code' => $order->code,
                'total' => (float) $order->total,
                'tax_rate' => $tvaRate,
                'tax_amount' => $totals[ 'tax_amount' ],
                'paid' => (float) $order->payments->sum( 'value' ),
                'change' => $change,
                'payment_status' => $order->payment_status,
                'invoice_number' => $invoice?->number,
            ];
        } );
    }
}
