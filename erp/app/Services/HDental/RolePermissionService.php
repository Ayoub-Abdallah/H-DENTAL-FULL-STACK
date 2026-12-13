<?php

namespace App\Services\HDental;

use App\Exceptions\NotAllowedException;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\UserRoleRelation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Roles and their rights, shown as one grid per role: every area of the platform, with
 * Voir / Créer / Modifier / Supprimer and the specific actions (encaisser, annuler, remise…).
 */
class RolePermissionService
{
    /**
     * Groups of the grid and the label of each resource, in display order.
     *
     * @var array<string, array<string, string>>
     */
    const GROUPS = [
        'Ventes & caisse' => [
            'pos' => 'Caisse (point de vente)',
            'cart' => 'Panier de la caisse',
            'orders' => 'Ventes',
            'sales' => 'Historique des ventes, retours',
            'orders-instalments' => 'Échéanciers de paiement',
            'registers' => 'Caisses enregistreuses',
            'registers-history' => 'Historique des caisses',
            'payments-types' => 'Modes de paiement',
            'coupons' => 'Coupons de réduction',
        ],
        'Documents commerciaux' => [
            'quotes' => 'Devis',
            'delivery-notes' => 'Bons de livraison',
            'invoices' => 'Factures',
            'receivables' => 'Créances clients',
            'virtual-documents' => 'Édition virtuelle (BL et factures sans stock, application rouge)',
        ],
        'Clients' => [
            'customers' => 'Clients',
            'customers-groups' => 'Types de clients',
            'rewards' => 'Programmes de fidélité',
        ],
        'Produits & stock' => [
            'products' => 'Produits',
            'categories' => 'Catégories',
            'brands' => 'Marques',
            'products-units' => 'Unités',
            'products-labels' => 'Étiquettes',
            'products-adjustments' => 'Ajustements de stock',
            'products-history' => 'Mouvements de stock',
            'stock' => 'État du stock, lots, alertes',
            'medias' => 'Médiathèque (photos)',
        ],
        'Achats & fournisseurs' => [
            'providers' => 'Fournisseurs',
            'purchases' => 'Commandes fournisseurs, réceptions',
            'procurements' => 'Approvisionnements (NexoPOS)',
        ],
        'Boutique en ligne & assistant' => [
            'webshop' => 'Boutique en ligne (catalogue, connexion)',
            'web-orders' => 'Commandes web',
            'assistant' => 'Assistant IA, conversations',
        ],
        'Comptabilité & rapports' => [
            'transactions' => 'Dépenses et recettes',
            'transactions-account' => 'Comptes comptables',
            'transactions-history' => 'Journal comptable',
            'taxes' => 'Taxes',
            'reports' => 'Rapports',
            'widgets' => 'Tableau de bord (indicateurs)',
        ],
        'Administration' => [
            'dashboard' => 'Accès au tableau de bord',
            'users' => 'Utilisateurs',
            'roles' => 'Rôles',
            'permissions-access' => 'Droits d\'accès',
            'company' => 'Société & documents',
            'options' => 'Réglages généraux',
            'activity' => 'Historique des opérations',
            'profile' => 'Profil',
            'modules' => 'Modules',
            'core' => 'Mises à jour du système',
        ],
    ];

    const STANDARD = [ 'read' => 'Voir', 'create' => 'Créer', 'update' => 'Modifier', 'delete' => 'Supprimer' ];

