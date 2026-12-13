<?php

namespace App\Services\HDental;

use App\Exceptions\NotAllowedException;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Protection against a wrong clock on the main PC (power cut with a worn BIOS battery: Windows restarts
 * years back). Every numbered document (facture, devis, BL, reçu, achat, document virtuel) and every counter
 * sale goes through assertSane(): a clock behind the last operation saved — or a year before 2026 — stops
 * the operation with a clear message, so no document gets a wrong date or a number of the wrong year.
 *
 * The last time seen is kept in the option hd_clock_last_seen (updated every minute by the scheduler and at
 * each document). When the internet time confirms the clock of the PC, a stored time in the future (clock
 * that was ahead and has been corrected) is reset instead of blocking.
 */
class ClockGuard
{
    public const OPTION = 'hd_clock_last_seen';

    public const TOLERANCE_SECONDS = 600;

    public const MIN_YEAR = 2026;

    public function lastSeen(): ?Carbon
    {
        $value = ns()->option->get( self::OPTION );

        try {
            return $value ? Carbon::parse( $value ) : null;
        } catch ( Throwable ) {
            return null;
        }
    }

    /**
     * Keeps the latest time seen (never goes back).
     */
    public function remember(): void
    {
        $now = Carbon::now();
        $last = $this->lastSeen();

        if ( ! $last || $now->gt( $last ) ) {
            ns()->option->set( self::OPTION, $now->toIso8601String() );
        }
    }

    public function assertSane(): void
    {
        $now = Carbon::now();
        $last = $this->lastSeen();
        $behind = $last && $now->lt( $last->copy()->subSeconds( self::TOLERANCE_SECONDS ) );
        $badYear = (int) $now->format( 'Y' ) < self::MIN_YEAR;

        if ( $behind || $badYear ) {
            $internet = $this->internetTime();

            /**
             * The internet agrees with this PC: the stored time was wrong (clock ahead, since corrected).
             */
            if ( $internet && abs( $internet->diffInSeconds( $now, false ) ) <= self::TOLERANCE_SECONDS && ! $badYear ) {
                ns()->option->set( self::OPTION, $now->toIso8601String() );

                return;
            }

            $format = fn( Carbon $date ) => $date->copy()->setTimezone( config( 'app.timezone' ) )->format( 'd/m/Y H:i' );

            throw new NotAllowedException( sprintf(
                __( 'La date et l\'heure du PC principal sont fausses (%s%s). Opération refusée pour ne pas créer de document mal daté. Corrigez la date et l\'heure de Windows sur le PC principal (Paramètres Windows › Heure et langue › Régler l\'heure automatiquement), puis réessayez.' ),
                $format( $now ),
                $internet ? sprintf( __( ', heure réelle %s' ), $format( $internet ) ) : ( $last ? sprintf( __( ', dernière opération le %s' ), $format( $last ) ) : '' )
            ) );
        }

        $this->remember();
    }

    /**
     * Date header of the online shop (or a well-known site); null without internet.
     */
    public function internetTime(): ?Carbon
    {
        $urls = array_filter( [
            rtrim( (string) ns()->option->get( 'hd_webshop_url' ), '/' ),
            'https://www.google.com',
        ] );

        foreach ( $urls as $url ) {
            try {
                $response = Http::timeout( 4 )->withoutVerifying()->head( $url );
                $date = $response->header( 'Date' );

                if ( $date ) {
                    return Carbon::parse( $date );
                }
            } catch ( Throwable ) {
                continue;
            }
        }

        return null;
    }
}
