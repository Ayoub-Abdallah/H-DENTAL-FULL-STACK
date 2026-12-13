<?php

use App\Http\Controllers\Dashboard\HDental\DocumentsController;
use App\Http\Controllers\Dashboard\HDental\PagesController;
use App\Http\Middleware\NsRestrictMiddleware;
use Illuminate\Support\Facades\Route;

/**
 * H Dental Products — business pages (French URLs as in the specification).
 */
Route::middleware( [ NsRestrictMiddleware::arguments( 'hdental.read.quotes' ) ] )->group( function () {
    Route::get( '/devis', [ PagesController::class, 'quotes' ] )->name( ns()->routeName( 'hd.quotes' ) );
    Route::get( '/devis/nouveau', [ PagesController::class, 'createQuote' ] )->name( ns()->routeName( 'hd.quotes.create' ) )->middleware( NsRestrictMiddleware::arguments( 'hdental.create.quotes' ) );
    Route::get( '/devis/{quote}', [ PagesController::class, 'showQuote' ] )->whereNumber( 'quote' )->name( ns()->routeName( 'hd.quotes.show' ) );
    Route::get( '/devis/{quote}/modifier', [ PagesController::class, 'editQuote' ] )->whereNumber( 'quote' )->name( ns()->routeName( 'hd.quotes.edit' ) )->middleware( NsRestrictMiddleware::arguments( 'hdental.update.quotes' ) );
    Route::get( '/documents/devis/{quote}', [ DocumentsController::class, 'quote' ] )->name( ns()->routeName( 'hd.documents.quote' ) );
} );

Route::middleware( [ NsRestrictMiddleware::arguments( 'hdental.read.delivery-notes' ) ] )->group( function () {
    Route::get( '/bons-de-livraison', [ PagesController::class, 'deliveryNotes' ] )->name( ns()->routeName( 'hd.deliveries' ) );
    Route::get( '/bons-de-livraison/nouveau', [ PagesController::class, 'createDeliveryNote' ] )->name( ns()->routeName( 'hd.deliveries.create' ) )->middleware( NsRestrictMiddleware::arguments( 'hdental.create.delivery-notes' ) );
    Route::get( '/bons-de-livraison/{deliveryNote}', [ PagesController::class, 'showDeliveryNote' ] )->whereNumber( 'deliveryNote' )->name( ns()->routeName( 'hd.deliveries.show' ) );
    Route::get( '/bons-de-livraison/{deliveryNote}/modifier', [ PagesController::class, 'editDeliveryNote' ] )->whereNumber( 'deliveryNote' )->name( ns()->routeName( 'hd.deliveries.edit' ) )->middleware( NsRestrictMiddleware::arguments( 'hdental.create.delivery-notes' ) );
    Route::get( '/documents/bl/{deliveryNote}', [ DocumentsController::class, 'deliveryNote' ] )->name( ns()->routeName( 'hd.documents.delivery' ) );
} );

Route::middleware( [ NsRestrictMiddleware::arguments( 'hdental.read.invoices' ) ] )->group( function () {
    Route::get( '/factures', [ PagesController::class, 'invoices' ] )->name( ns()->routeName( 'hd.invoices' ) );
    Route::get( '/factures/nouvelle', [ PagesController::class, 'createInvoice' ] )->name( ns()->routeName( 'hd.invoices.create' ) )->middleware( NsRestrictMiddleware::arguments( 'hdental.create.invoices' ) );
    Route::get( '/factures/{order}', [ PagesController::class, 'showInvoice' ] )->whereNumber( 'order' )->name( ns()->routeName( 'hd.invoices.show' ) );
    Route::get( '/factures/{order}/modifier', [ PagesController::class, 'editInvoice' ] )->whereNumber( 'order' )->name( ns()->routeName( 'hd.invoices.edit' ) )->middleware( NsRestrictMiddleware::arguments( 'hdental.update.invoices' ) );
    Route::get( '/paiements', [ PagesController::class, 'payments' ] )->name( ns()->routeName( 'hd.payments' ) );
    Route::get( '/documents/facture/{order}', [ DocumentsController::class, 'invoice' ] )->name( ns()->routeName( 'hd.documents.invoice' ) );
    Route::get( '/documents/recu/{payment}', [ DocumentsController::class, 'receipt' ] )->name( ns()->routeName( 'hd.documents.receipt' ) );
} );