    /**
     * French labels of the specific actions, by permission namespace.
     *
     * @var array<string, string>
     */
    const ACTIONS = [
        'nexopos.pos.access' => 'Ouvrir la caisse',
        'nexopos.pos.read-products' => 'Voir les produits en caisse',
        'nexopos.pos.read-own-orders' => 'Voir ses propres ventes',
        'nexopos.pos.read-all-orders' => 'Voir toutes les ventes',
        'nexopos.pos.cart-discount' => 'Remise sur le panier',
        'nexopos.pos.products-discount' => 'Remise sur un produit',
        'nexopos.pos.delete-order-product' => 'Retirer un produit d\'une vente',
        'nexopos.pos.edit-purchase-price' => 'Modifier le prix d\'achat',
        'nexopos.pos.edit-settings' => 'Réglages de la caisse',
        'hdental.pos.edit-price' => 'Modifier le prix de vente',
        'nexopos.cart.products' => 'Ajouter des produits',
        'nexopos.cart.product-delete' => 'Retirer un produit',
        'nexopos.cart.product-discount' => 'Remise sur un produit',
        'nexopos.cart.product-price' => 'Modifier un prix',
        'nexopos.cart.product-wholesale-price' => 'Prix de gros',
        'nexopos.cart.discount' => 'Remise sur le panier',
        'nexopos.cart.coupons' => 'Coupons',
        'nexopos.cart.comments' => 'Commentaires',
        'nexopos.cart.hold' => 'Mettre en attente',
        'nexopos.cart.order-type' => 'Type de commande',
        'nexopos.cart.settings' => 'Réglages',
        'nexopos.cart.taxes' => 'Taxes',
        'nexopos.cart.void' => 'Annuler le panier',
        'nexopos.make-payment.orders' => 'Encaisser',
        'nexopos.refund.orders' => 'Rembourser',
        'nexopos.void.orders' => 'Annuler',
        'hdental.return.sales' => 'Retours produits',
        'hdental.void.sales' => 'Annuler une vente',
        'nexopos.manage-payments-types' => 'Gérer',
        'nexopos.customers.manage-account-history' => 'Compte client (avoirs)',
        'nexopos.import.customers' => 'Importer',
        'nexopos.make.products-adjustments' => 'Ajuster le stock',
        'nexopos.convert.products-units' => 'Convertir les unités',
        'nexopos.upload.medias' => 'Téléverser',
        'nexopos.see.medias' => 'Voir',
        'nexopos.use.registers' => 'Utiliser',
        'hdental.receive.purchases' => 'Réceptionner',
        'hdental.use.virtual-documents' => 'Utiliser',
        'hdental.manage.brands' => 'Gérer',
        'hdental.manage.webshop' => 'Gérer',
        'hdental.manage.web-orders' => 'Gérer',
        'hdental.manage.assistant' => 'Paramétrer',
        'hdental.reply.assistant' => 'Répondre aux clients',
        'hdental.manage.company' => 'Gérer',
        'manage.options' => 'Gérer',
        'manage.modules' => 'Gérer',
        'manage.profile' => 'Gérer',
        'update.core' => 'Mettre à jour',
        'nexopos.reports.sales' => 'Ventes',
        'nexopos.reports.best_sales' => 'Meilleures ventes',
        'nexopos.reports.customers' => 'Clients',
        'nexopos.reports.customers-statement' => 'Relevés clients',
        'nexopos.reports.inventory' => 'Inventaire',
        'nexopos.reports.low-stock' => 'Stock bas',
        'nexopos.reports.payment-types' => 'Modes de paiement',
        'nexopos.reports.products-report' => 'Produits',
        'nexopos.reports.stock-history' => 'Historique du stock',
        'nexopos.reports.transactions' => 'Transactions',
        'nexopos.reports.yearly' => 'Annuel',
        'nexopos.see.best-cashier-widget' => 'Meilleurs vendeurs',
        'nexopos.see.best-customers-widget' => 'Meilleurs clients',
        'nexopos.see.expense-card-widget' => 'Dépenses',
        'nexopos.see.incomplete-sale-card-widget' => 'Ventes incomplètes',
        'nexopos.see.orders-chart-widget' => 'Graphique des ventes',
        'nexopos.see.orders-summary-widget' => 'Résumé des ventes',
        'nexopos.see.profile-widget' => 'Profil',
        'nexopos.see.sale-card-widget' => 'Chiffre d\'affaires',
    ];

