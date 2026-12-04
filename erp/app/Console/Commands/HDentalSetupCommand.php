<?php

namespace App\Console\Commands;

use App\Models\CustomerGroup;
use App\Models\HDental\Brand;
use App\Models\PaymentType;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Tax;
use App\Models\TaxGroup;
use App\Models\Unit;
use App\Models\UnitGroup;
use App\Models\User;
use App\Models\UserAttribute;
use App\Services\CustomerService;
use App\Services\HDental\CompanyService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Initial configuration of the platform for H DENTAL PRODUCTS
 * ("Configuration initiale de la société"). Safe to run several times.
 */
class HDentalSetupCommand extends Command
{
    protected $signature = 'hdental:setup {--force-options : Overwrite store options even when already customised}';

    protected $description = 'Configure NexoPOS for H Dental Products (langue, devise, modes de paiement, catalogue de base).';

    public function handle( CompanyService $company, CustomerService $customers ): int
    {
        $admin = User::whereHas( 'roles', fn( $q ) => $q->where( 'namespace', Role::ADMIN ) )->orderBy( 'id' )->first();

        if ( ! $admin instanceof User ) {
            $this->error( 'Aucun administrateur trouvé : installez NexoPOS avant de lancer cette commande.' );

            return self::FAILURE;
        }

        Auth::login( $admin );

        $this->configureOptions( $company );
        $this->configureUsers();
        $this->configurePaymentTypes();
        $this->configureTaxes();
        $this->configureUnits();
        $this->configureCategories();
        $this->configureBrands();
        $this->configureCustomerGroups( $customers );

        $this->info( 'H Dental Products est configuré.' );

        return self::SUCCESS;
    }

    protected function configureOptions( CompanyService $company ): void
    {
        $options = [
            'ns_store_name' => 'H Dental Products',
            'ns_store_language' => 'fr',
            'ns_default_theme' => 'hdental',
            'ns_currency_symbol' => ' DA',
            'ns_currency_iso' => 'DZD',
            'ns_currency_prefered' => 'symbol',
            'ns_currency_position' => 'after',
            'ns_currency_thousand_separator' => ' ',
            'ns_currency_decimal_separator' => ',',
            'ns_currency_precision' => '2',
            'ns_datetime_timezone' => 'Africa/Algiers',
            'ns_datetime_format' => 'd/m/Y H:i',
            'ns_date_format' => 'd/m/Y',
            'ns_orders_allow_partial' => 'yes',
            'ns_orders_allow_incomplete' => 'yes',
            'ns_orders_allow_unpaid' => 'yes',
            'ns_pos_order_types' => [ 'takeaway', 'delivery' ],
            'ns_pos_registers_enabled' => 'no',
            'ns_pos_allow_decimal_quantities' => 'no',
            'ns_pos_unit_price_editable' => 'yes',
            'ns_pos_show_quantity' => 'yes',
            'ns_pos_vat' => 'disabled',
            'ns_invoice_receipt_logo' => '',
            'ns_registration_enabled' => 'no',
        ];

        foreach ( $options as $key => $value ) {
            if ( $this->option( 'force-options' ) || ! in_array( $key, [ 'ns_store_name' ] ) || in_array( ns()->option->get( $key ), [ null, '', 'NexoPOS' ] ) ) {
                ns()->option->set( $key, $value );
            }
        }

        foreach ( $company->defaults() as $key => $value ) {
            if ( ns()->option->get( $key ) === null ) {
                ns()->option->set( $key, $value );
            }
        }

        $this->line( '✔ Options de la boutique (FR, DZD, Africa/Algiers, thème H Dental)' );
    }

    protected function configureUsers(): void
    {
        User::query()->each( function ( User $user ) {
            $attribute = UserAttribute::where( 'user_id', $user->id )->first() ?? new UserAttribute;
            $attribute->user_id = $user->id;
            $attribute->language = 'fr';
            $attribute->theme = 'hdental';
            $attribute->save();
        } );

        $this->line( '✔ Langue et thème des utilisateurs' );
    }

    protected function configurePaymentTypes(): void
    {
        $labels = [
            'cash-payment' => [ 'Espèces', 1, 'Paiement en espèces (dinars algériens).' ],
            'bank-payment' => [ 'Virement bancaire', 2, 'Virement sur le compte bancaire de la société.' ],
            'cheque-payment' => [ 'Chèque', 3, 'Paiement par chèque (indiquer le numéro et la banque).' ],
            'account-payment' => [ 'Compte client', 4, 'Débit du crédit disponible sur le compte du client.' ],
        ];

        foreach ( $labels as $identifier => [ $label, $priority, $description ] ) {
            $type = PaymentType::where( 'identifier', $identifier )->first();

            if ( ! $type instanceof PaymentType ) {
                $type = new PaymentType;
                $type->identifier = $identifier;
                $type->author_id = Auth::id();
                $type->active = true;
                $type->readonly = false;
            }

            $type->label = $label;
            $type->priority = $priority;
            $type->description = $description;
            $type->save();
        }

        $this->line( '✔ Modes de paiement : Espèces, Virement, Chèque' );
    }

    protected function configureTaxes(): void
    {
        $group = TaxGroup::where( 'name', 'TVA Algérie' )->first() ?? new TaxGroup;
        $group->name = 'TVA Algérie';
        $group->description = 'Taux de TVA applicables en Algérie.';
        $group->author_id = $group->author_id ?? Auth::id();
        $group->save();

        foreach ( [ 'TVA 19 %' => 19, 'TVA 9 %' => 9 ] as $name => $rate ) {
            $tax = Tax::where( 'name', $name )->where( 'tax_group_id', $group->id )->first() ?? new Tax;
            $tax->name = $name;
            $tax->rate = $rate;
            $tax->tax_group_id = $group->id;
            $tax->description = $name;
            $tax->author_id = $tax->author_id ?? Auth::id();
            $tax->save();
        }

        $this->line( '✔ Taxes (TVA 19 % / 9 %)' );
    }

