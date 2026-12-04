<?php

use App\Classes\Schema;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;

/**
 * H Dental Products — counter sales follow-up:
 * returns (bons de retour / avoirs), parked carts and the
 * permissions protecting sale cancellation and price edition.
 */
return new class extends Migration
{
    /**
     * @return array<string, array{0: string, 1: string}>
     */
    private function permissions(): array
    {
        return [
            'hdental.read.sales' => [ 'Consulter les ventes', 'Permet de consulter les ventes du jour et l\'historique des ventes.' ],
            'hdental.return.sales' => [ 'Enregistrer des retours', 'Permet d\'enregistrer un retour produit sur une vente.' ],
            'hdental.void.sales' => [ 'Annuler des ventes', 'Permet d\'annuler une vente et de réintégrer le stock.' ],
            'hdental.pos.edit-price' => [ 'Modifier le prix au POS', 'Permet de modifier le prix unitaire d\'un article au point de vente.' ],
        ];
    }

    public function up(): void
    {
        Schema::createIfMissing( 'hdental_returns', function ( Blueprint $table ) {
            $table->id();
            $table->string( 'number' )->unique();
            $table->unsignedBigInteger( 'order_id' )->index();
            $table->unsignedBigInteger( 'order_refund_id' )->nullable();
            $table->unsignedBigInteger( 'customer_id' )->nullable()->index();
            $table->unsignedBigInteger( 'author_id' )->nullable();
            $table->string( 'refund_method' )->nullable();
            $table->decimal( 'returned_value', 18, 5 )->default( 0 );
            $table->decimal( 'refunded_amount', 18, 5 )->default( 0 );
            $table->text( 'reason' )->nullable();
            $table->json( 'lines' )->nullable();
            $table->timestamps();
        } );

        Schema::createIfMissing( 'hdental_held_sales', function ( Blueprint $table ) {
            $table->id();
            $table->string( 'label' );
            $table->unsignedBigInteger( 'author_id' )->nullable()->index();
            $table->unsignedBigInteger( 'customer_id' )->nullable();
            $table->string( 'customer_name' )->nullable();
            $table->unsignedInteger( 'items_count' )->default( 0 );
            $table->decimal( 'total', 18, 5 )->default( 0 );
            $table->json( 'payload' );
            $table->timestamps();
        } );

        foreach ( $this->permissions() as $namespace => [ $name, $description ] ) {
            $permission = Permission::firstOrNew( [ 'namespace' => $namespace ] );

            if ( ! $permission->exists && Permission::where( 'name', $name )->exists() ) {
                $name = $name . ' (H Dental)';
            }

            $permission->name = $permission->exists ? $permission->name : $name;
            $permission->namespace = $namespace;
            $permission->description = $description;
            $permission->save();
        }

        foreach ( [ Role::ADMIN, Role::STOREADMIN ] as $roleNamespace ) {
            $role = Role::namespace( $roleNamespace );

            if ( $role instanceof Role ) {
                $role->addPermissions( array_keys( $this->permissions() ) );
            }
        }

        $seller = Role::namespace( Role::STORECASHIER );

        if ( $seller instanceof Role ) {
            $seller->addPermissions( [ 'hdental.read.sales', 'hdental.return.sales' ] );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists( 'hdental_held_sales' );
        Schema::dropIfExists( 'hdental_returns' );

        foreach ( array_keys( $this->permissions() ) as $namespace ) {
            Permission::namespace( $namespace )?->delete();
        }
    }
};
