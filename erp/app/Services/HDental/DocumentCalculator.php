<?php

namespace App\Services\HDental;

/**
 * Computes document lines and totals consistently for devis, BL and
 * factures. Prices are HT; the TVA, when the document has it, is added on
 * top (see TvaService): total = HT − remise + TVA.
 */
class DocumentCalculator
{
    public function __construct( protected CompanyService $company )
    {
        // ...
    }

    public function round( float $value ): float
    {
        return round( $value, 2 );
    }

    public function lineTotal( float $quantity, float $unitPrice, float $discountPercentage = 0 ): float
    {
        $gross = $quantity * $unitPrice;
        $discount = $gross * max( 0, min( 100, $discountPercentage ) ) / 100;

        return $this->round( $gross - $discount );
    }

    /**
     * @param  array<int, array{quantity: float|int|string, unit_price: float|int|string, discount_percentage?: float|int|string}> $lines
     * @param  float                                                                                                              $taxRate TVA added on top (0 = none)
     * @return array{subtotal: float, discount_amount: float, total: float, tax_rate: float, tax_amount: float, total_without_tax: float}
     */
    public function totals( array $lines, string $discountType = 'percentage', float $discountValue = 0, float $taxRate = 0 ): array
    {
        $subtotal = $this->round( collect( $lines )->sum( fn( $line ) => $this->lineTotal(
            (float) $line[ 'quantity' ],
            (float) $line[ 'unit_price' ],
            (float) ( $line[ 'discount_percentage' ] ?? 0 )
        ) ) );

        $discountAmount = $discountType === 'flat'
            ? min( $subtotal, max( 0, $discountValue ) )
            : $this->round( $subtotal * max( 0, min( 100, $discountValue ) ) / 100 );

        $withoutTax = $this->round( $subtotal - $discountAmount );

        return array_merge( [
            'subtotal' => $subtotal,
            'discount_amount' => $this->round( $discountAmount ),
        ], $this->taxOnTop( $withoutTax, $taxRate ) );
    }

    /**
     * @return array{total_without_tax: float, tax_rate: float, tax_amount: float, total: float}
     */
    public function taxOnTop( float $withoutTax, float $rate ): array
    {
        $withoutTax = $this->round( $withoutTax );
        $rate = max( 0, $rate );
        $tax = $rate > 0 ? $this->round( $withoutTax * $rate / 100 ) : 0.0;

        return [
            'total_without_tax' => $withoutTax,
            'tax_rate' => $rate,
            'tax_amount' => $tax,
            'total' => $this->round( $withoutTax + $tax ),
        ];
    }

    /**
     * French "montant en lettres" used on invoices (dinars algériens).
     */
    public function amountInWords( float $amount ): string
    {
        $dinars = (int) floor( $amount );
        $centimes = (int) round( ( $amount - $dinars ) * 100 );

        $words = $this->numberToWords( $dinars ) . ' dinar' . ( $dinars > 1 ? 's' : '' ) . ' algérien' . ( $dinars > 1 ? 's' : '' );

        if ( $centimes > 0 ) {
            $words .= ' et ' . $this->numberToWords( $centimes ) . ' centime' . ( $centimes > 1 ? 's' : '' );
        }

        return ucfirst( $words );
    }

    public function numberToWords( int $number ): string
    {
        if ( $number === 0 ) {
            return 'zéro';
        }

        $units = [ '', 'un', 'deux', 'trois', 'quatre', 'cinq', 'six', 'sept', 'huit', 'neuf', 'dix', 'onze', 'douze', 'treize', 'quatorze', 'quinze', 'seize', 'dix-sept', 'dix-huit', 'dix-neuf' ];
        $tens = [ '', '', 'vingt', 'trente', 'quarante', 'cinquante', 'soixante', 'soixante', 'quatre-vingt', 'quatre-vingt' ];

        $below100 = function ( int $n ) use ( $units, $tens ): string {
            if ( $n < 20 ) {
                return $units[ $n ];
            }

            $ten = intdiv( $n, 10 );
            $unit = $n % 10;

            if ( $ten === 7 || $ten === 9 ) {
                $unit += 10;
            }

            $word = $tens[ $ten ];

            if ( $unit === 0 ) {
                return $ten === 8 ? $word . 's' : $word;
            }

            if ( ( $unit === 1 || $unit === 11 ) && $ten !== 8 && $ten !== 9 ) {
                return $word . ' et ' . $units[ $unit ];
            }

            return $word . '-' . $units[ $unit ];
        };

        $below1000 = function ( int $n ) use ( $below100, $units ): string {
            $hundreds = intdiv( $n, 100 );
            $rest = $n % 100;
            $parts = [];

            if ( $hundreds > 0 ) {
                $parts[] = $hundreds === 1 ? 'cent' : $units[ $hundreds ] . ' cent' . ( $rest === 0 ? 's' : '' );
            }

            if ( $rest > 0 ) {
                $parts[] = $below100( $rest );
            }

            return implode( ' ', $parts );
        };

        $parts = [];
        $billions = intdiv( $number, 1_000_000_000 );
        $millions = intdiv( $number % 1_000_000_000, 1_000_000 );
        $thousands = intdiv( $number % 1_000_000, 1000 );
        $rest = $number % 1000;

        if ( $billions > 0 ) {
            $parts[] = $below1000( $billions ) . ' milliard' . ( $billions > 1 ? 's' : '' );
        }

        if ( $millions > 0 ) {
            $parts[] = $below1000( $millions ) . ' million' . ( $millions > 1 ? 's' : '' );
        }

        if ( $thousands > 0 ) {
            $parts[] = $thousands === 1 ? 'mille' : rtrim( $below1000( $thousands ), 's' ) . ' mille';
        }

        if ( $rest > 0 ) {
            $parts[] = $below1000( $rest );
        }

        return implode( ' ', $parts );
    }
}
