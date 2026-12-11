<?php

namespace App\Http\Controllers\Dashboard\HDental;

use App\Http\Controllers\DashboardController;
use App\Services\HDental\AccessSettingsService;
use App\Services\HDental\ActivityLogger;
use Illuminate\Http\Request;

/**
 * Paramètres › Connexion & réseau: session length and access from the other PCs of the shop network.
 */
class AccessController extends DashboardController
{
    use Concerns;

    public function __construct( protected AccessSettingsService $access, protected ActivityLogger $logger )
    {
        // ...
    }

    public function index( Request $request )
    {
        return $this->access->network( $request );
    }

    public function saveSession( Request $request )
    {
        $data = $request->validate( [
            'mode' => 'required|in:stay,inactivity,close',
            'minutes' => 'nullable|integer|min:5|max:1440',
        ], [
            'minutes.min' => __( 'La durée d\'inactivité doit être d\'au moins 5 minutes.' ),
            'minutes.max' => __( 'La durée d\'inactivité ne peut pas dépasser 24 heures (1440 minutes).' ),
        ] );

        $this->access->saveSession( $data );

        $labels = [
            AccessSettingsService::MODE_STAY => __( 'les utilisateurs restent connectés' ),
            AccessSettingsService::MODE_INACTIVITY => sprintf( __( 'déconnexion après %d minutes d\'inactivité' ), $this->access->session()[ 'minutes' ] ),
            AccessSettingsService::MODE_CLOSE => __( 'déconnexion à la fermeture de l\'application ou du navigateur' ),
        ];
        $this->logger->log( 'updated', 'settings', sprintf( __( 'Sessions : %s' ), $labels[ $data[ 'mode' ] ] ) );

        return $this->success( __( 'Réglage des sessions enregistré : il s\'applique à chaque poste dès sa prochaine action.' ), $this->access->session() );
    }
}
