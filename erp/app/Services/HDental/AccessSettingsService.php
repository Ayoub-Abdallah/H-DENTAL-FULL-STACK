<?php

namespace App\Services\HDental;

use App\Exceptions\NotAllowedException;
use Illuminate\Http\Request;

/**
 * Connexion & réseau: how long sessions last, and how the other PCs of the shop network open the POS.
 */
class AccessSettingsService
{
    const MODE_STAY = 'stay';

    const MODE_INACTIVITY = 'inactivity';

    const MODE_CLOSE = 'close';

    /**
     * A session that "never closes" lasts one year without activity.
     */
    const STAY_MINUTES = 525600;

    /**
     * @return array{mode: string, minutes: int}
     */
    public function session(): array
    {
        $mode = (string) ns()->option->get( 'hd_session_mode', self::MODE_INACTIVITY );

        return [
            'mode' => in_array( $mode, [ self::MODE_STAY, self::MODE_INACTIVITY, self::MODE_CLOSE ], true ) ? $mode : self::MODE_INACTIVITY,
            'minutes' => max( 5, min( 1440, (int) ns()->option->get( 'hd_session_minutes', 120 ) ?: 120 ) ),
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function saveSession( array $data ): void
    {
        $mode = (string) ( $data[ 'mode' ] ?? '' );

        if ( ! in_array( $mode, [ self::MODE_STAY, self::MODE_INACTIVITY, self::MODE_CLOSE ], true ) ) {
            throw new NotAllowedException( __( 'Choix de session invalide.' ) );
        }

        ns()->option->set( 'hd_session_mode', $mode );
        ns()->option->set( 'hd_session_minutes', (string) max( 5, min( 1440, (int) ( $data[ 'minutes' ] ?? 120 ) ) ) );
    }

    /**
     * Laravel session settings for the chosen behaviour.
     *
     * @return array<string, mixed>
     */
    public function sessionConfig(): array
    {
        $session = $this->session();

        return match ( $session[ 'mode' ] ) {
            self::MODE_STAY => [ 'session.lifetime' => self::STAY_MINUTES, 'session.expire_on_close' => false ],
            self::MODE_CLOSE => [ 'session.lifetime' => $session[ 'minutes' ], 'session.expire_on_close' => true ],
            default => [ 'session.lifetime' => $session[ 'minutes' ], 'session.expire_on_close' => false ],
        };
    }

    /**
     * How the other PCs and tablets open the POS: addresses, firewall state (Windows application),
     * or the server mode (Docker / hosting).
     *
     * @return array<string, mixed>
     */
    public function network( Request $request ): array
    {
        $desktop = (bool) config( 'hdental.desktop' );
        $port = (int) ( config( 'hdental.http_port' ) ?: $request->getPort() );
        $state = $this->desktopState();
        $current = $request->getSchemeAndHttpHost();
        $addresses = collect( $state[ 'addresses' ] ?? [] )->values();

        if ( $addresses->isEmpty() && ! $this->isLoopback( $request->getHost() ) ) {
            $addresses = collect( [ $current ] );
        }

        return [
            'desktop' => $desktop,
            'port' => $port,
            'hostname' => $state[ 'hostname' ] ?? ( $desktop ? gethostname() : null ),
            'addresses' => $addresses->unique()->values()->toArray(),
            'lan' => $state[ 'lan' ] ?? $addresses->first( fn( $address ) => (bool) preg_match( '#//(10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.)#', (string) $address ) ),
            'current' => $current,
            'opened_locally' => $this->isLoopback( $request->getHost() ),
            'firewall' => $state[ 'firewall' ] ?? 'unknown',
            'checked_at' => $state[ 'checked_at' ] ?? null,
            'session' => $this->session(),
        ];
    }

    /**
     * Written every minute by the Windows application (network addresses, firewall rule).
     *
     * @return array<string, mixed>
     */
    protected function desktopState(): array
    {
        $file = config( 'hdental.network_state_file' ) ?: dirname( storage_path() ) . DIRECTORY_SEPARATOR . 'network.json';

        if ( ! is_file( $file ) ) {
            return [];
        }

        $state = json_decode( (string) file_get_contents( $file ), true );

        return is_array( $state ) ? $state : [];
    }

    protected function isLoopback( string $host ): bool
    {
        return in_array( strtolower( $host ), [ 'localhost', '127.0.0.1', '::1', '[::1]' ], true );
    }
}
