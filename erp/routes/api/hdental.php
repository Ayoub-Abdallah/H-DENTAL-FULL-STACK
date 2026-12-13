<?php

use App\Http\Controllers\Dashboard\HDental\AssistantController;
use App\Http\Controllers\Dashboard\HDental\BrandsController;
use App\Http\Controllers\Dashboard\HDental\ProvidersController;
use App\Http\Controllers\Dashboard\HDental\ProductsController;
use App\Http\Controllers\Dashboard\HDental\WebCatalogController;
use App\Http\Controllers\Dashboard\HDental\LabelsController;
use App\Http\Controllers\Dashboard\HDental\CustomersController;
use App\Http\Controllers\Dashboard\HDental\CategoriesController;
use App\Http\Controllers\Dashboard\HDental\CatalogController;
use App\Http\Controllers\Dashboard\HDental\DeliveryNotesController;
use App\Http\Controllers\Dashboard\HDental\InvoicesController;
use App\Http\Controllers\Dashboard\HDental\OverviewController;
use App\Http\Controllers\Dashboard\HDental\PosController;
use App\Http\Controllers\Dashboard\HDental\PurchasesController;
use App\Http\Controllers\Dashboard\HDental\QuotesController;
use App\Http\Controllers\Dashboard\HDental\SalesController;
use App\Http\Controllers\Dashboard\HDental\AccessController;
use App\Http\Controllers\Dashboard\HDental\RolesController;
use App\Http\Controllers\Dashboard\HDental\StaffController;
use App\Http\Controllers\Dashboard\HDental\StockController;
use App\Http\Controllers\Dashboard\HDental\StockMovementsController;
use App\Http\Controllers\Dashboard\HDental\ToolsController;
use App\Http\Controllers\Dashboard\HDental\VirtualDocumentsController;
use App\Http\Controllers\Dashboard\HDental\UnitsController;
use App\Http\Controllers\Dashboard\HDental\WebOrdersController;
use App\Http\Middleware\NsRestrictMiddleware;
use Illuminate\Support\Facades\Route;

/**
 * H Dental Products — JSON API used by the business pages.
 */
