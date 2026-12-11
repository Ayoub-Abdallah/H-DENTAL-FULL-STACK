<?php

/**
 * H Dental Products settings coming from the environment.
 */
return [
    /**
     * True when the POS runs inside the Windows application (written by desktop/services.js).
     */
    'desktop' => (bool) env( 'HDENTAL_DESKTOP', false ),

    /**
     * Port other PCs of the shop network use to open the POS.
     */
    'http_port' => (int) env( 'HDENTAL_HTTP_PORT', 0 ),

    /**
     * Network state written every minute by the Windows application (addresses, firewall rule).
     * Defaults to network.json next to the storage folder (C:\ProgramData\H Dental POS).
     */
    'network_state_file' => env( 'HDENTAL_NETWORK_STATE_FILE' ),
];
