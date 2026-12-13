<?php

namespace App\Services\HDental;

/**
 * Which application is talking to the POS: the regular one (blue) or the virtual edition (red app of the
 * staff, which sends « X-HDental-Edition: virtuel » with every request).
 */
class Edition
{
    public static function isVirtual(): bool
    {
        $request = request();

        if ( ! $request ) {
            return false;
        }

        return strtolower( (string) $request->header( 'X-HDental-Edition' ) ) === 'virtuel'
            || str_contains( (string) $request->userAgent(), 'HDentalVirtuel' );
    }
}
