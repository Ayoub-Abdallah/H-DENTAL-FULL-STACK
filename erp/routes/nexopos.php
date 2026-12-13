<?php

use App\Http\Controllers\DashboardController;
use App\Http\Middleware\NsRestrictMiddleware;
use Illuminate\Support\Facades\Route;

// read.dashboard is checked in home(): the staff of the virtual edition go to their documents instead.
Route::get( '', [ DashboardController::class, 'home' ] )->name( ns()->routeName( 'ns.dashboard.home' ) );

include dirname( __FILE__ ) . '/web/orders.php';
include dirname( __FILE__ ) . '/web/medias.php';
include dirname( __FILE__ ) . '/web/customers.php';
include dirname( __FILE__ ) . '/web/cash-registers.php';
include dirname( __FILE__ ) . '/web/procurements.php';
include dirname( __FILE__ ) . '/web/providers.php';
include dirname( __FILE__ ) . '/web/settings.php';
include dirname( __FILE__ ) . '/web/transactions.php';
include dirname( __FILE__ ) . '/web/products.php';
include dirname( __FILE__ ) . '/web/taxes.php';
include dirname( __FILE__ ) . '/web/units.php';
include dirname( __FILE__ ) . '/web/reports.php';
include dirname( __FILE__ ) . '/web/oauth.php';
include dirname( __FILE__ ) . '/web/hdental.php';
