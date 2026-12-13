<?php

use App\Classes\Schema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * H Dental Products — TVA rate 19 % (Paramètres › Société › TVA). Only an unset or zero rate is changed.
 * Since 2026-12-13 the TVA is added on top of the HT prices (see TvaService).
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
