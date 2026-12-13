<?php

use App\Classes\Schema;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;

/**
 * H Dental Products — virtual edition (red app for the staff).
 *
 * Virtual BL and factures: same customers, products and template as the real ones, their own numbering
 * (BLV / FV), and no effect on stock, sales, payments, balances, accounting or reports.
 * Role « Personnel (édition virtuelle) »: this module only, plus reading products and customers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::createIfMissing( 'hdental_virtual_documents', function ( Blueprint $table ) {
            $table->id();
            $table->string( 'type', 20 )->index();
            $table->string( 'number' )->unique();
            $table->unsignedBigInteger( 'customer_id' )->index();
            $table->date( 'issue_date' );
            $table->date( 'due_date' )->nullable();
            $table->string( 'delivery_address' )->nullable();
            $table->string( 'recipient_name' )->nullable();
            $table->string( 'driver_name' )->nullable();
            $table->decimal( 'subtotal', 18, 5 )->default( 0 );
            $table->string( 'discount_type', 20 )->default( 'percentage' );
            $table->decimal( 'discount_value', 18, 5 )->default( 0 );
            $table->decimal( 'discount_amount', 18, 5 )->default( 0 );
            $table->decimal( 'tax_rate', 8, 3 )->default( 0 );
            $table->decimal( 'tax_amount', 18, 5 )->default( 0 );
            $table->decimal( 'total', 18, 5 )->default( 0 );
            $table->decimal( 'paid', 18, 5 )->default( 0 );
            $table->text( 'notes' )->nullable();
            $table->string( 'status', 20 )->default( 'issued' )->index();
            $table->unsignedBigInteger( 'author_id' )->nullable();
            $table->timestamps();
        } );

        Schema::createIfMissing( 'hdental_virtual_document_items', function ( Blueprint $table ) {
            $table->id();
            $table->unsignedBigInteger( 'document_id' )->index();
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

        $permission = Permission::firstOrNew( [ 'namespace' => 'hdental.use.virtual-documents' ] );
        $permission->name = $permission->exists ? $permission->name : 'Édition virtuelle (H Dental)';
        $permission->namespace = 'hdental.use.virtual-documents';
        $permission->description = 'BL et factures virtuels (application rouge) : sans effet sur le stock, les ventes et les paiements.';
        $permission->save();

        foreach ( [ Role::ADMIN, Role::STOREADMIN ] as $namespace ) {
            Role::namespace( $namespace )?->addPermissions( [ 'hdental.use.virtual-documents' ] );
        }

        $role = Role::namespace( 'hdental.virtual-staff' );

        if ( ! $role instanceof Role ) {
            $role = new Role;
            $role->namespace = 'hdental.virtual-staff';
            $role->name = Role::where( 'name', 'Personnel (édition virtuelle)' )->exists() ? 'Personnel (édition virtuelle) H Dental' : 'Personnel (édition virtuelle)';
            $role->description = 'Application rouge : voit les produits, le stock et les clients, crée des BL et factures virtuels. Ne touche jamais au stock.';
            $role->locked = false;
            $role->save();
        }

        $role->addPermissions( collect( [
            'hdental.use.virtual-documents',
            'nexopos.read.products',
            'nexopos.read.customers',
            'nexopos.create.customers',
            'hdental.read.stock',
        ] )->filter( fn( $namespace ) => Permission::namespace( $namespace ) instanceof Permission )->values()->toArray() );
    }

    public function down(): void
    {
        Schema::dropIfExists( 'hdental_virtual_document_items' );
        Schema::dropIfExists( 'hdental_virtual_documents' );
    }
};
