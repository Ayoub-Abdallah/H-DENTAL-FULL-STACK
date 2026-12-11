<?php

namespace App\Http\Middleware;

use App\Services\HDental\AccessSettingsService;
use App\Services\Helper;
use Closure;
use Illuminate\Http\Request;
use Throwable;

/**
 * H Dental: how long a signed-in session lasts is chosen in Paramètres › Connexion & réseau
 * (stay signed in, sign out after inactivity, or sign out when the app/browser closes).
 * Runs before the session starts so that its lifetime and cookie follow the setting.
 */
class ApplySessionPreferencesMiddleware
{
    public function handle( Request $request, Closure $next )
    {
        try {
            if ( Helper::installed() ) {
                config( app( AccessSettingsService::class )->sessionConfig() );
            }
        } catch ( Throwable ) {
            // Never block a request because of this preference: the default session settings apply.
        }

        return $next( $request );
    }
}
