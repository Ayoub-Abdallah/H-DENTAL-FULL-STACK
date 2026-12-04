<?php

use App\Http\Controllers\Dashboard\ProvidersController;
use Illuminate\Support\Facades\Route;

Route::redirect( '/providers', ns()->url( '/dashboard/fournisseurs' ) )->name( ns()->routeName( 'ns.dashboard.providers' ) );
Route::redirect( '/providers/create', ns()->url( '/dashboard/fournisseurs?nouveau=1' ) )->name( ns()->routeName( 'ns.dashboard.providers.create' ) );
Route::get( '/providers/edit/{provider}', [ ProvidersController::class, 'editProvider' ] )->name( ns()->routeName( 'ns.dashboard.providers.edit' ) );
Route::get( '/providers/{provider}/procurements', [ ProvidersController::class, 'listProvidersProcurements' ] )->name( ns()->routeName( 'ns.dashboard.providers.procurements' ) );
Route::get( '/providers/{provider}/products', [ ProvidersController::class, 'listProvidersProducts' ] )->name( ns()->routeName( 'ns.dashboard.providers.products' ) );
