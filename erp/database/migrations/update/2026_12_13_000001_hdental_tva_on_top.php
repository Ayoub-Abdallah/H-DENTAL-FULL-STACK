<?php

use App\Classes\Schema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;

/**
 * H Dental Products — TVA added on top of the HT prices (100 HT + 19 % = 119 TTC).
 *
 * Delivery notes keep the rate they were made with (their total stays HT; TTC = total + TVA).
 * Factures carry it on the order (nexopos_orders_taxes, tax_type "exclusive"); devis already
 * have tax_rate / tax_amount. Existing documents keep their amounts: they had no TVA on top.
 */
return new class extends Migration
{
    public function up(): void
    {
        if ( Schema::hasTable( 'hdental_delivery_notes' ) && ! Schema::hasColumn( 'hdental_delivery_notes', 'tax_rate' ) ) {
            Schema::table( 'hdental_delivery_notes', function ( Blueprint $table ) {
                $table->decimal( 'tax_rate', 8, 3 )->default( 0 )->after( 'total' );
            } );
        }

        /**
         * Devis saved by 1.2.2 stored the TVA "included" in their total: they had no TVA on top.
         */
        if ( Schema::hasTable( 'hdental_quotes' ) ) {
            \Illuminate\Support\Facades\DB::table( 'hdental_quotes' )
                ->whereRaw( 'ABS(total - (subtotal - discount_amount)) < 0.01' )
                ->where( 'tax_amount', '>', 0 )
                ->update( [ 'tax_rate' => 0, 'tax_amount' => 0 ] );
        }
    }

    public function down(): void
    {
        if ( Schema::hasTable( 'hdental_delivery_notes' ) && Schema::hasColumn( 'hdental_delivery_notes', 'tax_rate' ) ) {
            Schema::table( 'hdental_delivery_notes', function ( Blueprint $table ) {
                $table->dropColumn( 'tax_rate' );
            } );
        }
    }
};
