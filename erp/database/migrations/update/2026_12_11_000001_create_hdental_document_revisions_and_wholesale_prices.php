<?php

use App\Classes\Schema;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * H Dental Products — editable invoices and delivery notes, and two prices per product.
 *
 * - hdental_document_revisions keeps every change of an issued invoice or a validated delivery note
 *   (who, when, why, before/after, money given back to the customer).
 * - "Modifier les factures" permission.
 * - The counter (POS, invoices, quotes, BL) now sells at the wholesale price and the online shop at the
 *   retail price. The price used at the counter until now was the retail field: it is copied to the
 *   wholesale field so that counter prices stay exactly the same.
 */
return new class extends Migration
{
    public function up(): void
    {
        if ( ! Schema::hasTable( 'hdental_document_revisions' ) ) {
            Schema::create( 'hdental_document_revisions', function ( Blueprint $table ) {
                $table->bigIncrements( 'id' );
                $table->string( 'document_type', 20 );
                $table->unsignedBigInteger( 'document_id' );
                $table->unsignedBigInteger( 'order_id' )->nullable();
                $table->unsignedInteger( 'revision' )->default( 1 );
                $table->text( 'reason' )->nullable();
                $table->longText( 'before' )->nullable();
                $table->longText( 'after' )->nullable();
                $table->longText( 'linked' )->nullable();
                $table->decimal( 'total_before', 18, 5 )->default( 0 );
                $table->decimal( 'total_after', 18, 5 )->default( 0 );
                $table->decimal( 'refunded_amount', 18, 5 )->default( 0 );
                $table->string( 'refund_method' )->nullable();
                $table->unsignedBigInteger( 'author_id' )->nullable();
                $table->timestamps();

                $table->index( [ 'document_type', 'document_id' ] );
                $table->index( 'order_id' );
            } );
        }

        $permission = Permission::firstOrNew( [ 'namespace' => 'hdental.update.invoices' ] );
        $permission->name = $permission->exists ? $permission->name : ( Permission::where( 'name', 'Modifier les factures' )->exists() ? 'Modifier les factures (H Dental)' : 'Modifier les factures' );
        $permission->description = 'Permet de modifier une facture émise (lignes, prix, remises, échéance), avec historique des modifications.';
        $permission->save();

        foreach ( [ Role::ADMIN, Role::STOREADMIN ] as $namespace ) {
            $role = Role::namespace( $namespace );

            if ( $role instanceof Role ) {
                $role->addPermissions( [ 'hdental.update.invoices' ] );
            }
        }

        if ( Schema::hasTable( 'nexopos_products_unit_quantities' ) ) {
            DB::table( 'nexopos_products_unit_quantities' )->update( [
                'wholesale_price' => DB::raw( 'sale_price' ),
                'wholesale_price_edit' => DB::raw( 'CASE WHEN sale_price_edit > 0 THEN sale_price_edit ELSE sale_price END' ),
            ] );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists( 'hdental_document_revisions' );
        Permission::where( 'namespace', 'hdental.update.invoices' )->delete();
    }
};
