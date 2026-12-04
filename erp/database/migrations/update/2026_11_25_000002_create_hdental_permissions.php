<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

/**
 * Permissions for the H Dental business modules and the two operational
 * roles requested by the specification: Administrateur and Vendeur.
 */
return new class extends Migration
{
    /**
     * @return array<string, array{0: string, 1: string}>
     */
    private function permissions(): array
    {
        return [
            'hdental.read.quotes' => [ 'Consulter les devis', 'Permet de consulter les devis.' ],
            'hdental.create.quotes' => [ 'Créer des devis', 'Permet de créer des devis.' ],
            'hdental.update.quotes' => [ 'Modifier les devis', 'Permet de modifier et changer le statut des devis.' ],
            'hdental.delete.quotes' => [ 'Supprimer les devis', 'Permet de supprimer des devis.' ],
            'hdental.read.delivery-notes' => [ 'Consulter les bons de livraison', 'Permet de consulter les bons de livraison.' ],
            'hdental.create.delivery-notes' => [ 'Créer des bons de livraison', 'Permet de créer et valider des bons de livraison.' ],
            'hdental.update.delivery-notes' => [ 'Modifier les bons de livraison', 'Permet de modifier ou annuler des bons de livraison.' ],
            'hdental.delete.delivery-notes' => [ 'Supprimer les bons de livraison', 'Permet de supprimer des bons de livraison en brouillon.' ],
            'hdental.read.invoices' => [ 'Consulter les factures', 'Permet de consulter les factures et paiements.' ],
            'hdental.create.invoices' => [ 'Créer des factures', 'Permet d\'émettre des factures.' ],
            'hdental.read.purchases' => [ 'Consulter les achats', 'Permet de consulter les commandes fournisseurs et réceptions.' ],
            'hdental.create.purchases' => [ 'Créer des achats', 'Permet de créer des commandes fournisseurs.' ],
            'hdental.update.purchases' => [ 'Modifier les achats', 'Permet de modifier ou annuler des commandes fournisseurs.' ],
            'hdental.delete.purchases' => [ 'Supprimer les achats', 'Permet de supprimer des commandes fournisseurs en brouillon.' ],
            'hdental.receive.purchases' => [ 'Réceptionner les achats', 'Permet d\'enregistrer les réceptions et d\'entrer le stock.' ],
            'hdental.read.brands' => [ 'Consulter les marques', 'Permet de consulter les marques.' ],
            'hdental.manage.brands' => [ 'Gérer les marques', 'Permet de créer, modifier et supprimer des marques.' ],
            'hdental.read.stock' => [ 'Consulter le stock', 'Permet de consulter l\'état du stock, les lots et les alertes.' ],
            'hdental.manage.company' => [ 'Gérer la société', 'Permet de modifier les informations de la société et des documents.' ],
            'hdental.read.activity' => [ 'Consulter l\'historique', 'Permet de consulter l\'historique des opérations.' ],
            'hdental.read.receivables' => [ 'Consulter les créances', 'Permet de consulter le rapport des créances clients.' ],
        ];
    }

    /**
     * @return array<int, string>
     */
    private function sellerPermissions(): array
    {
        return [
            'hdental.read.quotes',
            'hdental.create.quotes',
            'hdental.update.quotes',
            'hdental.read.delivery-notes',
            'hdental.create.delivery-notes',
            'hdental.read.invoices',
            'hdental.create.invoices',
            'hdental.read.brands',
            'hdental.read.stock',
        ];
    }

    public function up(): void
    {
        foreach ( $this->permissions() as $namespace => [ $name, $description ] ) {
            $permission = Permission::firstOrNew( [ 'namespace' => $namespace ] );

            /**
             * Names are unique as well: keep an existing record untouched
             * when another permission already uses that name.
             */
            if ( ! $permission->exists && Permission::where( 'name', $name )->exists() ) {
                $name = $name . ' (H Dental)';
            }

            $permission->name = $permission->exists ? $permission->name : $name;
            $permission->namespace = $namespace;
            $permission->description = $description;
            $permission->save();
        }

        $all = array_keys( $this->permissions() );

        foreach ( [ Role::ADMIN, Role::STOREADMIN ] as $roleNamespace ) {
            $role = Role::namespace( $roleNamespace );
            if ( $role instanceof Role ) {
                $role->addPermissions( $all );
            }
        }

        $seller = Role::namespace( Role::STORECASHIER );

        if ( $seller instanceof Role ) {
            $seller->addPermissions( $this->sellerPermissions() );

            /**
             * Sellers handle customers, products lookups and payments too.
             */
            $seller->addPermissions( collect( [
                'nexopos.read.customers',
                'nexopos.create.customers',
                'nexopos.update.customers',
                'nexopos.read.products',
                'nexopos.read.orders',
                'nexopos.create.orders',
                'nexopos.make-payment.orders',
                'nexopos.read.providers',
                'read.dashboard',
            ] )->filter( fn( $namespace ) => Permission::namespace( $namespace ) instanceof Permission )->values()->toArray() );
        }

        /**
         * Rename the operational roles as requested: Administrateur & Vendeur.
         */
        $renames = [
            Role::ADMIN => [ 'Administrateur', 'Accès complet à la plateforme H Dental Products.' ],
            Role::STORECASHIER => [ 'Vendeur', 'Ventes au comptoir, devis, bons de livraison, factures et encaissements.' ],
        ];

        foreach ( $renames as $roleNamespace => [ $name, $description ] ) {
            $role = Role::namespace( $roleNamespace );

            if ( $role instanceof Role && ! Role::where( 'name', $name )->where( 'id', '<>', $role->id )->exists() ) {
                $role->name = $name;
                $role->description = $description;
                $role->save();
            }
        }
    }

    public function down(): void
    {
        foreach ( array_keys( $this->permissions() ) as $namespace ) {
            $permission = Permission::namespace( $namespace );

            if ( $permission instanceof Permission ) {
                $permission->delete();
            }
        }
    }
};