/**
 * Édition virtuelle (application rouge) : BL et factures sans effet sur le stock.
 */
Route::middleware( [ NsRestrictMiddleware::arguments( 'hdental.use.virtual-documents' ) ] )->group( function () {
    Route::get( '/virtuel', [ PagesController::class, 'virtualDocuments' ] )->name( ns()->routeName( 'hd.virtual' ) );
    Route::get( '/virtuel/nouveau', [ PagesController::class, 'createVirtualDocument' ] )->name( ns()->routeName( 'hd.virtual.create' ) );
    Route::get( '/virtuel/{document}', [ PagesController::class, 'showVirtualDocument' ] )->whereNumber( 'document' )->name( ns()->routeName( 'hd.virtual.show' ) );
    Route::get( '/virtuel/{document}/modifier', [ PagesController::class, 'editVirtualDocument' ] )->whereNumber( 'document' )->name( ns()->routeName( 'hd.virtual.edit' ) );
    Route::get( '/documents/virtuel/{document}', [ \App\Http\Controllers\Dashboard\HDental\VirtualDocumentsController::class, 'pdf' ] )->whereNumber( 'document' )->name( ns()->routeName( 'hd.documents.virtual' ) );
} );

Route::get( '/parametres/import', [ PagesController::class, 'import' ] )->name( ns()->routeName( 'hd.settings.import' ) );
Route::get( '/parametres/reinitialisation', [ PagesController::class, 'factoryReset' ] )->name( ns()->routeName( 'hd.settings.reset' ) );

Route::get( '/rapports/ventes', [ PagesController::class, 'salesReport' ] )
    ->middleware( NsRestrictMiddleware::arguments( 'nexopos.reports.sales' ) )
    ->name( ns()->routeName( 'hd.reports.sales' ) );

Route::get( '/parametres/utilisateurs', [ PagesController::class, 'staff' ] )
    ->middleware( NsRestrictMiddleware::arguments( 'read.users' ) )
    ->name( ns()->routeName( 'hd.settings.users' ) );

Route::get( '/parametres/acces', [ PagesController::class, 'access' ] )
    ->middleware( NsRestrictMiddleware::arguments( 'manage.options' ) )
    ->name( ns()->routeName( 'hd.settings.access' ) );

Route::get( '/parametres/roles', [ PagesController::class, 'roles' ] )
    ->middleware( NsRestrictMiddleware::arguments( 'read.roles' ) )
    ->name( ns()->routeName( 'hd.settings.roles' ) );

Route::get( '/ventes', [ PagesController::class, 'sales' ] )
    ->middleware( NsRestrictMiddleware::arguments( 'hdental.read.sales' ) )
    ->name( ns()->routeName( 'hd.sales' ) );

Route::get( '/documents/retour/{saleReturn}', [ DocumentsController::class, 'saleReturn' ] )
    ->middleware( NsRestrictMiddleware::arguments( 'hdental.read.sales' ) )
    ->name( ns()->routeName( 'hd.documents.return' ) );

