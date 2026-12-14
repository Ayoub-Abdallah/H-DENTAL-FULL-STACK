<?php

namespace App\Http\Controllers\Dashboard\HDental;

use App\Http\Controllers\DashboardController;
use App\Models\Customer;
use App\Models\HDental\DeliveryNote;
use App\Models\HDental\PurchaseOrder;
use App\Models\HDental\Quote;
use App\Models\Order;
use App\Models\PaymentType;
use App\Models\Product;
use App\Models\Provider;
use App\Models\User;
use App\Services\HDental\SalesService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;

/**
 * Renders the H Dental business pages. Each page is a Vue component mounted
 * inside the dashboard content and fed by the /api/hdental endpoints.
 */
class PagesController extends DashboardController
{
    /**
     * @param array<string, mixed> $props
     */
    protected function page( string $component, string $title, string $description = '', array $props = [], string $shell = 'default' )
    {
        return View::make( 'pages.dashboard.hdental.page', [
            'title' => $title,
            'description' => $description,
            'component' => $component,
            'props' => $props,
            'shell' => $shell,
        ] );
    }

    public function pos( Request $request )
    {
        return $this->page( 'hd-pos', __( 'Point de vente' ), '', [
            'reorder' => $request->query( 'reprendre' ) ? (int) $request->query( 'reprendre' ) : null,
        ], 'pos' );
    }

    public function sales( Request $request )
    {
        return $this->page( 'hd-sales', __( 'Ventes' ), '', [
            'sale' => $request->query( 'vente' ) ? (int) $request->query( 'vente' ) : null,
            'from' => $request->query( 'du' ),
            'to' => $request->query( 'au' ),
            'status' => $request->query( 'statut' ),
            'can_read_all' => app( SalesService::class )->canReadAll(),
            'payment_types' => PaymentType::active()->orderBy( 'priority' )->get( [ 'identifier', 'label' ] ),
            'walk_in_id' => (int) ns()->option->get( 'ns_customers_default' ),
            'can' => [
                'pos' => Gate::allows( 'nexopos.create.orders' ),
                'void' => Gate::allows( 'hdental.void.sales' ),
                'return' => Gate::allows( 'hdental.return.sales' ),
            ],
            'sellers' => app( SalesService::class )->canReadAll()
                ? User::whereIn( 'id', Order::select( 'author_id' )->distinct() )->get()->map( fn( User $user ) => [ 'id' => $user->id, 'name' => trim( ( $user->first_name ?? '' ) . ' ' . ( $user->last_name ?? '' ) ) ?: $user->username ] )->values()
                : [],
        ] );
    }

    public function products()
    {
        return $this->page( 'hd-products', __( 'Produits' ) );
    }

    public function createProduct( Request $request )
    {
        return $this->page( 'hd-product-editor', __( 'Nouveau produit' ), '', [
            'prefillName' => Str::limit( trim( (string) $request->query( 'nom', '' ) ), 120, '' ),
        ] );
    }

    public function editProduct( Product $product )
    {
        return $this->page( 'hd-product-editor', sprintf( __( 'Modifier %s' ), $product->name ), '', [ 'id' => $product->id ] );
    }

    public function salesReport( Request $request )
    {
        return $this->page( 'hd-sales-report', __( 'Ventes & marges' ), '', [
            'from' => $request->query( 'du' ),
            'to' => $request->query( 'au' ),
        ] );
    }

    public function staff()
    {
        return $this->page( 'hd-staff', __( 'Utilisateurs' ) );
    }

    public function access()
    {
        return $this->page( 'hd-access-settings', __( 'Connexion & réseau' ) );
    }

    public function roles()
    {
        return $this->page( 'hd-roles', __( 'Rôles & permissions' ) );
    }

    public function units()
    {
        return $this->page( 'hd-units', __( 'Unités' ) );
    }

    public function stockMovements( Request $request, ?int $product = null )
    {
        $productId = $product ?: ( $request->query( 'produit' ) ? (int) $request->query( 'produit' ) : null );

        return $this->page( 'hd-stock-movements', __( 'Mouvements de stock' ), '', [
            'product_id' => $productId,
            'product_name' => $productId ? Product::find( $productId )?->name : null,
        ] );
    }

    public function stockAdjustment( Request $request )
    {
        return $this->page( 'hd-stock-adjustment', __( 'Entrées / sorties de stock' ), '', [
            'type' => $request->query( 'type', 'in' ),
        ] );
    }

    public function categories()
    {
        return $this->page( 'hd-categories', __( 'Catégories' ) );
    }

