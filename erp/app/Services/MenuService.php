<?php

namespace App\Services;

use App\Classes\AsideMenu;
use App\Classes\Menu;
use App\Models\HDental\ChatConversation;
use App\Models\HDental\WebOrder;
use Illuminate\Support\Facades\Gate;
use Throwable;
use TorMorten\Eventy\Facades\Eventy as Hook;

class MenuService
{
    protected $menus;

    protected $accountMenus = [];

    public function buildMenus()
    {
        /**
         * Virtual edition (red app of the staff): its documents, the products, the stock and the customers.
         */
        if ( \App\Services\HDental\Edition::isVirtual() ) {
            $this->menus = AsideMenu::wrapper(
                AsideMenu::menu(
                    label: __( 'Factures virtuelles' ),
                    icon: 'la-file-invoice-dollar',
                    identifier: 'virtual-invoices',
                    permissions: [ 'hdental.use.virtual-documents' ],
                    href: ns()->url( '/dashboard/virtuel?type=invoice' ),
                    childrens: AsideMenu::childrens(
                        AsideMenu::subMenu( label: __( 'Liste des factures' ), identifier: 'virtual-invoices-list', permissions: [ 'hdental.use.virtual-documents' ], href: ns()->url( '/dashboard/virtuel?type=invoice' ) ),
                        AsideMenu::subMenu( label: __( 'Nouvelle facture' ), identifier: 'virtual-invoices-create', permissions: [ 'hdental.use.virtual-documents' ], href: ns()->url( '/dashboard/virtuel/nouveau?type=invoice' ) ),
                    ),
                ),
                AsideMenu::menu(
                    label: __( 'BL virtuels' ),
                    icon: 'la-truck',
                    identifier: 'virtual-deliveries',
                    permissions: [ 'hdental.use.virtual-documents' ],
                    href: ns()->url( '/dashboard/virtuel?type=delivery' ),
                    childrens: AsideMenu::childrens(
                        AsideMenu::subMenu( label: __( 'Liste des BL' ), identifier: 'virtual-deliveries-list', permissions: [ 'hdental.use.virtual-documents' ], href: ns()->url( '/dashboard/virtuel?type=delivery' ) ),
                        AsideMenu::subMenu( label: __( 'Nouveau BL' ), identifier: 'virtual-deliveries-create', permissions: [ 'hdental.use.virtual-documents' ], href: ns()->url( '/dashboard/virtuel/nouveau?type=delivery' ) ),
                    ),
                ),
                AsideMenu::menu(
                    label: __( 'Produits' ),
                    icon: 'la-cube',
                    identifier: 'virtual-products',
                    permissions: [ 'nexopos.read.products' ],
                    href: ns()->url( '/dashboard/produits' ),
                ),
                AsideMenu::menu(
                    label: __( 'Stock' ),
                    icon: 'la-boxes',
                    identifier: 'virtual-stock',
                    permissions: [ 'hdental.read.stock' ],
                    href: ns()->url( '/dashboard/stock' ),
                ),
                AsideMenu::menu(
                    label: __( 'Clients' ),
                    icon: 'la-user-friends',
                    identifier: 'virtual-customers',
                    permissions: [ 'nexopos.read.customers' ],
                    href: ns()->url( '/dashboard/clients' ),
                ),
            );

            return;
        }

        /**
         * H Dental Products — the sidebar mirrors the 12 modules described in the
         * specification (cahier des charges). Every entry opens the main page of
         * its module; sub-pages are revealed when the module is active.
         */
        $this->menus = AsideMenu::wrapper(
            AsideMenu::menu(
                label: 'Dashboard',
                icon: 'la-home',
                identifier: 'dashboard',
                permissions: [ 'read.dashboard' ],
                href: ns()->url( '/dashboard' ),
            ),
            AsideMenu::menu(
                label: __( 'POS / Vente' ),
                icon: 'la-cash-register',
                identifier: 'pos',
                permissions: [ 'nexopos.pos.access', 'nexopos.create.orders' ],
                href: ns()->url( '/dashboard/point-de-vente' ),
                childrens: AsideMenu::childrens(
                    AsideMenu::subMenu( label: __( 'Point de vente' ), identifier: 'pos-hdental', permissions: [ 'nexopos.create.orders' ], href: ns()->url( '/dashboard/point-de-vente' ) ),
                    AsideMenu::subMenu( label: __( 'Ventes du jour' ), identifier: 'pos-sales', permissions: [ 'hdental.read.sales' ], href: ns()->url( '/dashboard/ventes' ) ),
                    AsideMenu::subMenu( label: __( 'Retours & avoirs' ), identifier: 'pos-returns', permissions: [ 'hdental.read.sales' ], href: ns()->url( '/dashboard/ventes' ) . '?statut=returns' ),
                ),
            ),
            AsideMenu::menu(
                label: __( 'Produits' ),
                icon: 'la-cube',
                identifier: 'products',
                permissions: [ 'nexopos.read.products', 'nexopos.create.products', 'nexopos.read.categories' ],
                href: ns()->url( '/dashboard/products' ),
                childrens: AsideMenu::childrens(
                    AsideMenu::subMenu( label: __( 'Liste des produits' ), identifier: 'products-list', permissions: [ 'nexopos.read.products' ], href: ns()->url( '/dashboard/produits' ) ),
                    AsideMenu::subMenu( label: __( 'Nouveau produit' ), identifier: 'products-create', permissions: [ 'nexopos.create.products' ], href: ns()->url( '/dashboard/produits/nouveau' ) ),
                    AsideMenu::subMenu( label: __( 'Catégories' ), identifier: 'products-categories', permissions: [ 'nexopos.read.categories' ], href: ns()->url( '/dashboard/produits/categories' ) ),
                    AsideMenu::subMenu( label: __( 'Marques' ), identifier: 'products-brands', permissions: [ 'hdental.read.brands' ], href: ns()->url( '/dashboard/produits/marques' ) ),
                    AsideMenu::subMenu( label: __( 'Unités' ), identifier: 'products-units', permissions: [ 'nexopos.read.products-units' ], href: ns()->url( '/dashboard/produits/unites' ) ),
                    AsideMenu::subMenu( label: __( 'Étiquettes code-barres' ), identifier: 'products-labels', permissions: [ 'nexopos.create.products-labels' ], href: ns()->url( '/dashboard/produits/etiquettes' ) ),
                ),
            ),
            AsideMenu::menu(
                label: __( 'Stock' ),
                icon: 'la-box',
                identifier: 'stock',
                permissions: [ 'hdental.read.stock', 'nexopos.make.products-adjustments' ],
                href: ns()->url( '/dashboard/stock' ),
                childrens: AsideMenu::childrens(
                    AsideMenu::subMenu( label: __( 'État du stock' ), identifier: 'stock-overview', permissions: [ 'hdental.read.stock' ], href: ns()->url( '/dashboard/stock' ) ),
                    AsideMenu::subMenu( label: __( 'Mouvements' ), identifier: 'stock-movements', permissions: [ 'hdental.read.stock' ], href: ns()->url( '/dashboard/stock/mouvements' ) ),
                    AsideMenu::subMenu( label: __( 'Entrées / sorties / inventaire' ), identifier: 'stock-adjustment', permissions: [ 'nexopos.make.products-adjustments' ], href: ns()->url( '/dashboard/stock/ajustement' ) ),
                    AsideMenu::subMenu( label: __( 'Lots & péremption' ), identifier: 'stock-lots', permissions: [ 'hdental.read.stock' ], href: ns()->url( '/dashboard/stock/lots' ) ),
                    AsideMenu::subMenu( label: __( 'Alertes stock' ), identifier: 'stock-alerts', permissions: [ 'hdental.read.stock' ], href: ns()->url( '/dashboard/stock/alertes' ) ),
                ),
            ),
            AsideMenu::menu(
                label: __( 'Achats' ),
                icon: 'la-shopping-cart',
                identifier: 'purchases',
                permissions: [ 'hdental.read.purchases' ],
                href: ns()->url( '/dashboard/achats' ),
                childrens: AsideMenu::childrens(
                    AsideMenu::subMenu( label: __( 'Commandes fournisseurs' ), identifier: 'purchases-list', permissions: [ 'hdental.read.purchases' ], href: ns()->url( '/dashboard/achats' ) ),
                    AsideMenu::subMenu( label: __( 'Nouvelle commande' ), identifier: 'purchases-create', permissions: [ 'hdental.create.purchases' ], href: ns()->url( '/dashboard/achats/nouvelle' ) ),
                    AsideMenu::subMenu( label: __( 'Réceptions' ), identifier: 'purchases-receptions', permissions: [ 'hdental.read.purchases' ], href: ns()->url( '/dashboard/achats/receptions' ) ),
                ),
            ),
            AsideMenu::menu(
                label: __( 'Fournisseurs' ),
                icon: 'la-industry',
                identifier: 'providers',
                permissions: [ 'nexopos.read.providers', 'nexopos.create.providers' ],
                href: ns()->url( '/dashboard/providers' ),
                childrens: AsideMenu::childrens(
                    AsideMenu::subMenu( label: __( 'Liste des fournisseurs' ), identifier: 'providers-list', permissions: [ 'nexopos.read.providers' ], href: ns()->url( '/dashboard/fournisseurs' ) ),
                    AsideMenu::subMenu( label: __( 'Nouveau fournisseur' ), identifier: 'providers-create', permissions: [ 'nexopos.create.providers' ], href: ns()->url( '/dashboard/fournisseurs' ) . '?nouveau=1' ),
                ),
            ),
            AsideMenu::menu(
                label: __( 'Devis / Proforma' ),
                icon: 'la-file-alt',
                identifier: 'quotes',
                permissions: [ 'hdental.read.quotes' ],
                href: ns()->url( '/dashboard/devis' ),
                childrens: AsideMenu::childrens(
                    AsideMenu::subMenu( label: __( 'Liste des devis' ), identifier: 'quotes-list', permissions: [ 'hdental.read.quotes' ], href: ns()->url( '/dashboard/devis' ) ),
                    AsideMenu::subMenu( label: __( 'Nouveau devis' ), identifier: 'quotes-create', permissions: [ 'hdental.create.quotes' ], href: ns()->url( '/dashboard/devis/nouveau' ) ),
                ),
            ),
            AsideMenu::menu(
                label: __( 'Bons de Livraison' ),
                icon: 'la-truck',
                identifier: 'delivery-notes',
                permissions: [ 'hdental.read.delivery-notes' ],
                href: ns()->url( '/dashboard/bons-de-livraison' ),
                childrens: AsideMenu::childrens(
                    AsideMenu::subMenu( label: __( 'Liste des BL' ), identifier: 'delivery-notes-list', permissions: [ 'hdental.read.delivery-notes' ], href: ns()->url( '/dashboard/bons-de-livraison' ) ),
                    AsideMenu::subMenu( label: __( 'Nouveau BL' ), identifier: 'delivery-notes-create', permissions: [ 'hdental.create.delivery-notes' ], href: ns()->url( '/dashboard/bons-de-livraison/nouveau' ) ),
                ),
            ),
            AsideMenu::menu(
                label: __( 'Factures' ),
                icon: 'la-file-invoice',
                identifier: 'invoices',
                permissions: [ 'hdental.read.invoices', 'nexopos.read.orders' ],
                href: ns()->url( '/dashboard/factures' ),
                childrens: AsideMenu::childrens(
                    AsideMenu::subMenu( label: __( 'Liste des factures' ), identifier: 'invoices-list', permissions: [ 'hdental.read.invoices' ], href: ns()->url( '/dashboard/factures' ) ),
                    AsideMenu::subMenu( label: __( 'Nouvelle facture' ), identifier: 'invoices-create', permissions: [ 'hdental.create.invoices' ], href: ns()->url( '/dashboard/factures/nouvelle' ) ),
                    AsideMenu::subMenu( label: __( 'Paiements' ), identifier: 'invoices-payments', permissions: [ 'hdental.read.invoices' ], href: ns()->url( '/dashboard/paiements' ) ),
                ),
            ),
            AsideMenu::menu(
                label: __( 'Clients' ),
                icon: 'la-user-friends',
                identifier: 'customers',
                permissions: [ 'nexopos.read.customers', 'nexopos.create.customers' ],
                href: ns()->url( '/dashboard/customers' ),
                childrens: AsideMenu::childrens(
                    AsideMenu::subMenu( label: __( 'Liste des clients' ), identifier: 'customers-list', permissions: [ 'nexopos.read.customers' ], href: ns()->url( '/dashboard/clients' ) ),
                    AsideMenu::subMenu( label: __( 'Nouveau client' ), identifier: 'customers-create', permissions: [ 'nexopos.create.customers' ], href: ns()->url( '/dashboard/clients' ) . '?nouveau=1' ),
                    AsideMenu::subMenu( label: __( 'Types de clients' ), identifier: 'customers-groups', permissions: [ 'nexopos.read.customers-groups' ], href: ns()->url( '/dashboard/customers/groups' ) ),
                ),
            ),
            AsideMenu::menu(
                label: __( 'Boutique en ligne' ),
                icon: 'la-globe',
                identifier: 'webshop',
                permissions: [ 'hdental.read.web-orders', 'hdental.manage.webshop' ],
                href: ns()->url( '/dashboard/boutique/commandes' ),
                counter: $this->safeCount( fn() => WebOrder::where( 'status', WebOrder::STATUS_PENDING )->count() ),
                childrens: AsideMenu::childrens(
                    AsideMenu::subMenu( label: __( 'Commandes web' ), identifier: 'webshop-orders', permissions: [ 'hdental.read.web-orders' ], href: ns()->url( '/dashboard/boutique/commandes' ) ),
                    AsideMenu::subMenu( label: __( 'Catalogue en ligne' ), identifier: 'webshop-products', permissions: [ 'hdental.manage.webshop' ], href: ns()->url( '/dashboard/boutique/produits' ) ),
                    AsideMenu::subMenu( label: __( 'Connexion boutique' ), identifier: 'webshop-settings', permissions: [ 'hdental.manage.webshop' ], href: ns()->url( '/dashboard/boutique/connexion' ) ),
                ),
            ),
            AsideMenu::menu(
                label: __( 'Assistant IA' ),
                icon: 'la-robot',
                identifier: 'assistant',
                permissions: [ 'hdental.read.assistant', 'hdental.manage.assistant' ],
                href: ns()->url( '/dashboard/assistant' ),
                counter: $this->safeCount( fn() => ChatConversation::where( 'needs_attention', true )->where( 'channel', '!=', ChatConversation::CHANNEL_TEST )->count() ),
                childrens: AsideMenu::childrens(
                    AsideMenu::subMenu( label: __( 'Conversations' ), identifier: 'assistant-inbox', permissions: [ 'hdental.read.assistant' ], href: ns()->url( '/dashboard/assistant' ) ),
                    AsideMenu::subMenu( label: __( 'Demandes clients' ), identifier: 'assistant-analytics', permissions: [ 'hdental.read.assistant' ], href: ns()->url( '/dashboard/assistant/statistiques' ) ),
                    AsideMenu::subMenu( label: __( 'Base de connaissances' ), identifier: 'assistant-knowledge', permissions: [ 'hdental.manage.assistant' ], href: ns()->url( '/dashboard/assistant/connaissances' ) ),
                    AsideMenu::subMenu( label: __( 'Réglages & canaux' ), identifier: 'assistant-settings', permissions: [ 'hdental.manage.assistant' ], href: ns()->url( '/dashboard/assistant/reglages' ) ),
                ),
            ),
            AsideMenu::menu(
                label: __( 'Rapports' ),
                icon: 'la-chart-bar',
                identifier: 'reports',
                permissions: [
                    'nexopos.reports.sales',
                    'nexopos.reports.products-report',
                    'nexopos.reports.low-stock',
                    'nexopos.reports.stock-history',
                    'nexopos.reports.payment-types',
                    'hdental.read.receivables',
                ],
                href: ns()->url( '/dashboard/rapports' ),
                childrens: AsideMenu::childrens(
                    AsideMenu::subMenu( label: __( 'Vue d\'ensemble' ), identifier: 'reports-hub', href: ns()->url( '/dashboard/rapports' ) ),
                    AsideMenu::subMenu( label: __( 'Ventes & marges' ), identifier: 'reports-sales', permissions: [ 'nexopos.reports.sales' ], href: ns()->url( '/dashboard/rapports/ventes' ) ),
                    AsideMenu::subMenu( label: __( 'Créances clients' ), identifier: 'reports-receivables', permissions: [ 'hdental.read.receivables' ], href: ns()->url( '/dashboard/rapports/creances' ) ),
                    AsideMenu::subMenu( label: __( 'Mouvements de stock' ), identifier: 'reports-stock', permissions: [ 'hdental.read.stock' ], href: ns()->url( '/dashboard/stock/mouvements' ) ),
                ),
            ),
            AsideMenu::menu(
                label: __( 'Paramètres' ),
                icon: 'la-cog',
                identifier: 'settings',
                permissions: [ 'manage.options', 'read.users', 'read.roles', 'hdental.manage.company' ],
                href: ns()->url( '/dashboard/parametres' ),
                childrens: AsideMenu::childrens(
                    AsideMenu::subMenu( label: __( 'Vue d\'ensemble' ), identifier: 'settings-hub', href: ns()->url( '/dashboard/parametres' ) ),
                    AsideMenu::subMenu( label: __( 'Société & documents' ), identifier: 'settings-company', permissions: [ 'hdental.manage.company' ], href: ns()->url( '/dashboard/parametres/societe' ) ),
                    AsideMenu::subMenu( label: __( 'Utilisateurs' ), identifier: 'settings-users', permissions: [ 'read.users' ], href: ns()->url( '/dashboard/parametres/utilisateurs' ) ),
                    AsideMenu::subMenu( label: __( 'Rôles & permissions' ), identifier: 'settings-roles', permissions: [ 'read.roles' ], href: ns()->url( '/dashboard/parametres/roles' ) ),
                    AsideMenu::subMenu( label: __( 'Connexion & réseau' ), identifier: 'settings-access', permissions: [ 'manage.options' ], href: ns()->url( '/dashboard/parametres/acces' ) ),
                    AsideMenu::subMenu( label: __( 'Modes de paiement' ), identifier: 'settings-payments', permissions: [ 'nexopos.manage-payments-types' ], href: ns()->url( '/dashboard/orders/payments-types' ) ),
                    AsideMenu::subMenu( label: __( 'Historique des opérations' ), identifier: 'settings-activity', permissions: [ 'hdental.read.activity' ], href: ns()->url( '/dashboard/parametres/historique' ) ),
                    AsideMenu::subMenu( label: __( 'Import Excel' ), identifier: 'settings-import', permissions: [ 'nexopos.create.products', 'nexopos.create.customers', 'nexopos.create.providers', 'nexopos.create.categories' ], href: ns()->url( '/dashboard/parametres/import' ) ),
                    AsideMenu::subMenu( label: __( 'Réinitialisation' ), identifier: 'settings-reset', permissions: [ 'manage.options' ], href: ns()->url( '/dashboard/parametres/reinitialisation' ) ),
                    AsideMenu::subMenu( label: __( 'Réglages avancés' ), identifier: 'settings-general', permissions: [ 'manage.options' ], href: ns()->url( '/dashboard/settings/general' ) ),
                ),
            ),
        );
    }

