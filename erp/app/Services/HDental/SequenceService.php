<?php

namespace App\Services\HDental;

use App\Models\HDental\Sequence;
use Illuminate\Support\Facades\DB;

/**
 * Unique, gap-free yearly numbering: DEV-2026-0001, BL-2026-0001, FAC-2026-0001...
 */
class SequenceService
{
    public function __construct( protected CompanyService $company )
    {
        // ...
    }

    /**
     * @var array<string, string>
     */
    protected array $prefixOptions = [
        'quote' => 'hd_prefix_quote',
        'delivery' => 'hd_prefix_delivery',
        'invoice' => 'hd_prefix_invoice',
        'purchase' => 'hd_prefix_purchase',
        'reception' => 'hd_prefix_reception',
        'receipt' => 'hd_prefix_receipt',
        'return' => 'hd_prefix_return',
        'virtual_invoice' => 'hd_prefix_virtual_invoice',
        'virtual_delivery' => 'hd_prefix_virtual_delivery',
    ];

    public function next( string $type, ?int $year = null ): string
    {
        /**
         * No document number with a wrong clock (power cut): see ClockGuard.
         */
        app( ClockGuard::class )->assertSane();

        $year = $year ?? (int) ns()->date->format( 'Y' );

        $number = DB::transaction( function () use ( $type, $year ) {
            $sequence = Sequence::where( 'type', $type )
                ->where( 'year', $year )
                ->lockForUpdate()
                ->first();

            if ( ! $sequence instanceof Sequence ) {
                $sequence = new Sequence;
                $sequence->type = $type;
                $sequence->year = $year;
                $sequence->last_number = 0;
            }

            $sequence->last_number = $sequence->last_number + 1;
            $sequence->save();

            return $sequence->last_number;
        } );

        return $this->format( $type, $year, $number );
    }

    public function format( string $type, int $year, int $number ): string
    {
        $option = $this->prefixOptions[ $type ] ?? '';
        $prefix = $this->company->get( $option ) ?: strtoupper( $type );

        return sprintf( '%s-%d-%04d', $prefix, $year, $number );
    }
}
