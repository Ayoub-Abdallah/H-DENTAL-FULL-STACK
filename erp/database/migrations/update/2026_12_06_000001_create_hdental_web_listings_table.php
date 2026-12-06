<?php

use App\Classes\Schema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;

/**
 * H Dental Products — online catalogue managed from the POS: which products are
 * published on the shop, their Arabic / English texts and the last synchronisation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::createIfMissing( 'hdental_web_listings', function ( Blueprint $table ) {
            $table->id();
            $table->unsignedBigInteger( 'product_id' )->unique();
            $table->boolean( 'published' )->default( false )->index();
            $table->boolean( 'featured' )->default( false );
            $table->string( 'badge', 10 )->nullable();
            $table->decimal( 'compare_at_price', 18, 5 )->nullable();
            $table->string( 'name_ar' )->nullable();
            $table->string( 'name_en' )->nullable();
            $table->string( 'short_fr', 400 )->nullable();
            $table->string( 'short_ar', 400 )->nullable();
            $table->string( 'short_en', 400 )->nullable();
            $table->text( 'description_ar' )->nullable();
            $table->text( 'description_en' )->nullable();
            $table->json( 'image_keys' )->nullable();
            $table->string( 'pushed_hash', 64 )->nullable();
            $table->timestamp( 'pushed_at' )->nullable();
            $table->text( 'push_error' )->nullable();
            $table->timestamps();
        } );
    }

    public function down(): void
    {
        Schema::dropIfExists( 'hdental_web_listings' );
    }
};