    /**
     * returns the list of available menus
     *
     * @return array of menus
     */
    public function getMenus()
    {
        $this->buildMenus();
        $this->menus = Hook::filter( 'ns-dashboard-menus', $this->menus );
        $this->toggleActive();

        return collect( $this->menus )->filter( function ( $menu ) {
            return ( ! isset( $menu[ 'permissions' ] ) || Gate::any( $menu[ 'permissions' ] ) ) && ( ! isset( $menu[ 'show' ] ) || $menu[ 'show' ] === true );
        } )->map( function ( $menu ) {
            $menu[ 'childrens' ] = collect( $menu[ 'childrens' ] ?? [] )->filter( function ( $submenu ) {
                return ! isset( $submenu[ 'permissions' ] ) || Gate::any( $submenu[ 'permissions' ] );
            } )->toArray();

            return $menu;
        } );
    }

    /**
     * Will make sure active menu
     * is toggled
     *
     * @return void
     */
    public function toggleActive()
    {
        $current = rtrim( url()->current(), '/' );
        $full = rtrim( urldecode( url()->full() ), '/' );
        $dashboardUrl = rtrim( ns()->url( '/dashboard' ), '/' );
        $exactMatch = false;

        /**
         * Entries carrying a query string (e.g. ?statut=returns) win when the
         * full URL matches; otherwise the path is compared.
         */
        $fullMatch = collect( $this->menus )->contains( function ( $menu ) use ( $full ) {
            return collect( $menu[ 'childrens' ] ?? [] )->contains( fn( $submenu ) => str_contains( $submenu[ 'href' ] ?? '', '?' ) && rtrim( $submenu[ 'href' ], '/' ) === $full );
        } );

        foreach ( $this->menus as $identifier => &$menu ) {
            if ( isset( $menu[ 'href' ] ) && rtrim( $menu[ 'href' ], '/' ) === $current ) {
                $menu[ 'toggled' ] = true;
                $exactMatch = true;
            }

            if ( isset( $menu[ 'childrens' ] ) ) {
                foreach ( $menu[ 'childrens' ] as $subidentifier => &$submenu ) {
                    $href = rtrim( $submenu[ 'href' ], '/' );
                    $matches = $fullMatch
                        ? str_contains( $href, '?' ) && $href === $full
                        : ! str_contains( $href, '?' ) && $href === $current;

                    if ( $matches ) {
                        $menu[ 'toggled' ] = true;
                        $submenu[ 'active' ] = true;
                        $exactMatch = true;
                    }
                }
            }
        }

        unset( $menu, $submenu );

        if ( $exactMatch ) {
            return;
        }

        /**
         * Keep a module highlighted while browsing one of its detail
         * pages (e.g. /dashboard/devis/12). The longest matching prefix wins.
         */
        $bestIdentifier = null;
        $bestLength = 0;

        foreach ( $this->menus as $identifier => $menu ) {
            $candidates = collect( [ $menu[ 'href' ] ?? '' ] )
                ->merge( collect( $menu[ 'childrens' ] ?? [] )->pluck( 'href' ) )
                ->filter()
                ->map( fn( $href ) => rtrim( $href, '/' ) )
                ->filter( fn( $href ) => $href !== $dashboardUrl );

            foreach ( $candidates as $href ) {
                if ( str_starts_with( $current, $href . '/' ) && strlen( $href ) > $bestLength ) {
                    $bestLength = strlen( $href );
                    $bestIdentifier = $identifier;
                }
            }
        }

        if ( $bestIdentifier !== null ) {
            $this->menus[ $bestIdentifier ][ 'toggled' ] = true;
        }
    }

