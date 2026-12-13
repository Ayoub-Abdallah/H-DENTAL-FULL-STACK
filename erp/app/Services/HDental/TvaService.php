<?php

namespace App\Services\HDental;

use App\Models\Order;
use App\Models\OrderTax;

/**
 * TVA added on top of the prices: the prices typed in the POS are HT,
 * TVA = HT × taux, TTC = HT + TVA (100 HT → 19 TVA → 119 TTC).
 *
 * Each kind of document has its own switch in Paramètres › Société › TVA
 * (factures and devis/proforma on by default, BL and caisse off: retail
 * prices already are final prices), and every document can switch it on
 * or off. A document keeps the rate it was made with, so changing the
 * settings later never changes an existing document.
 *
 * Orders (factures, ventes caisse) carry it the NexoPOS way: tax_type
 * "exclusive", tax_value, one nexopos_orders_taxes row named « TVA ».
 * Their total is TTC, so payments, balances and receivables follow.
 */
class TvaService
{
    public const DOC_INVOICE = 'invoices';

    public const DOC_QUOTE = 'quotes';

    public const DOC_DELIVERY = 'delivery';

    public const DOC_POS = 'pos';

    public const TAX_NAME = 'TVA';

    public function __construct( protected CompanyService $company )
    {
        // ...
    }

    public function rate(): float
    {
        return $this->company->tvaRate();
    }

    /**
     * Whether new documents of this kind get the TVA by default.
     */
    public function enabledFor( string $document ): bool
    {
        if ( $this->rate() <= 0 ) {
            return false;
        }

        $key = 'hd_tva_' . $document;
        $value = $this->company->get( $key, $this->company->defaults()[ $key ] ?? 'no' );

        return in_array( $value, [ 'yes', '1', 1, true, 'true', 'on' ], true );
    }

    /**
     * @return array<string, bool>
     */
    public function switches(): array
    {
        return [
            self::DOC_INVOICE => $this->enabledFor( self::DOC_INVOICE ),
            self::DOC_QUOTE => $this->enabledFor( self::DOC_QUOTE ),
            self::DOC_DELIVERY => $this->enabledFor( self::DOC_DELIVERY ),
            self::DOC_POS => $this->enabledFor( self::DOC_POS ),
        ];
    }

    /**
     * The rate a new or edited document gets: the explicit choice of the
     * user ("apply_tva" true/false) or, without one, the setting.
     *
     * @param array<string, mixed> $data
     */
    public function rateFor( string $document, array $data, ?float $current = null ): float
    {
        if ( array_key_exists( 'apply_tva', $data ) && $data[ 'apply_tva' ] !== null && $data[ 'apply_tva' ] !== '' ) {
            $apply = filter_var( $data[ 'apply_tva' ], FILTER_VALIDATE_BOOLEAN );

            if ( ! $apply ) {
                return 0.0;
            }

            /**
             * An existing document keeps its own rate when the TVA stays on.
             */
            return $current !== null && $current > 0 ? $current : $this->rate();
        }

        if ( $current !== null ) {
            return $current;
        }

        return $this->enabledFor( $document ) ? $this->rate() : 0.0;
    }

    /**
     * @return array{total_without_tax: float, tax_rate: float, tax_amount: float, total: float}
     */
    public function onTop( float $base, float $rate ): array
    {
        $base = round( $base, 2 );
        $rate = max( 0, $rate );
        $tax = $rate > 0 ? round( $base * $rate / 100, 2 ) : 0.0;

        return [
            'total_without_tax' => $base,
            'tax_rate' => $rate,
            'tax_amount' => $tax,
            'total' => round( $base + $tax, 2 ),
        ];
    }

    /**
     * Rate carried by an order (0 when it has no TVA on top).
     */
    public function orderRate( Order $order ): float
    {
        if ( $order->tax_type !== 'exclusive' ) {
            return 0.0;
        }

        $order->loadMissing( 'taxes' );

        return (float) $order->taxes->sum( 'rate' );
    }

    /**
     * Fields to merge into a NexoPOS order payload so the order is created
     * with its TVA (total = HT − remise + TVA + livraison).
     *
     * @return array<string, mixed>
     */
    public function orderPayload( float $base, float $rate ): array
    {
        if ( $rate <= 0 ) {
            return [ 'tax_type' => null, 'tax_value' => 0, 'taxes' => [] ];
        }

        return [
            'tax_type' => 'exclusive',
            'tax_value' => $this->onTop( $base, $rate )[ 'tax_amount' ],
            'taxes' => [ [ 'tax_id' => null, 'name' => self::TAX_NAME, 'rate' => $rate ] ],
        ];
    }

    /**
     * Puts (or removes) the TVA on an existing order whose subtotal,
     * discount and shipping are already up to date, and saves it.
     */
    public function applyToOrder( Order $order, float $rate ): void
    {
        OrderTax::where( 'order_id', $order->id )->delete();

        $base = max( 0, round( (float) $order->subtotal - (float) $order->discount - (float) $order->total_coupons, 2 ) );

        if ( $rate > 0 ) {
            $computed = $this->onTop( $base, $rate );

            $orderTax = new OrderTax;
            $orderTax->order_id = $order->id;
            $orderTax->tax_id = null;
            $orderTax->tax_name = self::TAX_NAME;
            $orderTax->rate = $rate;
            $orderTax->tax_value = $computed[ 'tax_amount' ];
            $orderTax->save();

            $order->tax_type = 'exclusive';
            $order->tax_value = $computed[ 'tax_amount' ];
        } else {
            $order->tax_type = null;
            $order->tax_value = 0;
        }

        $order->total_without_tax = $base;
        $order->total = round( $base + (float) $order->tax_value + (float) $order->shipping, 2 );
        $order->total_with_tax = $order->total;
        $order->unsetRelation( 'taxes' );
        $order->save();
    }

    /**
     * Totals block for the PDFs and the detail pages of an order.
     *
     * @return array{subtotal: float, discount_amount: float, shipping: float, total_without_tax: float, tax_rate: float, tax_amount: float, total: float}
     */
    public function orderTotals( Order $order ): array
    {
        $rate = $this->orderRate( $order );
        $base = max( 0, round( (float) $order->subtotal - (float) $order->discount - (float) $order->total_coupons, 2 ) );

        return [
            'subtotal' => round( (float) $order->subtotal, 2 ),
            'discount_amount' => round( (float) $order->discount, 2 ),
            'shipping' => round( (float) $order->shipping, 2 ),
            'total_without_tax' => $base,
            'tax_rate' => $rate,
            'tax_amount' => $rate > 0 ? round( (float) $order->tax_value, 2 ) : 0.0,
            'total' => round( (float) $order->total, 2 ),
        ];
    }

    /**
     * "19" or "9,5" for labels.
     */
    public function label( float $rate ): string
    {
        return rtrim( rtrim( number_format( $rate, 2, ',', '' ), '0' ), ',' );
    }
}
