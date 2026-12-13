<?php

namespace App\Services\HDental;

/**
 * Company identity & document settings for H Dental Products.
 * Values are stored in NexoPOS options (prefixed "hd_").
 */
class CompanyService
{
    /**
     * Legal identifiers printed on BL and factures until the real ones are
     * typed in Paramètres › Société (same format as the real numbers).
     */
    public const PLACEHOLDER_RC = '00/00-0000000 B 00';

    public const PLACEHOLDER_NIF = '000000000000000';

    public const PLACEHOLDER_NIS = '000000000000000';

    public const PLACEHOLDER_AI = '00000000000';

    /**
     * @return array<string, mixed>
     */
    public function defaults(): array
    {
        return [
            'hd_company_name' => 'H DENTAL PRODUCTS',
            'hd_company_activity' => 'Importation & distribution de produits dentaires',
            'hd_company_address' => '',
            'hd_company_city' => '',
            'hd_company_phone' => '',
            'hd_company_phone2' => '',
            'hd_company_email' => '',
            'hd_company_website' => '',
            'hd_company_nif' => self::PLACEHOLDER_NIF,
            'hd_company_rc' => self::PLACEHOLDER_RC,
            'hd_company_nis' => self::PLACEHOLDER_NIS,
            'hd_company_ai' => self::PLACEHOLDER_AI,
            'hd_company_legal_form' => '',
            'hd_company_capital' => '',
            'hd_company_agrement' => '',
            'hd_company_rib' => '',
            'hd_company_bank' => '',
            'hd_company_ccp' => '',
            'hd_company_logo' => '',
            'hd_app_logo' => '',
            'hd_tva_rate' => 19,
            'hd_tva_invoices' => 'yes',
            'hd_tva_quotes' => 'yes',
            'hd_tva_delivery' => 'no',
            'hd_tva_pos' => 'no',
            'hd_quote_validity_days' => 30,
            'hd_invoice_due_days' => 30,
            'hd_low_stock_default' => 10,
            'hd_expiry_alert_days' => 90,
            'hd_max_seller_discount' => 10,
            'hd_quote_terms' => 'Devis valable 30 jours à compter de sa date d\'émission. Prix en dinars algériens.',
            'hd_invoice_terms' => 'Paiement à réception de facture, sauf accord préalable.',
            'hd_proforma_terms' => 'Facture proforma : document sans valeur comptable, ne vaut pas facture. Prix valables jusqu\'à la date indiquée, sous réserve de disponibilité.',
            'hd_delivery_terms' => 'Le client reconnaît avoir reçu la marchandise ci-dessus en bon état, sauf réserves mentionnées ci-dessous.',
            'hd_documents_footer' => '',
            'hd_prefix_quote' => 'DEV',
            'hd_prefix_delivery' => 'BL',
            'hd_prefix_invoice' => 'FAC',
            'hd_prefix_purchase' => 'CMD',
            'hd_prefix_reception' => 'BR',
            'hd_prefix_receipt' => 'REC',
            'hd_prefix_return' => 'RET',
            'hd_prefix_virtual_invoice' => 'FV',
            'hd_prefix_virtual_delivery' => 'BLV',
        ];
    }

    public function get( string $key, mixed $default = null ): mixed
    {
        $value = ns()->option->get( $key );

        if ( $value === null || $value === '' ) {
            return $default ?? ( $this->defaults()[ $key ] ?? null );
        }

        return $value;
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return collect( $this->defaults() )
            ->mapWithKeys( fn( $default, $key ) => [ $key => $this->get( $key, $default ) ] )
            ->toArray();
    }

    /**
     * @param array<string, mixed> $values
     */
    public function save( array $values ): void
    {
        foreach ( array_keys( $this->defaults() ) as $key ) {
            if ( array_key_exists( $key, $values ) ) {
                ns()->option->set( $key, $values[ $key ] ?? '' );
            }
        }
    }

    /**
     * Logo of the application (sidebar, sign-in page, favicon).
     */
    public function appLogo(): string
    {
        return $this->get( 'hd_app_logo' ) ?: asset( 'images/hdental/logo-h.png' );
    }

    public function tvaRate(): float
    {
        return max( 0, (float) $this->get( 'hd_tva_rate', 19 ) );
    }

    /**
     * Legal identifiers still holding the placeholder format.
     *
     * @return array<int, string>
     */
    public function placeholderLegalIds(): array
    {
        $placeholders = [
            'RC' => [ 'hd_company_rc', self::PLACEHOLDER_RC ],
            'NIF' => [ 'hd_company_nif', self::PLACEHOLDER_NIF ],
            'NIS' => [ 'hd_company_nis', self::PLACEHOLDER_NIS ],
            'AI' => [ 'hd_company_ai', self::PLACEHOLDER_AI ],
        ];

        return collect( $placeholders )
            ->filter( fn( $entry ) => trim( (string) $this->get( $entry[ 0 ] ) ) === $entry[ 1 ] )
            ->keys()
            ->values()
            ->toArray();
    }

    /**
     * Data used by every PDF document header/footer.
     *
     * @return array<string, mixed>
     */
    public function identity(): array
    {
        $logo = $this->get( 'hd_company_logo' ) ?: ns()->option->get( 'ns_store_square_logo' );

        return [
            'name' => $this->get( 'hd_company_name' ),
            'activity' => $this->get( 'hd_company_activity' ),
            'address' => $this->get( 'hd_company_address' ),
            'city' => $this->get( 'hd_company_city' ),
            'phone' => $this->get( 'hd_company_phone' ),
            'phone2' => $this->get( 'hd_company_phone2' ),
            'email' => $this->get( 'hd_company_email' ),
            'website' => $this->get( 'hd_company_website' ),
            'nif' => $this->get( 'hd_company_nif' ),
            'rc' => $this->get( 'hd_company_rc' ),
            'nis' => $this->get( 'hd_company_nis' ),
            'ai' => $this->get( 'hd_company_ai' ),
            'legal_form' => $this->get( 'hd_company_legal_form' ),
            'capital' => $this->get( 'hd_company_capital' ),
            'agrement' => $this->get( 'hd_company_agrement' ),
            'rib' => $this->get( 'hd_company_rib' ),
            'bank' => $this->get( 'hd_company_bank' ),
            'ccp' => $this->get( 'hd_company_ccp' ),
            'logo' => $logo,
            'footer' => $this->get( 'hd_documents_footer' ),
        ];
    }
}
