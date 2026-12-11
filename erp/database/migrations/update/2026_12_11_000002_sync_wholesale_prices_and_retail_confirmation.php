<?php

use App\Classes\Schema;
use App\Models\ProductUnitQuantity;
use App\Services\TaxService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;

/**
 * H Dental Products — counter (wholesale) and online (retail) prices.
 *
 * - Every derived price (gross, net, tax) is recomputed from the edited prices, so the wholesale price
 *   copied by the previous migration is complete.
 * - retail_confirmed: the team confirmed that a product is sold online at the same price as at the counter
 *   (otherwise publishing it asks for its retail price).
 */
return new class extends Migration
{
    public function up(): void
    {
        if ( Schema::hasTable( 'hdental_web_listings' ) && ! Schema::hasColumn( 'hdental_web_listings', 'retail_confirmed' ) ) {
            Schema::table( 'hdental_web_listings', function ( Blueprint $table ) {
                $table->boolean( 'retail_confirmed' )->default( false );
            } );
        }

        $taxes = app( TaxService::class );

        ProductUnitQuantity::with( 'product' )->chunkById( 200, function ( $unitQuantities ) use ( $taxes ) {
            foreach ( $unitQuantities as $unitQuantity ) {
                if ( ! $unitQuantity->product ) {
                    continue;
                }

                /**
                 * Older rows may only have the computed price: it becomes the edited price.
                 */
                if ( (float) $unitQuantity->sale_price_edit <= 0 && (float) $unitQuantity->sale_price > 0 ) {
                    $unitQuantity->sale_price_edit = $unitQuantity->sale_price;
                }

                if ( (float) $unitQuantity->wholesale_price_edit <= 0 ) {
                    $unitQuantity->wholesale_price_edit = $unitQuantity->sale_price_edit;
                }

                $taxes->computeTax( $unitQuantity, $unitQuantity->product->tax_group_id, $unitQuantity->product->tax_type );
            }
        } );
    }

    public function down(): void
    {
        if ( Schema::hasColumn( 'hdental_web_listings', 'retail_confirmed' ) ) {
            Schema::table( 'hdental_web_listings', fn( Blueprint $table ) => $table->dropColumn( 'retail_confirmed' ) );
        }
    }
};