    public function labels( Request $request )
    {
        return $this->page( 'hd-labels', __( 'Étiquettes code-barres' ), '', [
            'product_ids' => collect( explode( ',', (string) $request->query( 'produits', '' ) ) )->filter( fn( $id ) => is_numeric( $id ) )->map( fn( $id ) => (int) $id )->values(),
            'store_name' => ns()->option->get( 'ns_store_name', 'H Dental Products' ),
        ] );
    }

    public function customers( Request $request )
    {
        return $this->page( 'hd-customers', __( 'Clients' ), '', [ 'create' => (bool) $request->query( 'nouveau' ) ] );
    }

    public function providers( Request $request )
    {
        return $this->page( 'hd-providers', __( 'Fournisseurs' ), '', [ 'create' => (bool) $request->query( 'nouveau' ) ] );
    }

    public function showProvider( Provider $provider )
    {
        return $this->page( 'hd-provider-details', trim( $provider->first_name . ' ' . $provider->last_name ), '', [ 'id' => $provider->id ] );
    }

    public function brands()
    {
        return $this->page( 'hd-brands', __( 'Marques' ) );
    }

    public function quotes()
    {
        return $this->page( 'hd-quotes-list', __( 'Devis / Proforma' ) );
    }

    public function createQuote( Request $request )
    {
        return $this->page( 'hd-document-editor', __( 'Nouveau devis' ), '', [
            'mode' => 'quote',
            'customer_id' => $request->query( 'customer_id' ),
        ] );
    }

    public function editQuote( Quote $quote )
    {
        return $this->page( 'hd-document-editor', sprintf( __( 'Modifier le devis %s' ), $quote->code ), '', [
            'mode' => 'quote',
            'id' => $quote->id,
        ] );
    }

    public function showQuote( Quote $quote )
    {
        return $this->page( 'hd-quote-details', sprintf( __( 'Devis %s' ), $quote->code ), '', [ 'id' => $quote->id ] );
    }

    public function deliveryNotes()
    {
        return $this->page( 'hd-delivery-notes-list', __( 'Bons de livraison' ) );
    }

    public function createDeliveryNote( Request $request )
    {
        return $this->page( 'hd-document-editor', __( 'Nouveau bon de livraison' ), '', [
            'mode' => 'delivery',
            'quote_id' => $request->query( 'quote_id' ),
            'order_id' => $request->query( 'order_id' ),
            'customer_id' => $request->query( 'customer_id' ),
        ] );
    }

    public function editDeliveryNote( DeliveryNote $deliveryNote )
    {
        return $this->page( 'hd-document-editor', sprintf( __( 'Modifier le BL %s' ), $deliveryNote->code ), '', [
            'mode' => 'delivery',
            'id' => $deliveryNote->id,
        ] );
    }

    public function showDeliveryNote( DeliveryNote $deliveryNote )
    {
        return $this->page( 'hd-delivery-note-details', sprintf( __( 'Bon de livraison %s' ), $deliveryNote->code ), '', [ 'id' => $deliveryNote->id ] );
    }

    public function invoices()
    {
        return $this->page( 'hd-invoices-list', __( 'Factures' ) );
    }

    public function createInvoice( Request $request )
    {
        return $this->page( 'hd-document-editor', __( 'Nouvelle facture' ), '', [
            'mode' => 'invoice',
            'customer_id' => $request->query( 'customer_id' ),
            'quote_id' => $request->query( 'quote_id' ),
            'delivery_note_ids' => array_filter( explode( ',', (string) $request->query( 'delivery_note_ids', '' ) ) ),
        ] );
    }

    public function editInvoice( Order $order )
    {
        return $this->page( 'hd-document-editor', sprintf( __( 'Modifier la facture %s' ), \App\Models\HDental\Invoice::where( 'order_id', $order->id )->value( 'number' ) ?? $order->code ), '', [
            'mode' => 'invoice',
            'id' => $order->id,
        ] );
    }

    public function showInvoice( Order $order )
    {
        return $this->page( 'hd-invoice-details', __( 'Facture' ), '', [ 'id' => $order->id ] );
    }

    public function payments()
    {
        return $this->page( 'hd-payments-list', __( 'Paiements' ) );
    }

    public function purchases()
    {
        return $this->page( 'hd-purchases-list', __( 'Achats & import' ) );
    }

    public function createPurchase( Request $request )
    {
        return $this->page( 'hd-purchase-editor', __( 'Nouvelle commande fournisseur' ), '', [
            'provider_id' => $request->query( 'provider_id' ) ? (int) $request->query( 'provider_id' ) : null,
        ] );
    }

    public function editPurchase( PurchaseOrder $purchaseOrder )
    {
        return $this->page( 'hd-purchase-editor', sprintf( __( 'Modifier la commande %s' ), $purchaseOrder->code ), '', [ 'id' => $purchaseOrder->id ] );
    }