    protected function configureUnits(): void
    {
        $group = UnitGroup::where( 'name', 'Conditionnements' )->first() ?? new UnitGroup;
        $group->name = 'Conditionnements';
        $group->description = 'Unités de vente des produits dentaires.';
        $group->author_id = $group->author_id ?? Auth::id();
        $group->save();

        $units = [
            'piece' => 'Pièce',
            'boite' => 'Boîte',
            'paquet' => 'Paquet',
            'flacon' => 'Flacon',
            'seringue' => 'Seringue',
            'kit' => 'Kit',
            'coffret' => 'Coffret',
            'rouleau' => 'Rouleau',
            'sachet' => 'Sachet',
            'tube' => 'Tube',
            'blister' => 'Blister',
            'carton' => 'Carton',
        ];

        foreach ( $units as $identifier => $name ) {
            $unit = Unit::where( 'identifier', $identifier )->first() ?? new Unit;
            $unit->identifier = $identifier;
            $unit->name = $name;
            $unit->group_id = $group->id;
            $unit->value = 1;
            $unit->base_unit = $identifier === 'piece';
            $unit->description = $name;
            $unit->author_id = $unit->author_id ?? Auth::id();
            $unit->save();
        }

        $this->line( '✔ Unités (pièce, boîte, paquet, flacon, seringue, kit...)' );
    }

    protected function configureCategories(): void
    {
        $categories = [
            'Consommables' => 'Compresses, gants, masques, aspirations, gobelets.',
            'Hygiène & Stérilisation' => 'Désinfectants, sachets de stérilisation, indicateurs.',
            'Restauration & Composites' => 'Composites, adhésifs, ciments, CVI.',
            'Endodontie' => 'Limes, cônes, irrigation, obturation canalaire.',
            'Instruments rotatifs' => 'Fraises, contre-angles, turbines.',
            'Instruments manuels' => 'Sondes, miroirs, précelles, excavateurs.',
            'Anesthésie' => 'Cartouches anesthésiques, aiguilles, seringues.',
            'Empreintes' => 'Alginates, silicones, porte-empreintes.',
            'Prothèse & Laboratoire' => 'Résines, plâtres, cires.',
            'Orthodontie' => 'Brackets, fils, élastiques.',
            'Prophylaxie' => 'Pâtes prophylactiques, fluor, brossettes.',
            'Équipements' => 'Petits équipements et appareils.',
        ];

        foreach ( $categories as $name => $description ) {
            $category = ProductCategory::where( 'name', $name )->first() ?? new ProductCategory;
            $category->name = $name;
            $category->description = $description;
            $category->displays_on_pos = true;
            $category->author_id = $category->author_id ?? Auth::id();
            $category->save();
        }

        $this->line( '✔ Catégories dentaires' );
    }

    protected function configureBrands(): void
    {
        $brands = [
            '3M ESPE' => 'États-Unis',
            'Dentsply Sirona' => 'États-Unis',
            'GC Corporation' => 'Japon',
            'Ivoclar Vivadent' => 'Liechtenstein',
            'Septodont' => 'France',
            'Kerr' => 'États-Unis',
            'Coltene' => 'Suisse',
            'Mani' => 'Japon',
            'Komet' => 'Allemagne',
            'VOCO' => 'Allemagne',
            'Zhermack' => 'Italie',
            'Hu-Friedy' => 'États-Unis',
            'Medicom' => 'Canada',
            'Anios' => 'France',
        ];

        foreach ( $brands as $name => $country ) {
            Brand::firstOrCreate( [ 'name' => $name ], [ 'country' => $country, 'author_id' => Auth::id() ] );
        }

        $this->line( '✔ Marques' );
    }

    protected function configureCustomerGroups( CustomerService $customers ): void
    {
        $groups = [
            'Dentistes' => 'Chirurgiens-dentistes exerçant en cabinet individuel.',
            'Cabinets dentaires' => 'Cabinets de groupe et centres dentaires.',
            'Cliniques' => 'Cliniques dentaires et établissements de santé.',
            'Laboratoires' => 'Laboratoires de prothèse dentaire.',
            'Particuliers' => 'Ventes au comptoir.',
        ];

        foreach ( $groups as $name => $description ) {
            $group = CustomerGroup::where( 'name', $name )->first() ?? new CustomerGroup;
            $group->name = $name;
            $group->description = $description;
            $group->minimal_credit_payment = $group->minimal_credit_payment ?? 0;
            $group->author_id = $group->author_id ?? Auth::id();
            $group->save();
        }

        /**
         * Default walk-in customer used by the POS.
         */
        $walkIn = \App\Models\Customer::where( 'email', 'comptoir@hdentalproducts.dz' )->first();

        if ( ! $walkIn ) {
            $result = $customers->create( [
                'first_name' => 'Client',
                'last_name' => 'Comptoir',
                'username' => 'client-comptoir',
                'email' => 'comptoir@hdentalproducts.dz',
                'password' => bcrypt( Str::random( 32 ) ),
                'group_id' => CustomerGroup::where( 'name', 'Particuliers' )->value( 'id' ),
                'address' => [],
            ] );
            $walkIn = $result[ 'data' ][ 'customer' ];
        }

        ns()->option->set( 'ns_customers_default', $walkIn->id );

        $this->line( '✔ Types de clients et client comptoir' );
    }
}