Route::prefix( 'hdental' )->group( function () {
    Route::get( 'dashboard', [ OverviewController::class, 'dashboard' ] )->middleware( NsRestrictMiddleware::arguments( 'read.dashboard' ) );
    Route::get( 'dashboard/chart', [ OverviewController::class, 'chart' ] )->middleware( NsRestrictMiddleware::arguments( 'read.dashboard' ) );
    Route::get( 'search', [ OverviewController::class, 'search' ] );

    Route::middleware( NsRestrictMiddleware::arguments( 'nexopos.create.orders' ) )->group( function () {
        Route::get( 'pos/bootstrap', [ PosController::class, 'bootstrap' ] );
        Route::get( 'pos/products', [ PosController::class, 'products' ] );
        Route::post( 'pos/sale', [ PosController::class, 'sale' ] );
        Route::get( 'pos/held', [ PosController::class, 'heldSales' ] );
        Route::post( 'pos/held', [ PosController::class, 'holdSale' ] );
        Route::delete( 'pos/held/{held}', [ PosController::class, 'deleteHeldSale' ] );
    } );

    Route::middleware( NsRestrictMiddleware::arguments( 'hdental.read.sales' ) )->group( function () {
        Route::get( 'sales', [ SalesController::class, 'index' ] );
        Route::get( 'sales/summary', [ SalesController::class, 'summary' ] );
        Route::get( 'sales/{order}', [ SalesController::class, 'show' ] )->whereNumber( 'order' );
        Route::put( 'sales/{order}/note', [ SalesController::class, 'note' ] )->whereNumber( 'order' );
        Route::post( 'sales/{order}/returns', [ SalesController::class, 'storeReturn' ] )->whereNumber( 'order' )->middleware( NsRestrictMiddleware::arguments( 'hdental.return.sales' ) );
        Route::post( 'sales/{order}/void', [ SalesController::class, 'void' ] )->whereNumber( 'order' )->middleware( NsRestrictMiddleware::arguments( 'hdental.void.sales' ) );
        Route::get( 'sales/{order}/cancel-preview', [ SalesController::class, 'cancelPreview' ] )->whereNumber( 'order' )->middleware( NsRestrictMiddleware::arguments( 'hdental.void.sales' ) );
    } );
    Route::post( 'pos/customers', [ PosController::class, 'quickCustomer' ] )->middleware( NsRestrictMiddleware::arguments( 'nexopos.create.customers' ) );

    Route::get( 'barcode/{code}', [ LabelsController::class, 'barcode' ] )->where( 'code', '[A-Za-z0-9\\-\\.\\s\\$\\/\\+%]+' );

    Route::middleware( NsRestrictMiddleware::arguments( 'nexopos.read.products' ) )->group( function () {
        Route::get( 'products', [ ProductsController::class, 'index' ] );
        Route::get( 'products/options', [ ProductsController::class, 'options' ] );
        Route::get( 'products/{product}', [ ProductsController::class, 'show' ] )->whereNumber( 'product' );
    } );
    Route::post( 'products', [ ProductsController::class, 'store' ] )->middleware( NsRestrictMiddleware::arguments( 'nexopos.create.products' ) );
    Route::post( 'products/upload', [ ProductsController::class, 'upload' ] )->middleware( NsRestrictMiddleware::arguments( 'nexopos.create.products' ) );
    Route::put( 'products/{product}', [ ProductsController::class, 'update' ] )->whereNumber( 'product' )->middleware( NsRestrictMiddleware::arguments( 'nexopos.update.products' ) );
    Route::post( 'products/{product}/status', [ ProductsController::class, 'toggleStatus' ] )->whereNumber( 'product' )->middleware( NsRestrictMiddleware::arguments( 'nexopos.update.products' ) );
    Route::delete( 'products/{product}', [ ProductsController::class, 'destroy' ] )->whereNumber( 'product' )->middleware( NsRestrictMiddleware::arguments( 'nexopos.delete.products' ) );

    Route::get( 'categories', [ CategoriesController::class, 'index' ] )->middleware( NsRestrictMiddleware::arguments( 'nexopos.read.categories' ) );
    Route::post( 'categories', [ CategoriesController::class, 'store' ] )->middleware( NsRestrictMiddleware::arguments( 'nexopos.create.categories' ) );
    Route::put( 'categories/{category}', [ CategoriesController::class, 'update' ] )->middleware( NsRestrictMiddleware::arguments( 'nexopos.update.categories' ) );
    Route::delete( 'categories/{category}', [ CategoriesController::class, 'destroy' ] )->middleware( NsRestrictMiddleware::arguments( 'nexopos.delete.categories' ) );

    Route::get( 'customers', [ CustomersController::class, 'index' ] )->middleware( NsRestrictMiddleware::arguments( 'nexopos.read.customers' ) );
    Route::post( 'customers', [ CustomersController::class, 'store' ] )->middleware( NsRestrictMiddleware::arguments( 'nexopos.create.customers' ) );
    Route::get( 'customers/{customer}/form', [ CustomersController::class, 'show' ] )->middleware( NsRestrictMiddleware::arguments( 'nexopos.read.customers' ) );
    Route::put( 'customers/{customer}', [ CustomersController::class, 'update' ] )->middleware( NsRestrictMiddleware::arguments( 'nexopos.update.customers' ) );
    Route::delete( 'customers/{customer}', [ CustomersController::class, 'destroy' ] )->middleware( NsRestrictMiddleware::arguments( 'nexopos.delete.customers' ) );

    Route::get( 'providers', [ ProvidersController::class, 'index' ] )->middleware( NsRestrictMiddleware::arguments( 'nexopos.read.providers' ) );
    Route::get( 'providers/{provider}', [ ProvidersController::class, 'show' ] )->middleware( NsRestrictMiddleware::arguments( 'nexopos.read.providers' ) );
    Route::post( 'providers', [ ProvidersController::class, 'store' ] )->middleware( NsRestrictMiddleware::arguments( 'nexopos.create.providers' ) );
    Route::put( 'providers/{provider}', [ ProvidersController::class, 'update' ] )->middleware( NsRestrictMiddleware::arguments( 'nexopos.update.providers' ) );
    Route::delete( 'providers/{provider}', [ ProvidersController::class, 'destroy' ] )->middleware( NsRestrictMiddleware::arguments( 'nexopos.delete.providers' ) );

    Route::get( 'catalog/products', [ CatalogController::class, 'products' ] );
    Route::get( 'catalog/customers', [ CatalogController::class, 'customers' ] );
    Route::get( 'catalog/customers/{customer}', [ CatalogController::class, 'customer' ] );
    Route::get( 'catalog/providers', [ CatalogController::class, 'providers' ] );
    Route::get( 'catalog/options', [ CatalogController::class, 'options' ] );

    Route::middleware( NsRestrictMiddleware::arguments( 'hdental.read.brands' ) )->group( function () {
        Route::get( 'brands', [ BrandsController::class, 'index' ] );
    } );
    Route::middleware( NsRestrictMiddleware::arguments( 'hdental.manage.brands' ) )->group( function () {
        Route::post( 'brands', [ BrandsController::class, 'store' ] );
        Route::put( 'brands/{brand}', [ BrandsController::class, 'update' ] );
        Route::delete( 'brands/{brand}', [ BrandsController::class, 'destroy' ] );
    } );

    Route::get( 'quotes', [ QuotesController::class, 'index' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.read.quotes' ) );
    Route::get( 'quotes/{quote}', [ QuotesController::class, 'show' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.read.quotes' ) );
    Route::post( 'quotes', [ QuotesController::class, 'store' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.create.quotes' ) );
    Route::put( 'quotes/{quote}', [ QuotesController::class, 'update' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.update.quotes' ) );
    Route::post( 'quotes/{quote}/status', [ QuotesController::class, 'status' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.update.quotes' ) );
    Route::post( 'quotes/{quote}/duplicate', [ QuotesController::class, 'duplicate' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.create.quotes' ) );
    Route::post( 'quotes/{quote}/invoice', [ QuotesController::class, 'convertToInvoice' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.create.invoices' ) );
    Route::delete( 'quotes/{quote}', [ QuotesController::class, 'destroy' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.delete.quotes' ) );

    Route::get( 'delivery-notes', [ DeliveryNotesController::class, 'index' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.read.delivery-notes' ) );
    Route::get( 'delivery-notes/source-lines', [ DeliveryNotesController::class, 'sourceLines' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.create.delivery-notes' ) );
    Route::get( 'delivery-notes/{deliveryNote}', [ DeliveryNotesController::class, 'show' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.read.delivery-notes' ) );
    Route::post( 'delivery-notes', [ DeliveryNotesController::class, 'store' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.create.delivery-notes' ) );
    Route::put( 'delivery-notes/{deliveryNote}', [ DeliveryNotesController::class, 'update' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.create.delivery-notes' ) );
    Route::post( 'delivery-notes/{deliveryNote}/revision-preview', [ DeliveryNotesController::class, 'revisionPreview' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.update.delivery-notes' ) );
    Route::post( 'delivery-notes/{deliveryNote}/validate', [ DeliveryNotesController::class, 'validateDelivery' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.create.delivery-notes' ) );
    Route::post( 'delivery-notes/{deliveryNote}/cancel', [ DeliveryNotesController::class, 'cancel' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.update.delivery-notes' ) );
    Route::post( 'delivery-notes/invoice', [ DeliveryNotesController::class, 'invoice' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.create.invoices' ) );
    Route::delete( 'delivery-notes/{deliveryNote}', [ DeliveryNotesController::class, 'destroy' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.delete.delivery-notes' ) );

    Route::get( 'invoices', [ InvoicesController::class, 'index' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.read.invoices' ) );
    Route::get( 'invoices/{order}', [ InvoicesController::class, 'show' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.read.invoices' ) );
    Route::post( 'invoices', [ InvoicesController::class, 'store' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.create.invoices' ) );
    Route::post( 'invoices/{order}/register', [ InvoicesController::class, 'register' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.create.invoices' ) );
    Route::put( 'invoices/{order}', [ InvoicesController::class, 'revise' ] )->whereNumber( 'order' )->middleware( NsRestrictMiddleware::arguments( 'hdental.update.invoices' ) );
    Route::post( 'invoices/{order}/revision-preview', [ InvoicesController::class, 'revisionPreview' ] )->whereNumber( 'order' )->middleware( NsRestrictMiddleware::arguments( 'hdental.update.invoices' ) );
    Route::post( 'invoices/{order}/returns', [ InvoicesController::class, 'storeReturn' ] )->whereNumber( 'order' )->middleware( [ NsRestrictMiddleware::arguments( 'hdental.read.invoices' ), NsRestrictMiddleware::arguments( 'hdental.return.sales' ) ] );
    Route::get( 'invoices/{order}/cancel-preview', [ InvoicesController::class, 'cancelPreview' ] )->whereNumber( 'order' )->middleware( [ NsRestrictMiddleware::arguments( 'hdental.read.invoices' ), NsRestrictMiddleware::arguments( 'hdental.void.sales' ) ] );
    Route::post( 'invoices/{order}/cancel', [ InvoicesController::class, 'cancel' ] )->whereNumber( 'order' )->middleware( [ NsRestrictMiddleware::arguments( 'hdental.read.invoices' ), NsRestrictMiddleware::arguments( 'hdental.void.sales' ) ] );
    Route::post( 'invoices/{order}/payments', [ InvoicesController::class, 'addPayment' ] )->middleware( NsRestrictMiddleware::arguments( 'nexopos.make-payment.orders' ) );
    Route::get( 'payments', [ InvoicesController::class, 'payments' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.read.invoices' ) );

    Route::get( 'purchases', [ PurchasesController::class, 'index' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.read.purchases' ) );
    Route::get( 'purchases/receptions', [ PurchasesController::class, 'receptions' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.read.purchases' ) );
    Route::get( 'purchases/{purchaseOrder}', [ PurchasesController::class, 'show' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.read.purchases' ) );
    Route::post( 'purchases', [ PurchasesController::class, 'store' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.create.purchases' ) );
    Route::put( 'purchases/{purchaseOrder}', [ PurchasesController::class, 'update' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.update.purchases' ) );
    Route::post( 'purchases/{purchaseOrder}/order', [ PurchasesController::class, 'order' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.update.purchases' ) );
    Route::post( 'purchases/{purchaseOrder}/cancel', [ PurchasesController::class, 'cancel' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.update.purchases' ) );
    Route::post( 'purchases/{purchaseOrder}/receive', [ PurchasesController::class, 'receive' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.receive.purchases' ) );
    Route::delete( 'purchases/{purchaseOrder}', [ PurchasesController::class, 'destroy' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.delete.purchases' ) );

    Route::get( 'stock/movements', [ StockMovementsController::class, 'index' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.read.stock' ) );
    Route::post( 'stock/adjustments', [ StockMovementsController::class, 'adjust' ] )->middleware( NsRestrictMiddleware::arguments( 'nexopos.make.products-adjustments' ) );

    Route::get( 'units', [ UnitsController::class, 'index' ] )->middleware( NsRestrictMiddleware::arguments( 'nexopos.read.products-units' ) );
    Route::post( 'units', [ UnitsController::class, 'storeUnit' ] )->middleware( NsRestrictMiddleware::arguments( 'nexopos.create.products-units' ) );
    Route::put( 'units/{unit}', [ UnitsController::class, 'updateUnit' ] )->middleware( NsRestrictMiddleware::arguments( 'nexopos.update.products-units' ) );
    Route::delete( 'units/{unit}', [ UnitsController::class, 'destroyUnit' ] )->middleware( NsRestrictMiddleware::arguments( 'nexopos.delete.products-units' ) );
    Route::post( 'unit-groups', [ UnitsController::class, 'storeGroup' ] )->middleware( NsRestrictMiddleware::arguments( 'nexopos.create.products-units' ) );
    Route::put( 'unit-groups/{group}', [ UnitsController::class, 'updateGroup' ] )->middleware( NsRestrictMiddleware::arguments( 'nexopos.update.products-units' ) );
    Route::delete( 'unit-groups/{group}', [ UnitsController::class, 'destroyGroup' ] )->middleware( NsRestrictMiddleware::arguments( 'nexopos.delete.products-units' ) );

    Route::middleware( NsRestrictMiddleware::arguments( 'hdental.read.stock' ) )->group( function () {
        Route::get( 'stock', [ StockController::class, 'overview' ] );
        Route::get( 'stock/lots', [ StockController::class, 'lots' ] );
        Route::get( 'stock/alerts', [ StockController::class, 'alerts' ] );
    } );

    Route::get( 'customers/{customer}', [ OverviewController::class, 'customer' ] )->middleware( NsRestrictMiddleware::arguments( 'nexopos.read.customers' ) );
    Route::put( 'customers/{customer}/profile', [ OverviewController::class, 'saveCustomerProfile' ] )->middleware( NsRestrictMiddleware::arguments( 'nexopos.update.customers' ) );

    Route::get( 'reports/sales', [ OverviewController::class, 'salesReport' ] )->middleware( NsRestrictMiddleware::arguments( 'nexopos.reports.sales' ) );

    Route::get( 'access', [ AccessController::class, 'index' ] )->middleware( NsRestrictMiddleware::arguments( 'manage.options' ) );
    Route::post( 'access/session', [ AccessController::class, 'saveSession' ] )->middleware( NsRestrictMiddleware::arguments( 'manage.options' ) );
    Route::get( 'roles', [ RolesController::class, 'index' ] )->middleware( NsRestrictMiddleware::arguments( 'read.roles' ) );
    Route::post( 'roles', [ RolesController::class, 'store' ] )->middleware( NsRestrictMiddleware::arguments( 'create.roles' ) );
    Route::put( 'roles/{role}', [ RolesController::class, 'update' ] )->whereNumber( 'role' )->middleware( NsRestrictMiddleware::arguments( 'update.roles' ) );
    Route::put( 'roles/{role}/permissions', [ RolesController::class, 'permissions' ] )->whereNumber( 'role' )->middleware( NsRestrictMiddleware::arguments( 'update.roles' ) );
    Route::delete( 'roles/{role}', [ RolesController::class, 'destroy' ] )->whereNumber( 'role' )->middleware( NsRestrictMiddleware::arguments( 'delete.roles' ) );
    Route::get( 'staff', [ StaffController::class, 'index' ] )->middleware( NsRestrictMiddleware::arguments( 'read.users' ) );
    Route::post( 'staff', [ StaffController::class, 'store' ] )->middleware( NsRestrictMiddleware::arguments( 'create.users' ) );
    Route::put( 'staff/{user}', [ StaffController::class, 'update' ] )->middleware( NsRestrictMiddleware::arguments( 'update.users' ) );
    Route::post( 'staff/{user}/toggle', [ StaffController::class, 'toggle' ] )->middleware( NsRestrictMiddleware::arguments( 'update.users' ) );

    Route::get( 'reports/receivables', [ OverviewController::class, 'receivables' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.read.receivables' ) );

    /**
     * Excel import (products, categories, customers, suppliers), several products at once, factory reset.
     */
    Route::get( 'import/{type}/template', [ ToolsController::class, 'importTemplate' ] )->where( 'type', 'products|categories|customers|providers' );
    Route::post( 'import/{type}/analyze', [ ToolsController::class, 'importAnalyze' ] )->where( 'type', 'products|categories|customers|providers' );
    Route::post( 'import/{type}/run', [ ToolsController::class, 'importRun' ] )->where( 'type', 'products|categories|customers|providers' );
    Route::post( 'products/bulk', [ ToolsController::class, 'productsBulk' ] );
    Route::get( 'settings/reset', [ ToolsController::class, 'resetOptions' ] );
    Route::post( 'settings/reset', [ ToolsController::class, 'resetRun' ] );

    /**
     * Virtual edition (red app): BL and factures that never touch stock, sales or payments.
     */
    Route::middleware( NsRestrictMiddleware::arguments( 'hdental.use.virtual-documents' ) )->group( function () {
        Route::get( 'virtual', [ VirtualDocumentsController::class, 'index' ] );
        Route::post( 'virtual', [ VirtualDocumentsController::class, 'store' ] );
        Route::get( 'virtual/{document}', [ VirtualDocumentsController::class, 'show' ] )->whereNumber( 'document' );
        Route::put( 'virtual/{document}', [ VirtualDocumentsController::class, 'update' ] )->whereNumber( 'document' );
        Route::delete( 'virtual/{document}', [ VirtualDocumentsController::class, 'destroy' ] )->whereNumber( 'document' );
    } );

    Route::get( 'settings/company', [ OverviewController::class, 'company' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.manage.company' ) );
    Route::post( 'settings/logo', [ ProductsController::class, 'upload' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.manage.company' ) );
    Route::post( 'settings/company', [ OverviewController::class, 'saveCompany' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.manage.company' ) );
    Route::get( 'activity', [ OverviewController::class, 'activity' ] )->middleware( NsRestrictMiddleware::arguments( 'hdental.read.activity' ) );

    /**
     * Online shop: web orders, connection and product matching.
     */
    Route::middleware( NsRestrictMiddleware::arguments( 'hdental.read.web-orders' ) )->group( function () {
        Route::get( 'web-orders', [ WebOrdersController::class, 'index' ] );
        Route::get( 'web-orders/{webOrder}', [ WebOrdersController::class, 'show' ] )->whereNumber( 'webOrder' );
    } );
    Route::middleware( NsRestrictMiddleware::arguments( 'hdental.manage.web-orders' ) )->group( function () {
        Route::post( 'web-orders/{webOrder}/status', [ WebOrdersController::class, 'updateStatus' ] )->whereNumber( 'webOrder' );
        Route::post( 'web-orders/{webOrder}/invoice', [ WebOrdersController::class, 'invoice' ] )->whereNumber( 'webOrder' )->middleware( NsRestrictMiddleware::arguments( 'hdental.create.invoices' ) );
        Route::delete( 'web-orders/{webOrder}', [ WebOrdersController::class, 'destroy' ] )->whereNumber( 'webOrder' )->middleware( NsRestrictMiddleware::arguments( 'hdental.manage.webshop' ) );
        Route::post( 'webshop/sync', [ WebOrdersController::class, 'sync' ] );
    } );
    Route::middleware( NsRestrictMiddleware::arguments( 'hdental.manage.webshop' ) )->group( function () {
        Route::get( 'webshop/settings', [ WebOrdersController::class, 'settings' ] );
        Route::post( 'webshop/settings', [ WebOrdersController::class, 'saveSettings' ] );
        Route::post( 'webshop/test', [ WebOrdersController::class, 'test' ] );
        Route::get( 'webshop/matches', [ WebOrdersController::class, 'matches' ] );
        Route::post( 'webshop/links', [ WebOrdersController::class, 'saveLinks' ] );
        Route::get( 'webshop/catalog', [ WebCatalogController::class, 'index' ] );
        Route::post( 'webshop/catalog/publish', [ WebCatalogController::class, 'publish' ] );
        Route::post( 'webshop/catalog/push', [ WebCatalogController::class, 'push' ] );
        Route::post( 'webshop/catalog/hide-others', [ WebCatalogController::class, 'hideOthers' ] );
        Route::post( 'webshop/catalog/purge-others', [ WebCatalogController::class, 'purgeOthers' ] );
        Route::post( 'webshop/catalog/categories', [ WebCatalogController::class, 'saveCategories' ] );
        Route::post( 'webshop/catalog/categories/translate', [ WebCatalogController::class, 'translateCategories' ] );
    } );
    Route::middleware( NsRestrictMiddleware::arguments( 'nexopos.update.products' ) )->group( function () {
        Route::put( 'webshop/catalog/{product}', [ WebCatalogController::class, 'update' ] )->whereNumber( 'product' );
        Route::post( 'webshop/catalog/{product}/translate', [ WebCatalogController::class, 'translate' ] )->whereNumber( 'product' );
        Route::post( 'webshop/catalog/translate', [ WebCatalogController::class, 'translateDraft' ] );
    } );

    /**
     * AI assistant: inbox, analytics, knowledge base and settings.
     */
    Route::middleware( NsRestrictMiddleware::arguments( 'hdental.read.assistant' ) )->group( function () {
        Route::get( 'assistant/summary', [ AssistantController::class, 'summary' ] );
        Route::get( 'assistant/analytics', [ AssistantController::class, 'analytics' ] );
        Route::get( 'assistant/conversations', [ AssistantController::class, 'conversations' ] );
        Route::get( 'assistant/conversations/{conversation}', [ AssistantController::class, 'showConversation' ] )->whereNumber( 'conversation' );
    } );
    Route::middleware( NsRestrictMiddleware::arguments( 'hdental.reply.assistant' ) )->group( function () {
        Route::post( 'assistant/conversations/{conversation}/reply', [ AssistantController::class, 'replyConversation' ] )->whereNumber( 'conversation' );
        Route::post( 'assistant/conversations/{conversation}', [ AssistantController::class, 'updateConversation' ] )->whereNumber( 'conversation' );
    } );
    Route::middleware( NsRestrictMiddleware::arguments( 'hdental.manage.assistant' ) )->group( function () {
        Route::get( 'assistant/settings', [ AssistantController::class, 'settings' ] );
        Route::post( 'assistant/settings', [ AssistantController::class, 'saveSettings' ] );
        Route::post( 'assistant/settings/regenerate', [ AssistantController::class, 'regenerate' ] );
        Route::post( 'assistant/models', [ AssistantController::class, 'models' ] );
        Route::post( 'assistant/playground', [ AssistantController::class, 'playground' ] );
        Route::post( 'assistant/whatsapp/test', [ AssistantController::class, 'testWhatsApp' ] );
        Route::get( 'assistant/knowledge', [ AssistantController::class, 'knowledgeIndex' ] );
        Route::post( 'assistant/knowledge', [ AssistantController::class, 'knowledgeStore' ] );
        Route::post( 'assistant/knowledge/starter', [ AssistantController::class, 'knowledgeStarter' ] );
        Route::put( 'assistant/knowledge/{article}', [ AssistantController::class, 'knowledgeUpdate' ] )->whereNumber( 'article' );
        Route::delete( 'assistant/knowledge/{article}', [ AssistantController::class, 'knowledgeDestroy' ] )->whereNumber( 'article' );
        Route::delete( 'assistant/conversations/{conversation}', [ AssistantController::class, 'destroyConversation' ] )->whereNumber( 'conversation' );
        Route::post( 'assistant/conversations/delete', [ AssistantController::class, 'destroyConversations' ] );
    } );
} );