    const KNOWN_ACTIONS = [ 'read', 'create', 'update', 'delete', 'manage', 'make', 'make-payment', 'import', 'convert', 'refund', 'void', 'upload', 'use', 'receive', 'return', 'reply' ];

    /**
     * @return array{0: string, 1: string} [resource, action]
     */
    public function parse( string $namespace ): array
    {
        $rest = preg_replace( '/^(nexopos|hdental)\./', '', $namespace );

        if ( $rest === 'manage-payments-types' ) {
            return [ 'payments-types', 'manage' ];
        }

        $parts = explode( '.', $rest, 2 );

        if ( count( $parts ) === 1 ) {
            return [ $rest, 'manage' ];
        }

        [ $first, $second ] = $parts;

        if ( $first === 'see' ) {
            return str_ends_with( $second, '-widget' ) ? [ 'widgets', $second ] : [ $second, 'read' ];
        }

        if ( in_array( $first, self::KNOWN_ACTIONS, true ) ) {
            return [ $second, $first ];
        }

        return [ $first, $second ];
    }

    /**
     * The grid: groups → resources → standard actions and specific actions, with the permission of each cell.
     *
     * @return array<int, array<string, mixed>>
     */
    public function matrix(): array
    {
        $rows = [];

        foreach ( Permission::orderBy( 'namespace' )->get() as $permission ) {
            [ $resource, $action ] = $this->parse( $permission->namespace );
            $rows[ $resource ] ??= [ 'standard' => [], 'others' => [] ];

            if ( isset( self::STANDARD[ $action ] ) ) {
                $rows[ $resource ][ 'standard' ][ $action ] = $permission->namespace;
            } else {
                $rows[ $resource ][ 'others' ][] = [
                    'namespace' => $permission->namespace,
                    'label' => self::ACTIONS[ $permission->namespace ] ?? $this->humanize( $permission->name ?: $action ),
                    'description' => $permission->description,
                ];
            }
        }

        $groups = [];
        $placed = [];

        foreach ( self::GROUPS as $group => $resources ) {
            $items = [];

            foreach ( $resources as $resource => $label ) {
                if ( isset( $rows[ $resource ] ) ) {
                    $items[] = $this->row( $resource, $label, $rows[ $resource ] );
                    $placed[] = $resource;
                }
            }

            if ( $items ) {
                $groups[] = [ 'label' => $group, 'rows' => $items ];
            }
        }

        $others = collect( $rows )->except( $placed )->map( fn( $row, $resource ) => $this->row( $resource, $this->humanize( $resource ), $row ) )->values()->toArray();

        if ( $others ) {
            $groups[] = [ 'label' => 'Autres', 'rows' => $others ];
        }

        return $groups;
    }

    /**
     * @param  array{standard: array<string, string>, others: array<int, array<string, string>>} $row
     * @return array<string, mixed>
     */
    protected function row( string $resource, string $label, array $row ): array
    {
        return [
            'resource' => $resource,
            'label' => $label,
            'standard' => (object) $row[ 'standard' ],
            'others' => $row[ 'others' ],
        ];
    }

