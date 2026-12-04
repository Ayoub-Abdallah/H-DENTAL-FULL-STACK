<?php

namespace App\Services\HDental\Assistant;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Throwable;

/**
 * Configuration of the AI assistant, stored as options. Secrets (API keys,
 * WhatsApp token and app secret) are encrypted with the application key.
 */
class AssistantSettings
{
    /**
     * @var array<int, string>
     */
    protected array $secrets = [ 'api_key', 'wa_access_token', 'wa_app_secret' ];

    /**
     * @return array<string, mixed>
     */
    public function defaults(): array
    {
        return [
            'enabled' => false,
            'model' => GeminiClient::DEFAULT_MODEL,
            'temperature' => 0.4,
            'max_tokens' => 1024,
            'history_size' => 16,
            'name' => 'Lina',
            'role' => 'conseillère commerciale de H Dental Products',
            'tone' => 'professionnel, chaleureux et concis',
            'greeting' => "Bonjour 👋 Je suis Lina, l'assistante de H Dental Products. Je peux vous aider à trouver un produit, vérifier sa disponibilité ou préparer votre commande.",
            'instructions' => "Réponds en 2 à 5 phrases. Propose toujours le produit le plus adapté puis une alternative si elle existe. Termine par une question utile (quantité, livraison…).",
            'shop_info' => "Livraison dans les 58 wilayas, en 24 à 72 h selon la wilaya après confirmation de la commande par téléphone. Frais de livraison selon la wilaya, confirmés par le conseiller. Paiement à la livraison ou par virement / CCP. Les prix sont en dinars algériens (DA), TTC.",
            'forbidden_topics' => "Diagnostics médicaux, posologie pour un patient, prix de la concurrence, politique.",
            'handoff_message' => "Je transmets votre demande à un conseiller H Dental, il vous répond très vite.",
            'offline_message' => "Merci pour votre message. Un conseiller H Dental vous répond dès que possible.",
            'allow_orders' => true,
            'show_prices' => true,
            'show_stock' => true,
            'widget_enabled' => true,
            'widget_key' => '',
            'widget_origins' => '',
            'widget_color' => '#0f5ffd',
            'widget_position' => 'right',
            'widget_title' => 'Assistance H Dental',
            'widget_subtitle' => 'Réponse immédiate, 7j/7',
            'product_url_template' => '',
            'wa_enabled' => false,
            'wa_phone_number_id' => '',
            'wa_business_account_id' => '',
            'wa_verify_token' => '',
            'wa_graph_version' => 'v21.0',
            'wa_display_phone' => '',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        $values = [];

        foreach ( $this->defaults() as $key => $default ) {
            $stored = ns()->option->get( 'hd_ai_' . $key );
            $values[ $key ] = $stored === null || $stored === '' ? $default : $this->cast( $stored, $default );
        }

        if ( empty( $values[ 'widget_key' ] ) ) {
            $values[ 'widget_key' ] = 'hdw_' . Str::random( 32 );
            ns()->option->set( 'hd_ai_widget_key', $values[ 'widget_key' ] );
        }

        if ( empty( $values[ 'wa_verify_token' ] ) ) {
            $values[ 'wa_verify_token' ] = Str::random( 40 );
            ns()->option->set( 'hd_ai_wa_verify_token', $values[ 'wa_verify_token' ] );
        }

        return $values;
    }

    public function get( string $key ): mixed
    {
        if ( in_array( $key, $this->secrets ) ) {
            return $this->secret( $key );
        }

        return $this->all()[ $key ] ?? null;
    }

    /**
     * Values safe to send to the browser: secrets are replaced by a hint.
     *
     * @return array<string, mixed>
     */
    public function forAdmin(): array
    {
        $values = $this->all();

        foreach ( $this->secrets as $key ) {
            $secret = $this->secret( $key );
            $values[ 'has_' . $key ] = $secret !== '';
            $values[ $key . '_hint' ] = $secret !== '' ? '••••' . substr( $secret, -4 ) : '';
        }

        return $values;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function save( array $data ): void
    {
        foreach ( $this->defaults() as $key => $default ) {
            if ( ! array_key_exists( $key, $data ) || in_array( $key, [ 'widget_key', 'wa_verify_token' ] ) ) {
                continue;
            }

            $value = $data[ $key ];

            if ( is_bool( $default ) ) {
                $value = $value ? 'yes' : 'no';
            }

            ns()->option->set( 'hd_ai_' . $key, is_scalar( $value ) || $value === null ? (string) ( $value ?? '' ) : json_encode( $value ) );
        }

        foreach ( $this->secrets as $key ) {
            if ( ! empty( $data[ $key ] ) ) {
                ns()->option->set( 'hd_ai_' . $key, Crypt::encryptString( trim( (string) $data[ $key ] ) ) );
            }

            if ( ! empty( $data[ 'clear_' . $key ] ) ) {
                ns()->option->set( 'hd_ai_' . $key, '' );
            }
        }
    }

    public function regenerate( string $key ): string
    {
        $value = $key === 'widget_key' ? 'hdw_' . Str::random( 32 ) : Str::random( 40 );
        ns()->option->set( 'hd_ai_' . $key, $value );

        return $value;
    }

    public function secret( string $key ): string
    {
        $stored = ns()->option->get( 'hd_ai_' . $key );

        if ( empty( $stored ) ) {
            return '';
        }

        try {
            return Crypt::decryptString( $stored );
        } catch ( Throwable ) {
            return '';
        }
    }

    public function isReady(): bool
    {
        return $this->get( 'enabled' ) && $this->secret( 'api_key' ) !== '';
    }

    /**
     * @return array<int, string>
     */
    public function allowedOrigins(): array
    {
        return collect( preg_split( '/[\s,]+/', (string) $this->get( 'widget_origins' ) ) )
            ->map( fn( $origin ) => rtrim( strtolower( trim( $origin ) ), '/' ) )
            ->filter()
            ->values()
            ->toArray();
    }

    protected function cast( mixed $stored, mixed $default ): mixed
    {
        return match ( true ) {
            is_bool( $default ) => in_array( $stored, [ 'yes', '1', 1, true, 'true' ], true ),
            is_int( $default ) => (int) $stored,
            is_float( $default ) => (float) $stored,
            default => $stored,
        };
    }
}
