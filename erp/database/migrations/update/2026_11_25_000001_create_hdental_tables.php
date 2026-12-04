<?php

use App\Classes\Schema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;

/**
 * H Dental Products — business tables (marques, devis, bons de livraison,
 * factures, commandes fournisseurs, réceptions/lots, numérotation,
 * détails de paiement et historique des opérations).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::createIfMissing( 'hdental_brands', function ( Blueprint $table ) {
            $table->id();
            $table->string( 'name' )->unique();
            $table->string( 'country' )->nullable();
            $table->text( 'description' )->nullable();
            $table->unsignedBigInteger( 'author_id' )->nullable();
            $table->timestamps();
        } );

        if ( Schema::hasTable( 'nexopos_products' ) && ! Schema::hasColumn( 'nexopos_products', 'brand_id' ) ) {
            Schema::table( 'nexopos_products', function ( Blueprint $table ) {
                $table->unsignedBigInteger( 'brand_id' )->nullable()->index();
            } );
        }

        if ( Schema::hasTable( 'nexopos_procurements_products' ) && ! Schema::hasColumn( 'nexopos_procurements_products', 'lot_number' ) ) {
            Schema::table( 'nexopos_procurements_products', function ( Blueprint $table ) {
                $table->string( 'lot_number' )->nullable()->index();
            } );
        }

        Schema::createIfMissing( 'hdental_sequences', function ( Blueprint $table ) {
            $table->id();
            $table->string( 'type', 40 );
            $table->unsignedSmallInteger( 'year' );
            $table->unsignedInteger( 'last_number' )->default( 0 );
            $table->timestamps();
            $table->unique( [ 'type', 'year' ] );
        } );

        Schema::createIfMissing( 'hdental_customer_profiles', function ( Blueprint $table ) {
            $table->id();
            $table->unsignedBigInteger( 'customer_id' )->unique();
            $table->string( 'company_name' )->nullable();
            $table->string( 'nif' )->nullable();
            $table->string( 'rc' )->nullable();
            $table->string( 'nis' )->nullable();
            $table->string( 'ai' )->nullable();
            $table->string( 'address' )->nullable();
            $table->string( 'city' )->nullable();
            $table->unsignedSmallInteger( 'payment_terms_days' )->nullable();
            $table->text( 'notes' )->nullable();
            $table->timestamps();
        } );

        Schema::createIfMissing( 'hdental_quotes', function ( Blueprint $table ) {
            $table->id();
            $table->string( 'code' )->unique();
            $table->unsignedBigInteger( 'customer_id' )->index();
            $table->string( 'status', 20 )->default( 'draft' )->index();
            $table->date( 'issue_date' );
            $table->date( 'valid_until' )->nullable();
            $table->decimal( 'subtotal', 18, 5 )->default( 0 );
            $table->string( 'discount_type', 20 )->default( 'percentage' );
            $table->decimal( 'discount_value', 18, 5 )->default( 0 );
            $table->decimal( 'discount_amount', 18, 5 )->default( 0 );
            $table->decimal( 'tax_rate', 8, 3 )->default( 0 );
            $table->decimal( 'tax_amount', 18, 5 )->default( 0 );
            $table->decimal( 'total', 18, 5 )->default( 0 );
            $table->text( 'notes' )->nullable();
            $table->text( 'terms' )->nullable();
            $table->unsignedBigInteger( 'converted_order_id' )->nullable()->index();
            $table->timestamp( 'sent_at' )->nullable();
            $table->timestamp( 'accepted_at' )->nullable();
            $table->timestamp( 'refused_at' )->nullable();
            $table->unsignedBigInteger( 'author_id' )->nullable();
            $table->timestamps();
        } );

        Schema::createIfMissing( 'hdental_quote_items', function ( Blueprint $table ) {
            $table->id();
            $table->unsignedBigInteger( 'quote_id' )->index();
            $table->unsignedBigInteger( 'product_id' )->nullable()->index();
            $table->unsignedBigInteger( 'unit_id' )->nullable();
            $table->unsignedBigInteger( 'unit_quantity_id' )->nullable();
            $table->string( 'name' );
            $table->string( 'sku' )->nullable();
            $table->string( 'unit_name' )->nullable();
            $table->decimal( 'quantity', 18, 5 )->default( 1 );
            $table->decimal( 'unit_price', 18, 5 )->default( 0 );
            $table->decimal( 'discount_percentage', 8, 3 )->default( 0 );
            $table->decimal( 'total', 18, 5 )->default( 0 );
            $table->unsignedInteger( 'position' )->default( 0 );
            $table->timestamps();
        } );

        Schema::createIfMissing( 'hdental_delivery_notes', function ( Blueprint $table ) {
            $table->id();
            $table->string( 'code' )->unique();
            $table->unsignedBigInteger( 'customer_id' )->index();
            $table->unsignedBigInteger( 'quote_id' )->nullable()->index();
            $table->unsignedBigInteger( 'order_id' )->nullable()->index();
            $table->string( 'status', 20 )->default( 'draft' )->index();
            $table->date( 'delivery_date' );
            $table->string( 'delivery_address' )->nullable();
            $table->string( 'recipient_name' )->nullable();
            $table->string( 'driver_name' )->nullable();
            $table->text( 'notes' )->nullable();
            $table->boolean( 'stock_moved' )->default( false );
            $table->unsignedBigInteger( 'invoiced_order_id' )->nullable()->index();
            $table->decimal( 'total', 18, 5 )->default( 0 );
            $table->timestamp( 'validated_at' )->nullable();
            $table->unsignedBigInteger( 'author_id' )->nullable();
            $table->timestamps();
        } );

        Schema::createIfMissing( 'hdental_delivery_note_items', function ( Blueprint $table ) {
            $table->id();
            $table->unsignedBigInteger( 'delivery_note_id' )->index();
            $table->string( 'source_type', 20 )->nullable();
            $table->unsignedBigInteger( 'source_item_id' )->nullable()->index();
            $table->unsignedBigInteger( 'product_id' )->nullable()->index();
            $table->unsignedBigInteger( 'unit_id' )->nullable();
            $table->unsignedBigInteger( 'unit_quantity_id' )->nullable();
            $table->string( 'name' );
            $table->string( 'sku' )->nullable();
            $table->string( 'unit_name' )->nullable();
            $table->decimal( 'quantity_ordered', 18, 5 )->default( 0 );
            $table->decimal( 'quantity_delivered', 18, 5 )->default( 0 );
            $table->decimal( 'unit_price', 18, 5 )->default( 0 );
            $table->decimal( 'discount_percentage', 8, 3 )->default( 0 );
            $table->decimal( 'total', 18, 5 )->default( 0 );
            $table->unsignedInteger( 'position' )->default( 0 );
            $table->timestamps();
        } );

        Schema::createIfMissing( 'hdental_invoices', function ( Blueprint $table ) {
            $table->id();
            $table->unsignedBigInteger( 'order_id' )->unique();
            $table->string( 'number' )->unique();
            $table->string( 'source_type', 20 )->default( 'direct' );
            $table->unsignedBigInteger( 'source_id' )->nullable();
            $table->date( 'issue_date' );
            $table->date( 'due_date' )->nullable()->index();
            $table->text( 'notes' )->nullable();
            $table->unsignedBigInteger( 'author_id' )->nullable();
            $table->timestamps();
        } );

        Schema::createIfMissing( 'hdental_payment_details', function ( Blueprint $table ) {
            $table->id();
            $table->unsignedBigInteger( 'payment_id' )->unique();
            $table->string( 'receipt_number' )->unique();
            $table->string( 'reference' )->nullable();
            $table->string( 'bank' )->nullable();
            $table->date( 'payment_date' )->nullable();
            $table->text( 'note' )->nullable();
            $table->unsignedBigInteger( 'author_id' )->nullable();
            $table->timestamps();
        } );

        Schema::createIfMissing( 'hdental_purchase_orders', function ( Blueprint $table ) {
            $table->id();
            $table->string( 'code' )->unique();
            $table->unsignedBigInteger( 'provider_id' )->index();
            $table->string( 'status', 30 )->default( 'draft' )->index();
            $table->string( 'origin', 20 )->default( 'local' );
            $table->date( 'order_date' );
            $table->date( 'expected_date' )->nullable();
            $table->string( 'currency', 5 )->default( 'DZD' );
            $table->decimal( 'exchange_rate', 18, 6 )->default( 1 );
            $table->decimal( 'transport_fees', 18, 5 )->default( 0 );
            $table->decimal( 'customs_fees', 18, 5 )->default( 0 );
            $table->decimal( 'transit_fees', 18, 5 )->default( 0 );
            $table->decimal( 'other_fees', 18, 5 )->default( 0 );
            $table->string( 'fees_allocation', 20 )->default( 'value' );
            $table->decimal( 'subtotal', 18, 5 )->default( 0 );
            $table->decimal( 'total_fees', 18, 5 )->default( 0 );
            $table->decimal( 'total', 18, 5 )->default( 0 );
            $table->string( 'supplier_reference' )->nullable();
            $table->text( 'notes' )->nullable();
            $table->unsignedBigInteger( 'author_id' )->nullable();
            $table->timestamps();
        } );

        Schema::createIfMissing( 'hdental_purchase_order_items', function ( Blueprint $table ) {
            $table->id();
            $table->unsignedBigInteger( 'purchase_order_id' )->index();
            $table->unsignedBigInteger( 'product_id' )->index();
            $table->unsignedBigInteger( 'unit_id' );
            $table->string( 'name' );
            $table->string( 'sku' )->nullable();
            $table->string( 'unit_name' )->nullable();
            $table->decimal( 'quantity_ordered', 18, 5 )->default( 0 );
            $table->decimal( 'quantity_received', 18, 5 )->default( 0 );
            $table->decimal( 'unit_price', 18, 5 )->default( 0 );
            $table->decimal( 'total', 18, 5 )->default( 0 );
            $table->unsignedInteger( 'position' )->default( 0 );
            $table->timestamps();
        } );

        Schema::createIfMissing( 'hdental_receptions', function ( Blueprint $table ) {
            $table->id();
            $table->string( 'code' )->unique();
            $table->unsignedBigInteger( 'purchase_order_id' )->index();
            $table->unsignedBigInteger( 'procurement_id' )->nullable()->index();
            $table->date( 'reception_date' );
            $table->string( 'supplier_delivery_reference' )->nullable();
            $table->decimal( 'total_cost', 18, 5 )->default( 0 );
            $table->text( 'notes' )->nullable();
            $table->unsignedBigInteger( 'author_id' )->nullable();
            $table->timestamps();
        } );

        Schema::createIfMissing( 'hdental_reception_items', function ( Blueprint $table ) {
            $table->id();
            $table->unsignedBigInteger( 'reception_id' )->index();
            $table->unsignedBigInteger( 'purchase_order_item_id' )->index();
            $table->unsignedBigInteger( 'product_id' )->index();
            $table->unsignedBigInteger( 'unit_id' );
            $table->unsignedBigInteger( 'procurement_product_id' )->nullable();
            $table->decimal( 'quantity', 18, 5 )->default( 0 );
            $table->string( 'lot_number' )->nullable()->index();
            $table->date( 'expiration_date' )->nullable()->index();
            $table->decimal( 'unit_cost', 18, 5 )->default( 0 );
            $table->timestamps();
        } );

        Schema::createIfMissing( 'hdental_activity_logs', function ( Blueprint $table ) {
            $table->id();
            $table->unsignedBigInteger( 'user_id' )->nullable()->index();
            $table->string( 'action', 40 )->index();
            $table->string( 'module', 40 )->index();
            $table->string( 'subject_type' )->nullable();
            $table->unsignedBigInteger( 'subject_id' )->nullable();
            $table->string( 'subject_label' )->nullable();
            $table->text( 'description' )->nullable();
            $table->json( 'properties' )->nullable();
            $table->string( 'ip_address', 45 )->nullable();
            $table->timestamp( 'created_at' )->nullable()->index();
        } );
    }

    public function down(): void
    {
        foreach ( [
            'hdental_activity_logs',
            'hdental_reception_items',
            'hdental_receptions',
            'hdental_purchase_order_items',
            'hdental_purchase_orders',
            'hdental_payment_details',
            'hdental_invoices',
            'hdental_delivery_note_items',
            'hdental_delivery_notes',
            'hdental_quote_items',
            'hdental_quotes',
            'hdental_customer_profiles',
            'hdental_sequences',
            'hdental_brands',
        ] as $table ) {
            Schema::dropIfExists( $table );
        }

        if ( Schema::hasColumn( 'nexopos_products', 'brand_id' ) ) {
            Schema::table( 'nexopos_products', fn( Blueprint $table ) => $table->dropColumn( 'brand_id' ) );
        }

        if ( Schema::hasColumn( 'nexopos_procurements_products', 'lot_number' ) ) {
            Schema::table( 'nexopos_procurements_products', fn( Blueprint $table ) => $table->dropColumn( 'lot_number' ) );
        }
    }
};
