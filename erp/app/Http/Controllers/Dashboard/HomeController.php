<?php

/**
 * NexoPOS Controller
 *
 * @since  1.0
 **/

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;

class HomeController extends DashboardController
{
    /**
     * H Dental Products: the root URL opens the platform directly —
     * the dashboard when signed in, the H Dental sign-in page otherwise.
     */
    public function welcome()
    {
        if ( ! \App\Services\Helper::installed() ) {
            return View::make( 'welcome', [
                'title' => sprintf(
                    __( 'Welcome — %s' ),
                    ns()->option->get( 'ns_store_name', 'NexoPOS ' . config( 'nexopos.version' ) )
                ),
            ] );
        }

        return Auth::check()
            ? redirect( ns()->url( '/dashboard' ) )
            : redirect( ns()->route( 'ns.login' ) );
    }
}