    /**
     * Adds an account menu
     *
     * @param string $identifier
     * @param string $label
     * @param string $icon
     * @param string $href
     */
    public function setAccountMenu( $identifier, $label, $icon, $href )
    {
        $this->accountMenus[ $identifier ] = AsideMenu::menu(
            label: $label,
            icon: $icon,
            identifier: $identifier,
            href: $href,
        );
    }

    /**
     * Returns the account menus
     */
    public function getAccountMenus(): array
    {
        $this->accountMenus = Hook::filter( 'ns-account-menus', Menu::wrapper(
            Menu::item(
                label: __( 'Profile' ),
                identifier: 'profile',
                icon: 'la-user-tie',
                href: ns()->route( 'ns.dashboard.users.profile' ),
                permissions: [ 'manage.profile' ],
            ),
            Menu::item(
                label: __( 'Logout' ),
                identifier: 'logout',
                icon: 'la-sign-out-alt',
                href: ns()->route( 'ns.logout' ),
            ),
        ) );

        return collect( $this->accountMenus )->filter( function ( $menu ) {
            return ( ! isset( $menu[ 'permissions' ] ) || Gate::any( $menu[ 'permissions' ] ) ) && ( ! isset( $menu[ 'show' ] ) || $menu[ 'show' ] === true );
        } )->toArray();
    }

    /**
     * Remove an account menu by its identifier
     *
     * @param string $identifier
     */
    public function removeAccountMenu( $identifier )
    {
        if ( isset( $this->accountMenus[ $identifier ] ) ) {
            unset( $this->accountMenus[ $identifier ] );
        }
    }

    /**
     * Sidebar counters must never break the dashboard (e.g. during an update).
     */
    protected function safeCount( callable $count ): int
    {
        try {
            return (int) $count();
        } catch ( Throwable ) {
            return 0;
        }
    }
}