Route::middleware( [ NsRestrictMiddleware::arguments( 'nexopos.read.products' ) ] )->group( function () {
    Route::get( '/produits', [ PagesController::class, 'products' ] )->name( ns()->routeName( 'hd.products' ) );
    Route::get( '/produits/nouveau', [ PagesController::class, 'createProduct' ] )->name( ns()->routeName( 'hd.products.create' ) )->middleware( NsRestrictMiddleware::arguments( 'nexopos.create.products' ) );
    Route::get( '/produits/{product}/modifier', [ PagesController::class, 'editProduct' ] )->whereNumber( 'product' )->name( ns()->routeName( 'hd.products.edit' ) )->middleware( NsRestrictMiddleware::arguments( 'nexopos.update.products' ) );
    Route::get( '/produits/categories', [ PagesController::class, 'categories' ] )->name( ns()->routeName( 'hd.products.categories' ) )->middleware( NsRestrictMiddleware::arguments( 'nexopos.read.categories' ) );
    Route::get( '/produits/etiquettes', [ PagesController::class, 'labels' ] )->name( ns()->routeName( 'hd.products.labels' ) );
    Route::get( '/produits/unites', [ PagesController::class, 'units' ] )->name( ns()->routeName( 'hd.products.units' ) )->middleware( NsRestrictMiddleware::arguments( 'nexopos.read.products-units' ) );
} );

Route::get( '/clients', [ PagesController::class, 'customers' ] )
    ->middleware( NsRestrictMiddleware::arguments( 'nexopos.read.customers' ) )
    ->name( ns()->routeName( 'hd.customers' ) );

Route::middleware( [ NsRestrictMiddleware::arguments( 'nexopos.read.providers' ) ] )->group( function () {
    Route::get( '/fournisseurs', [ PagesController::class, 'providers' ] )->name( ns()->routeName( 'hd.providers' ) );
    Route::get( '/fournisseurs/{provider}', [ PagesController::class, 'showProvider' ] )->whereNumber( 'provider' )->name( ns()->routeName( 'hd.providers.show' ) );
} );

Route::get( '/point-de-vente', [ PagesController::class, 'pos' ] )
    ->middleware( NsRestrictMiddleware::arguments( 'nexopos.create.orders' ) )
    ->name( ns()->routeName( 'hd.pos' ) );

Route::get( '/documents/ticket/{order}', [ DocumentsController::class, 'ticket' ] )
    ->middleware( NsRestrictMiddleware::arguments( 'nexopos.read.orders' ) )
    ->name( ns()->routeName( 'hd.documents.ticket' ) );

Route::middleware( [ NsRestrictMiddleware::arguments( 'hdental.read.purchases' ) ] )->group( function () {
    Route::get( '/achats', [ PagesController::class, 'purchases' ] )->name( ns()->routeName( 'hd.purchases' ) );
    Route::get( '/achats/nouvelle', [ PagesController::class, 'createPurchase' ] )->name( ns()->routeName( 'hd.purchases.create' ) )->middleware( NsRestrictMiddleware::arguments( 'hdental.create.purchases' ) );
    Route::get( '/achats/receptions', [ PagesController::class, 'receptions' ] )->name( ns()->routeName( 'hd.purchases.receptions' ) );
    Route::get( '/achats/{purchaseOrder}', [ PagesController::class, 'showPurchase' ] )->whereNumber( 'purchaseOrder' )->name( ns()->routeName( 'hd.purchases.show' ) );
    Route::get( '/achats/{purchaseOrder}/modifier', [ PagesController::class, 'editPurchase' ] )->whereNumber( 'purchaseOrder' )->name( ns()->routeName( 'hd.purchases.edit' ) )->middleware( NsRestrictMiddleware::arguments( 'hdental.update.purchases' ) );
    Route::get( '/documents/commande/{purchaseOrder}', [ DocumentsController::class, 'purchase' ] )->name( ns()->routeName( 'hd.documents.purchase' ) );
    Route::get( '/documents/reception/{reception}', [ DocumentsController::class, 'reception' ] )->name( ns()->routeName( 'hd.documents.reception' ) );
} );