    public function showPurchase( PurchaseOrder $purchaseOrder )
    {
        return $this->page( 'hd-purchase-details', sprintf( __( 'Commande %s' ), $purchaseOrder->code ), '', [ 'id' => $purchaseOrder->id ] );
    }

    public function receptions()
    {
        return $this->page( 'hd-receptions-list', __( 'Réceptions' ) );
    }

    public function stock()
    {
        return $this->page( 'hd-stock-overview', __( 'Stock' ), '', [ 'tab' => 'overview' ] );
    }

    public function lots()
    {
        return $this->page( 'hd-stock-overview', __( 'Lots & péremption' ), '', [ 'tab' => 'lots' ] );
    }

    public function stockAlerts()
    {
        return $this->page( 'hd-stock-overview', __( 'Alertes stock' ), '', [ 'tab' => 'alerts' ] );
    }

    public function customer( Customer $customer )
    {
        return $this->page( 'hd-customer-profile', __( 'Fiche client' ), '', [ 'id' => $customer->id ] );
    }

    public function reports()
    {
        return $this->page( 'hd-reports-hub', __( 'Rapports' ) );
    }

    public function receivables()
    {
        return $this->page( 'hd-receivables-report', __( 'Créances clients' ) );
    }

    public function settings()
    {
        return $this->page( 'hd-settings-hub', __( 'Paramètres' ) );
    }

    public function import( Request $request )
    {
        return $this->page( 'hd-import', __( 'Import Excel' ), '', [ 'type' => $request->query( 'type', 'products' ) ] );
    }

    public function factoryReset()
    {
        return $this->page( 'hd-factory-reset', __( 'Réinitialisation' ) );
    }

    public function virtualDocuments( Request $request )
    {
        return $this->page( 'hd-virtual-list', $request->query( 'type' ) === 'delivery' ? __( 'Bons de livraison' ) : __( 'Factures' ), '', [ 'type' => $request->query( 'type', 'invoice' ) ] );
    }

    public function createVirtualDocument( Request $request )
    {
        return $this->page( 'hd-virtual-editor', $request->query( 'type' ) === 'delivery' ? __( 'Nouveau bon de livraison' ) : __( 'Nouvelle facture' ), '', [
            'type' => $request->query( 'type' ) === 'delivery' ? 'delivery' : 'invoice',
            'copy' => $request->query( 'copie' ) ? (int) $request->query( 'copie' ) : null,
        ] );
    }

    public function showVirtualDocument( \App\Models\HDental\VirtualDocument $document )
    {
        return $this->page( 'hd-virtual-details', $document->number, '', [ 'id' => $document->id ] );
    }

    public function editVirtualDocument( \App\Models\HDental\VirtualDocument $document )
    {
        return $this->page( 'hd-virtual-editor', sprintf( __( 'Modifier %s' ), $document->number ), '', [ 'id' => $document->id, 'type' => $document->type ] );
    }

    public function company()
    {
        return $this->page( 'hd-company-settings', __( 'Société & documents' ) );
    }

    public function activity()
    {
        return $this->page( 'hd-activity-log', __( 'Historique des opérations' ) );
    }

    public function webOrders( Request $request )
    {
        return $this->page( 'hd-web-orders', __( 'Commandes web' ), '', [
            'openId' => $request->integer( 'commande' ) ?: null,
            'canManage' => Gate::allows( 'hdental.manage.web-orders' ),
            'canInvoice' => Gate::allows( 'hdental.create.invoices' ),
            'canConfigure' => Gate::allows( 'hdental.manage.webshop' ),
        ] );
    }

    public function webShopProducts()
    {
        return $this->page( 'hd-webshop-products', __( 'Catalogue en ligne' ) );
    }

    public function webShopSettings()
    {
        return $this->page( 'hd-webshop-settings', __( 'Connexion boutique' ) );
    }

    public function assistantInbox( Request $request )
    {
        return $this->page( 'hd-assistant-inbox', __( 'Conversations' ), '', [
            'openId' => $request->integer( 'conversation' ) ?: null,
            'canReply' => Gate::allows( 'hdental.reply.assistant' ),
            'canConfigure' => Gate::allows( 'hdental.manage.assistant' ),
        ] );
    }

    public function assistantAnalytics()
    {
        return $this->page( 'hd-assistant-analytics', __( 'Demandes clients' ) );
    }

    public function assistantKnowledge( Request $request )
    {
        return $this->page( 'hd-assistant-knowledge', __( 'Base de connaissances' ), '', [
            'question' => Str::limit( trim( (string) $request->query( 'question', '' ) ), 190, '' ),
        ] );
    }

    public function assistantSettings()
    {
        return $this->page( 'hd-assistant-settings', __( 'Réglages de l\'assistant' ) );
    }
}
