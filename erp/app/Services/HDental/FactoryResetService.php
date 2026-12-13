<?php

namespace App\Services\HDental;

use App\Exceptions\NotAllowedException;
use App\Models\Role;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Réinitialisation : efface les éléments choisis en une fois (au lieu de les supprimer un par un).
 *
 * Always kept: staff accounts and roles, settings (company, documents, numbering prefixes, shop link and
 * API keys, Gemini, WhatsApp), units, payment methods, taxes, customer groups, the walk-in customer.
 *
 * Elements that others depend on pull them in (deleting products also deletes the sales, purchases and stock
 * that point to them), so nothing is left pointing to a deleted row. Before deleting, the rows are saved as
 * SQL in storage/app/hdental/backups.
 */
class FactoryResetService
{
    public function __construct(
        protected ActivityLogger $logger,
    ) {
        // ...
    }

    /**
     * key => label, description, tables, groups it needs.
     *
     * @return array<string, array{label: string, description: string, tables: array<int, string>, requires: array<int, string>}>
     */
    public function groups(): array
    {
        return [
            'sales' => [
                'label' => 'Ventes et documents',
                'description' => 'Ventes caisse, factures, devis / proforma, bons de livraison, paiements, reçus, retours et avoirs, paniers en attente, historique des caisses. Les soldes des clients reviennent à zéro.',
                'tables' => [
                    'nexopos_orders', 'nexopos_orders_products', 'nexopos_orders_payments', 'nexopos_orders_taxes', 'nexopos_orders_refunds',
                    'nexopos_orders_products_refunds', 'nexopos_orders_instalments', 'nexopos_orders_addresses', 'nexopos_orders_coupons',
                    'nexopos_orders_metas', 'nexopos_orders_storage', 'nexopos_orders_count', 'nexopos_customers_account_history',
                    'nexopos_registers_history', 'nexopos_dashboard_days', 'nexopos_dashboard_weeks', 'nexopos_dashboard_months',
                    'hdental_invoices', 'hdental_quotes', 'hdental_quote_items', 'hdental_delivery_notes', 'hdental_delivery_note_items',
                    'hdental_payment_details', 'hdental_returns', 'hdental_document_revisions', 'hdental_held_sales',
                ],
                'requires' => [ 'accounting' ],
            ],
            'purchases' => [
                'label' => 'Achats',
                'description' => 'Commandes fournisseurs, réceptions et approvisionnements.',
                'tables' => [ 'hdental_purchase_orders', 'hdental_purchase_order_items', 'hdental_receptions', 'hdental_reception_items', 'nexopos_procurements', 'nexopos_procurements_products' ],
                'requires' => [],
            ],
            'stock' => [
                'label' => 'Stock',
                'description' => 'Toutes les quantités en stock reviennent à zéro, l\'historique des mouvements et les ajustements sont effacés. Les produits restent.',
                'tables' => [ 'nexopos_products_histories', 'nexopos_products_histories_combined', 'nexopos_products_adjustments', 'nexopos_products_adjustment_items' ],
                'requires' => [],
            ],
            'products' => [
                'label' => 'Produits, catégories et marques',
                'description' => 'Le catalogue complet (avec prix, unités, photos de fiche, liens boutique). Efface aussi les ventes, achats et le stock qui les utilisent.',
                'tables' => [
                    'nexopos_products', 'nexopos_products_unit_quantities', 'nexopos_products_galleries', 'nexopos_products_metas',
                    'nexopos_products_subitems', 'nexopos_products_taxes', 'nexopos_products_categories', 'hdental_brands', 'hdental_web_listings',
                ],
                'requires' => [ 'sales', 'purchases', 'stock', 'virtual' ],
            ],
            'customers' => [
                'label' => 'Clients',
                'description' => 'Tous les clients et leurs fiches (sauf le client comptoir). Efface aussi les ventes, les commandes web et les documents virtuels qui les utilisent.',
                'tables' => [ 'hdental_customer_profiles', 'nexopos_customers_addresses', 'nexopos_customers_coupons', 'nexopos_customers_rewards' ],
                'requires' => [ 'sales', 'web', 'virtual' ],
            ],
            'providers' => [
                'label' => 'Fournisseurs',
                'description' => 'Tous les fournisseurs. Efface aussi les achats.',
                'tables' => [ 'nexopos_providers' ],
                'requires' => [ 'purchases' ],
            ],
            'web' => [
                'label' => 'Commandes de la boutique en ligne',
                'description' => 'Les commandes web reçues dans le POS (pas celles du site).',
                'tables' => [ 'hdental_web_orders' ],
                'requires' => [],
            ],
            'assistant' => [
                'label' => 'Conversations de l\'assistant',
                'description' => 'Messages et demandes de la boîte de réception (site et WhatsApp) dans le POS.',
                'tables' => [ 'hdental_chat_conversations', 'hdental_chat_messages', 'hdental_chat_demands' ],
                'requires' => [],
            ],
            'knowledge' => [
                'label' => 'Base de connaissances de l\'assistant',
                'description' => 'Les articles que l\'assistant utilise pour répondre.',
                'tables' => [ 'hdental_kb_articles' ],
                'requires' => [],
            ],
            'accounting' => [
                'label' => 'Comptabilité',
                'description' => 'Écritures comptables, dépenses et recettes, soldes des comptes. Le plan comptable reste.',
                'tables' => [ 'nexopos_transactions', 'nexopos_transactions_histories', 'nexopos_accounting_journals', 'nexopos_transactions_balance_days', 'nexopos_transactions_balance_months' ],
                'requires' => [],
            ],
            'virtual' => [
                'label' => 'Documents virtuels',
                'description' => 'BL et factures de l\'édition virtuelle (application rouge).',
                'tables' => [ 'hdental_virtual_documents', 'hdental_virtual_document_items' ],
                'requires' => [],
            ],
            'activity' => [
                'label' => 'Historique des opérations',
                'description' => 'Journal « qui a fait quoi » et notifications.',
                'tables' => [ 'hdental_activity_logs', 'nexopos_notifications' ],
                'requires' => [],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function overview(): array
    {
        $counts = [
            'sales' => $this->count( 'nexopos_orders' ),
            'purchases' => $this->count( 'hdental_purchase_orders' ) + $this->count( 'nexopos_procurements' ),
            'stock' => (int) DB::table( 'nexopos_products_unit_quantities' )->where( 'quantity', '>', 0 )->count(),
            'products' => $this->count( 'nexopos_products' ),
            'customers' => $this->customerIds()->count(),
            'providers' => $this->count( 'nexopos_providers' ),
            'web' => $this->count( 'hdental_web_orders' ),
            'assistant' => $this->count( 'hdental_chat_conversations' ),
            'knowledge' => $this->count( 'hdental_kb_articles' ),
            'accounting' => $this->count( 'nexopos_transactions_histories' ),
            'virtual' => $this->count( 'hdental_virtual_documents' ),
            'activity' => $this->count( 'hdental_activity_logs' ),
        ];

        return [
            'groups' => collect( $this->groups() )->map( fn( $group, $key ) => [
                'key' => $key,
                'label' => $group[ 'label' ],
                'description' => $group[ 'description' ],
                'requires' => $group[ 'requires' ],
                'count' => $counts[ $key ] ?? 0,
            ] )->values(),
            'kept' => [
                'Comptes du personnel, rôles et mots de passe',
                'Réglages : société, documents, TVA, numérotation, sessions',
                'Lien avec la boutique en ligne et clés API (boutique, Gemini, WhatsApp)',
                'Unités, modes de paiement, taxes, groupes de clients',
                'Le client comptoir',
            ],
        ];
    }

    /**
     * Groups chosen plus the ones they need.
     *
     * @param  array<int, string> $groups
     * @return array<int, string>
     */
    public function resolve( array $groups ): array
    {
        $all = $this->groups();
        $selected = collect( $groups )->filter( fn( $key ) => isset( $all[ $key ] ) )->values()->all();

        do {
            $before = count( $selected );

            foreach ( $selected as $key ) {
                foreach ( $all[ $key ][ 'requires' ] as $required ) {
                    if ( ! in_array( $required, $selected, true ) ) {
                        $selected[] = $required;
                    }
                }
            }
        } while ( count( $selected ) !== $before );

        return array_values( array_intersect( array_keys( $all ), $selected ) );
    }

    /**
     * @param  array<int, string> $groups
     * @return array<string, mixed>
     */
    public function run( array $groups, bool $resetNumbering = false ): array
    {
        $groups = $this->resolve( $groups );

        if ( empty( $groups ) ) {
            throw new NotAllowedException( __( 'Choisissez au moins un élément à effacer.' ) );
        }

        if ( $resetNumbering && ! in_array( 'sales', $groups, true ) ) {
            throw new NotAllowedException( __( 'La numérotation ne peut repartir à 1 que si les ventes et documents sont effacés (sinon deux documents auraient le même numéro).' ) );
        }

        $backup = $this->backup( $groups );
        $deleted = [];

        DB::transaction( function () use ( $groups, $resetNumbering, &$deleted ) {
            $all = $this->groups();

            foreach ( $groups as $key ) {
                if ( $key === 'customers' ) {
                    $deleted[ 'customers' ] = $this->deleteCustomers();
                }

                foreach ( $all[ $key ][ 'tables' ] as $table ) {
                    if ( Schema::hasTable( $table ) ) {
                        $deleted[ $table ] = DB::table( $table )->delete();
                    }
                }

                if ( $key === 'stock' ) {
                    DB::table( 'nexopos_products_unit_quantities' )->update( [ 'quantity' => 0 ] );
                }
            }

            if ( in_array( 'sales', $groups, true ) ) {
                DB::table( 'nexopos_users' )->update( [
                    'owed_amount' => 0,
                    'account_amount' => 0,
                    'purchases_amount' => 0,
                    'total_sales' => 0,
                    'total_sales_count' => 0,
                ] );
            }

            if ( $resetNumbering ) {
                $types = [ 'quote', 'delivery', 'invoice', 'receipt', 'return' ];

                if ( in_array( 'purchases', $groups, true ) ) {
                    array_push( $types, 'purchase', 'reception' );
                }

                if ( in_array( 'virtual', $groups, true ) ) {
                    array_push( $types, 'virtual_invoice', 'virtual_delivery' );
                }

                DB::table( 'hdental_sequences' )->whereIn( 'type', $types )->delete();
            } elseif ( in_array( 'virtual', $groups, true ) ) {
                // Virtual numbers never appear on real documents: they may start again.
                DB::table( 'hdental_sequences' )->whereIn( 'type', [ 'virtual_invoice', 'virtual_delivery' ] )->delete();
            }
        } );

        $labels = collect( $groups )->map( fn( $key ) => $this->groups()[ $key ][ 'label' ] )->implode( ', ' );
        $this->logger->log( 'reset', 'settings', sprintf( __( 'Réinitialisation : %s%s (sauvegarde %s)' ), $labels, $resetNumbering ? __( ', numérotation remise à 1' ) : '', basename( $backup ) ) );

        return [
            'groups' => $groups,
            'deleted' => $deleted,
            'backup' => $backup,
            'numbering_reset' => $resetNumbering,
        ];
    }

    /**
     * Customers: accounts with the customer role only (never staff), except the walk-in customer.
     */
    protected function customerIds()
    {
        $customerRole = Role::namespace( Role::STORECUSTOMER );

        if ( ! $customerRole ) {
            return collect();
        }

        $walkIn = (int) ns()->option->get( 'ns_customers_default' );
        $withCustomerRole = DB::table( 'nexopos_users_roles_relations' )->where( 'role_id', $customerRole->id )->pluck( 'user_id' );
        $withOtherRole = DB::table( 'nexopos_users_roles_relations' )->where( 'role_id', '<>', $customerRole->id )->pluck( 'user_id' );

        return $withCustomerRole->diff( $withOtherRole )->reject( fn( $id ) => (int) $id === $walkIn || (int) $id === (int) Auth::id() )->values();
    }

    protected function deleteCustomers(): int
    {
        $ids = $this->customerIds();

        foreach ( $ids->chunk( 500 ) as $chunk ) {
            DB::table( 'nexopos_users_roles_relations' )->whereIn( 'user_id', $chunk )->delete();

            foreach ( [ 'nexopos_users_attributes', 'nexopos_users_widgets' ] as $table ) {
                if ( Schema::hasTable( $table ) && Schema::hasColumn( $table, 'user_id' ) ) {
                    DB::table( $table )->whereIn( 'user_id', $chunk )->delete();
                }
            }

            DB::table( 'nexopos_users' )->whereIn( 'id', $chunk )->delete();
        }

        return $ids->count();
    }

    protected function count( string $table ): int
    {
        return Schema::hasTable( $table ) ? (int) DB::table( $table )->count() : 0;
    }

    /**
     * SQL copy of every row about to be deleted (and of the users and quantities that change).
     *
     * @param array<int, string> $groups
     */
    protected function backup( array $groups ): string
    {
        $dir = storage_path( 'app' . DIRECTORY_SEPARATOR . 'hdental' . DIRECTORY_SEPARATOR . 'backups' );

        if ( ! is_dir( $dir ) ) {
            mkdir( $dir, 0775, true );
        }

        $file = $dir . DIRECTORY_SEPARATOR . 'avant-reinitialisation-' . now()->format( 'Ymd-His' ) . '.sql';
        $handle = fopen( $file, 'w' );
        fwrite( $handle, '-- H Dental POS : sauvegarde avant réinitialisation (' . now()->toDateTimeString() . ")\n-- Groupes : " . implode( ', ', $groups ) . "\nSET FOREIGN_KEY_CHECKS=0;\n" );

        $tables = collect( $groups )->flatMap( fn( $key ) => $this->groups()[ $key ][ 'tables' ] )
            ->merge( [ 'nexopos_users', 'nexopos_users_roles_relations', 'nexopos_products_unit_quantities', 'hdental_sequences' ] )
            ->unique()
            ->filter( fn( $table ) => Schema::hasTable( $table ) );

        $pdo = DB::connection()->getPdo();

        foreach ( $tables as $table ) {
            fwrite( $handle, "\n-- {$table}\nDELETE FROM `{$table}`;\n" );

            DB::table( $table )->orderBy( DB::raw( '1' ) )->chunk( 500, function ( $rows ) use ( $handle, $table, $pdo ) {
                foreach ( $rows as $row ) {
                    $row = (array) $row;
                    $columns = implode( ', ', array_map( fn( $column ) => '`' . $column . '`', array_keys( $row ) ) );
                    $values = implode( ', ', array_map( fn( $value ) => $value === null ? 'NULL' : $pdo->quote( (string) $value ), $row ) );
                    fwrite( $handle, "INSERT INTO `{$table}` ({$columns}) VALUES ({$values});\n" );
                }
            } );
        }

        fwrite( $handle, "\nSET FOREIGN_KEY_CHECKS=1;\n" );
        fclose( $handle );

        return $file;
    }
}