Route::middleware( [ NsRestrictMiddleware::arguments( 'hdental.read.stock' ) ] )->group( function () {
    Route::get( '/stock', [ PagesController::class, 'stock' ] )->name( ns()->routeName( 'hd.stock' ) );
    Route::get( '/stock/lots', [ PagesController::class, 'lots' ] )->name( ns()->routeName( 'hd.stock.lots' ) );
    Route::get( '/stock/alertes', [ PagesController::class, 'stockAlerts' ] )->name( ns()->routeName( 'hd.stock.alerts' ) );
    Route::get( '/stock/mouvements', [ PagesController::class, 'stockMovements' ] )->name( ns()->routeName( 'hd.stock.movements' ) );
    Route::get( '/stock/mouvements/{product}', [ PagesController::class, 'stockMovements' ] )->whereNumber( 'product' )->name( ns()->routeName( 'hd.stock.movements.product' ) );
    Route::get( '/stock/ajustement', [ PagesController::class, 'stockAdjustment' ] )->name( ns()->routeName( 'hd.stock.adjustment' ) )->middleware( NsRestrictMiddleware::arguments( 'nexopos.make.products-adjustments' ) );
} );

Route::get( '/produits/marques', [ PagesController::class, 'brands' ] )
    ->middleware( NsRestrictMiddleware::arguments( 'hdental.read.brands' ) )
    ->name( ns()->routeName( 'hd.brands' ) );

Route::get( '/clients/{customer}', [ PagesController::class, 'customer' ] )
    ->whereNumber( 'customer' )
    ->middleware( NsRestrictMiddleware::arguments( 'nexopos.read.customers' ) )
    ->name( ns()->routeName( 'hd.customers.show' ) );

Route::get( '/rapports', [ PagesController::class, 'reports' ] )->name( ns()->routeName( 'hd.reports' ) );
Route::get( '/rapports/creances', [ PagesController::class, 'receivables' ] )
    ->middleware( NsRestrictMiddleware::arguments( 'hdental.read.receivables' ) )
    ->name( ns()->routeName( 'hd.reports.receivables' ) );

Route::get( '/parametres', [ PagesController::class, 'settings' ] )->name( ns()->routeName( 'hd.settings' ) );
Route::get( '/parametres/societe', [ PagesController::class, 'company' ] )
    ->middleware( NsRestrictMiddleware::arguments( 'hdental.manage.company' ) )
    ->name( ns()->routeName( 'hd.settings.company' ) );
Route::get( '/parametres/historique', [ PagesController::class, 'activity' ] )
    ->middleware( NsRestrictMiddleware::arguments( 'hdental.read.activity' ) )
    ->name( ns()->routeName( 'hd.settings.activity' ) );

Route::get( '/boutique/commandes', [ PagesController::class, 'webOrders' ] )
    ->middleware( NsRestrictMiddleware::arguments( 'hdental.read.web-orders' ) )
    ->name( ns()->routeName( 'hd.webshop.orders' ) );
Route::get( '/boutique/produits', [ PagesController::class, 'webShopProducts' ] )
    ->middleware( NsRestrictMiddleware::arguments( 'hdental.manage.webshop' ) )
    ->name( ns()->routeName( 'hd.webshop.products' ) );
Route::get( '/boutique/connexion', [ PagesController::class, 'webShopSettings' ] )
    ->middleware( NsRestrictMiddleware::arguments( 'hdental.manage.webshop' ) )
    ->name( ns()->routeName( 'hd.webshop.settings' ) );

Route::get( '/assistant', [ PagesController::class, 'assistantInbox' ] )
    ->middleware( NsRestrictMiddleware::arguments( 'hdental.read.assistant' ) )
    ->name( ns()->routeName( 'hd.assistant' ) );
Route::get( '/assistant/statistiques', [ PagesController::class, 'assistantAnalytics' ] )
    ->middleware( NsRestrictMiddleware::arguments( 'hdental.read.assistant' ) )
    ->name( ns()->routeName( 'hd.assistant.analytics' ) );
Route::get( '/assistant/connaissances', [ PagesController::class, 'assistantKnowledge' ] )
    ->middleware( NsRestrictMiddleware::arguments( 'hdental.manage.assistant' ) )
    ->name( ns()->routeName( 'hd.assistant.knowledge' ) );
Route::get( '/assistant/reglages', [ PagesController::class, 'assistantSettings' ] )
    ->middleware( NsRestrictMiddleware::arguments( 'hdental.manage.assistant' ) )
    ->name( ns()->routeName( 'hd.assistant.settings' ) );
