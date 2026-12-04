<?php

namespace App\Listeners;

use App\Events\RenderFooterEvent;
use Carbon\Carbon;

class RenderFooterEventListener
{
    public function handle( RenderFooterEvent $event )
    {
        /**
         * H Dental Products: telemetry to my.nexopos.com is opt-in.
         */
        if ( ns()->option->get( 'ns_telemetry_enabled', 'no' ) !== 'yes' ) {
            return;
        }

        $lastSent = ns()->option->get( 'ns_telemetry_last_sent' );
        $needsSend = empty( $lastSent ) || Carbon::parse( $lastSent )->diffInHours( now() ) >= 24;

        if ( $needsSend ) {
            $event->output->addView( 'common.telemetry-script' );
        }
    }
}
