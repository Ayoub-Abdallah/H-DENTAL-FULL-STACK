<?php

use App\Http\Controllers\Dashboard\CategoryController;
use App\Http\Controllers\Dashboard\ProductsController;
use App\Http\Middleware\NsRestrictMiddleware;
use Illuminate\Support\Facades\Route;

Route::middleware( NsRestrictMiddleware::arguments( 'nexopos.read.products' ) )->group( function (): void {
    Route::redirect( '/products', ns()->url( '/dashboard/produits' ) )->name( ns()->routeName( 'ns.dashboard.products' ) );
    Route::redirect( '/products/create', ns()->url( '/dashboard/produits/nouveau' ) )->name( ns()->routeName( 'ns.dashboard.products.create' ) );
    Route::redirect( '/products/stock-adjustment', ns()->url( '/dashboard/stock/ajustement' ) )->name( ns()->routeName( 'ns.dashboard.products.stock-adjustment' ) );
    Route::get( '/products/stock-adjustment/{history}', [ ProductsController::class, 'showStockAdjustmentEdit' ] )->name( ns()->routeName( 'ns.dashboard.products.stock-adjustment.edit' ) );
    Route::redirect( '/products/adjustment-history', ns()->url( '/dashboard/stock/mouvements' ) )->name( ns()->routeName( 'ns.dashboard.products.adjustment-history' ) );
    Route::redirect( '/products/print-labels', ns()->url( '/dashboard/produits/etiquettes' ) )->name( ns()->routeName( 'ns.dashboard.products.print-labels' ) );
    Route::redirect( '/products/edit/{product}', ns()->url( '/dashboard/produits/{product}/modifier' ) )->name( ns()->routeName( 'ns.dashboard.products.edit' ) ); // @todo update
    Route::get( '/products/{product}/units', [ ProductsController::class, 'productUnits' ] )->name( ns()->routeName( 'ns.dashboard.products.units' ) );
    Route::redirect( '/products/{product}/history', ns()->url( '/dashboard/stock/mouvements/{product}' ) )->name( ns()->routeName( 'ns.dashboard.products.history' ) );
    Route::redirect( '/products/categories', ns()->url( '/dashboard/produits/categories' ) )->name( ns()->routeName( 'ns.dashboard.products.categories' ) );
    Route::redirect( '/products/categories/create', ns()->url( '/dashboard/produits/categories' ) )->name( ns()->routeName( 'ns.dashboard.products.categories.create' ) );
    Route::get( '/products/categories/edit/{category}', [ CategoryController::class, 'editCategory' ] )->name( ns()->routeName( 'ns.dashboard.categories.edit' ) );
    Route::get( '/products/categories/compute-products/{category}', [ CategoryController::class, 'computeCategoryProducts' ] )->name( ns()->routeName( 'ns.dashboard.products.categories.compute' ) );
    Route::redirect( '/products/stock-flow-records', ns()->url( '/dashboard/stock/mouvements' ) )->name( ns()->routeName( 'ns.dashboard.products.stock-flow-records' ) );
    Route::get( '/products/scale-range', [ ProductsController::class, 'getScaleRange' ] )->name( ns()->routeName( 'ns.dashboard.products.scale-range' ) );
    Route::get( '/products/scale-range/create', [ ProductsController::class, 'createScaleRange' ] )->name( ns()->routeName( 'ns.dashboard.products.scale-range.create' ) );
    Route::get( '/products/scale-range/edit/{scaleRange}', [ ProductsController::class, 'editScaleRange' ] )->name( ns()->routeName( 'ns.dashboard.products.scale-range.edit' ) );
} );