    protected function humanize( string $text ): string
    {
        return Str::ucfirst( str_replace( [ '-', '_', '.' ], ' ', $text ) );
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function roles(): Collection
    {
        $counts = UserRoleRelation::query()->selectRaw( 'role_id, COUNT(*) as total' )->groupBy( 'role_id' )->pluck( 'total', 'role_id' );

        return Role::with( 'permissions' )
            ->whereNotIn( 'namespace', [ Role::STORECUSTOMER, Role::USER ] )
            ->orderByRaw( "CASE namespace WHEN 'admin' THEN 0 WHEN 'nexopos.store.administrator' THEN 1 WHEN 'nexopos.store.cashier' THEN 2 ELSE 3 END" )
            ->orderBy( 'name' )
            ->get()
            ->map( fn( Role $role ) => [
                'id' => $role->id,
                'name' => $role->name,
                'namespace' => $role->namespace,
                'description' => $role->description,
                'locked' => (bool) $role->locked,
                'full_access' => $role->namespace === Role::ADMIN,
                'users' => (int) ( $counts[ $role->id ] ?? 0 ),
                'permissions' => $role->permissions->pluck( 'namespace' )->values(),
            ] );
    }

    /**
     * Replaces the rights of a role. The Administrateur role keeps every right (nobody can lock the platform).
     *
     * @param  array<int, string> $namespaces
     * @return array{added: int, removed: int}
     */
    public function sync( Role $role, array $namespaces ): array
    {
        if ( $role->namespace === Role::ADMIN ) {
            throw new NotAllowedException( __( 'Le rôle Administrateur garde tous les droits : créez un autre rôle pour des accès limités.' ) );
        }

        $wanted = Permission::whereIn( 'namespace', array_values( array_unique( $namespaces ) ) )->pluck( 'id' );

        return DB::transaction( function () use ( $role, $wanted ) {
            $current = RolePermission::where( 'role_id', $role->id )->pluck( 'permission_id' );
            $add = $wanted->diff( $current );
            $remove = $current->diff( $wanted );

            RolePermission::where( 'role_id', $role->id )->whereIn( 'permission_id', $remove )->delete();

            foreach ( $add as $permissionId ) {
                $relation = new RolePermission;
                $relation->role_id = $role->id;
                $relation->permission_id = $permissionId;
                $relation->save();
            }

            $this->forgetCachedRights( $role );

            return [ 'added' => $add->count(), 'removed' => $remove->count() ];
        } );
    }

    /**
     * @param array<int, string> $copyFrom namespaces to start with
     */
    public function create( string $name, ?string $description, array $copyFrom = [] ): Role
    {
        $name = trim( $name );

        if ( Role::where( 'name', $name )->exists() ) {
            throw new NotAllowedException( __( 'Un rôle porte déjà ce nom.' ) );
        }

        $base = 'hdental.role.' . ( Str::slug( $name ) ?: 'role' );
        $namespace = $base;
        $suffix = 2;

        while ( Role::where( 'namespace', $namespace )->exists() ) {
            $namespace = $base . '-' . $suffix++;
        }

        $role = new Role;
        $role->name = $name;
        $role->namespace = $namespace;
        $role->description = $description;
        $role->locked = false;
        $role->author_id = Auth::id();
        $role->save();

        if ( $copyFrom ) {
            $this->sync( $role, $copyFrom );
        }

        return $role;
    }

    public function rename( Role $role, string $name, ?string $description ): Role
    {
        $name = trim( $name );

        if ( Role::where( 'name', $name )->where( 'id', '<>', $role->id )->exists() ) {
            throw new NotAllowedException( __( 'Un rôle porte déjà ce nom.' ) );
        }

        $role->name = $name;
        $role->description = $description;
        $role->save();

        return $role;
    }

    public function delete( Role $role ): void
    {
        if ( $role->locked ) {
            throw new NotAllowedException( __( 'Ce rôle fait partie du système : il peut être renommé ou ses droits modifiés, mais pas supprimé.' ) );
        }

        if ( UserRoleRelation::where( 'role_id', $role->id )->exists() ) {
            throw new NotAllowedException( __( 'Des utilisateurs ont encore ce rôle : changez d\'abord leur rôle.' ) );
        }

        DB::transaction( function () use ( $role ) {
            RolePermission::where( 'role_id', $role->id )->delete();
            $role->delete();
        } );
    }

    /**
     * Rights are cached per user for an hour: the users of the role get the new rights right away.
     */
    public function forgetCachedRights( Role $role ): void
    {
        UserRoleRelation::where( 'role_id', $role->id )->pluck( 'user_id' )->each( fn( $userId ) => Cache::forget( 'ns-all-permissions-' . $userId ) );
    }
}
