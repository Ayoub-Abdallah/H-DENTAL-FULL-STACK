<?php

use App\Classes\Schema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * H Dental Products — TVA 19 % on factures and devis (Total HT, TVA 19 %, Total TTC).
 *
 * Prices stay the final amounts (TVA included): totals, payments and balances do not change,
 * the documents show how much of the total is TVA. Paramètres › Société › TVA (%) changes the rate.
 * Only an unset or zero rate is changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if ( ! Schema::hasTable( 'nexopos_options' ) ) {
            return;
        }

        $current = DB::table( 'nexopos_options' )->where( 'key', 'hd_tva_rate' )->first();

        if ( $current === null ) {
            DB::table( 'nexopos_options' )->insert( [
                'key' => 'hd_tva_rate',
                'value' => '19',
                'array' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ] );
        } elseif ( (float) $current->value <= 0 ) {
            DB::table( 'nexopos_options' )->where( 'id', $current->id )->update( [ 'value' => '19', 'updated_at' => now() ] );
        }
    }

    public function down(): void
    {
        // The rate is a setting: it stays as it is.
    }
};
