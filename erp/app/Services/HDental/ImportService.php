<?php

namespace App\Services\HDental;

use App\Exceptions\NotAllowedException;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\HDental\Brand;
use App\Models\HDental\CustomerProfile;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Provider;
use App\Models\Unit;
use App\Models\UnitGroup;
use App\Services\CustomerService;
use App\Services\MediaService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use ZipArchive;

/**
 * Import Excel (produits avec photos, catégories, clients, fournisseurs).
 *
 * 1. The user downloads the template of the list (headers + help sheet with the allowed values).
 * 2. The filled file (and, for products, an optional ZIP of photos) is analysed: every row is checked
 *    and nothing is written. The result lists each row as new / update / error with its messages.
 * 3. Only a file without errors can be imported; the import runs again the same checks and writes
 *    everything in one transaction (all or nothing).
 *
 * Photos of products: a picture placed on the row in Excel (Insertion › Images, « sur les cellules »),
 * a file name of the ZIP in the « Photo » column, or an http(s) address.
 */
class ImportService
{
    public const TYPES = [ 'products', 'categories', 'customers', 'providers' ];

    protected const MAX_ROWS = 5000;

    /**
     * Images extracted from the sheet / ZIP during an analysis, by row number.
     *
     * @var array<int, array<int, string>>
     */
    protected array $rowImages = [];

    /**
     * @var array<string, string> lower-case file name => path
     */
    protected array $zipImages = [];

    public function __construct(
        protected ProductAdminService $products,
        protected ActivityLogger $logger,
    ) {
        // ...
    }

    /**
     * Columns of each list: key => [label, required, help, example].
     *
     * @return array<string, array{0: string, 1: bool, 2: string, 3: string}>
     */
    public function columns( string $type ): array
    {
        return match ( $type ) {
            'products' => [
                'name' => [ 'Désignation', true, 'Nom du produit tel qu\'il apparaît sur les documents.', 'Gants nitrile taille M (100 pcs)' ],
                'sku' => [ 'Référence', false, 'Si la référence existe déjà, le produit est mis à jour. Vide : une référence HD-xxxx est créée.', 'HD-0201' ],
                'barcode' => [ 'Code-barres', false, 'EAN-13 ou autre. Vide : un code-barres est créé.', '6130000000001' ],
                'category' => [ 'Catégorie', true, 'Nom de la catégorie (créée si elle n\'existe pas).', 'Hygiène & protection' ],
                'brand' => [ 'Marque', false, 'Nom de la marque (créée si elle n\'existe pas).', 'Medicom' ],
                'unit' => [ 'Unité', false, 'Unité de vente (voir l\'onglet Aide). Vide : unité de base.', 'Boîte' ],
                'wholesale_price' => [ 'Prix de gros', true, 'Prix comptoir HT en DA (devis, BL, factures, caisse).', '2800' ],
                'retail_price' => [ 'Prix de détail', false, 'Prix boutique en ligne en DA. Vide : même prix que le prix de gros.', '3200' ],
                'cost' => [ 'Prix d\'achat', false, 'Coût d\'achat unitaire en DA.', '2100' ],
                'opening_stock' => [ 'Stock initial', false, 'Quantité en stock (nouveaux produits seulement).', '50' ],
                'low_quantity' => [ 'Seuil d\'alerte', false, 'Alerte de stock bas.', '10' ],
                'stock_management' => [ 'Gérer le stock', false, 'Oui / Non (Oui par défaut).', 'Oui' ],
                'expires' => [ 'Péremption', false, 'Oui si le produit a une date de péremption (Non par défaut).', 'Non' ],
                'status' => [ 'Actif', false, 'Oui / Non (Oui par défaut).', 'Oui' ],
                'description' => [ 'Description', false, 'Texte libre.', 'Gants d\'examen non poudrés.' ],
                'image' => [ 'Photo', false, 'Nom du fichier dans le ZIP de photos, ou adresse https://… Une image collée sur la ligne dans Excel est aussi prise.', 'gants-nitrile-m.jpg' ],
            ],
            'categories' => [
                'name' => [ 'Nom', true, 'Nom de la catégorie. Si elle existe déjà, elle est mise à jour.', 'Hygiène & protection' ],
                'parent' => [ 'Catégorie parente', false, 'Nom de la catégorie parente (dans le fichier ou déjà existante).', '' ],
                'description' => [ 'Description', false, 'Texte libre.', 'Gants, masques, désinfection' ],
                'displays_on_pos' => [ 'Visible à la caisse', false, 'Oui / Non (Oui par défaut).', 'Oui' ],
            ],
            'customers' => [
                'first_name' => [ 'Nom', true, 'Nom du client ou du cabinet.', 'Cabinet Dr Benali' ],
                'last_name' => [ 'Prénom', false, '', 'Karim' ],
                'company_name' => [ 'Société', false, 'Raison sociale.', 'SARL Dental Plus' ],
                'phone' => [ 'Téléphone', false, 'Un client avec le même téléphone ou e-mail est mis à jour.', '0550123456' ],
                'email' => [ 'E-mail', false, '', 'cabinet.benali@gmail.com' ],
                'group' => [ 'Groupe', false, 'Nom d\'un groupe de clients existant (voir Aide).', '' ],
                'address' => [ 'Adresse', false, '', '12 rue Didouche Mourad' ],
                'city' => [ 'Ville', false, '', 'Alger' ],
                'rc' => [ 'RC', false, 'Registre du commerce.', '' ],
                'nif' => [ 'NIF', false, '', '' ],
                'nis' => [ 'NIS', false, '', '' ],
                'ai' => [ 'AI', false, 'Article d\'imposition.', '' ],
                'credit_limit_amount' => [ 'Plafond de crédit', false, 'En DA (0 = sans plafond).', '0' ],
                'payment_terms_days' => [ 'Délai de paiement (jours)', false, '', '30' ],
                'notes' => [ 'Notes', false, '', '' ],
            ],
            'providers' => [
                'first_name' => [ 'Nom', true, 'Nom du fournisseur. S\'il existe déjà, il est mis à jour.', 'Dentsply Algérie' ],
                'last_name' => [ 'Contact', false, 'Personne à contacter.', 'M. Haddad' ],
                'phone' => [ 'Téléphone', false, '', '021 00 00 00' ],
                'email' => [ 'E-mail', false, '', 'contact@fournisseur.dz' ],
                'address_1' => [ 'Adresse', false, '', 'Zone industrielle, Rouiba' ],
                'address_2' => [ 'Adresse (suite)', false, '', '' ],
                'description' => [ 'Notes', false, '', '' ],
            ],
            default => throw new NotAllowedException( __( 'Type d\'import inconnu.' ) ),
        };
    }

    public function label( string $type ): string
    {
        return [
            'products' => 'Produits',
            'categories' => 'Catégories',
            'customers' => 'Clients',
            'providers' => 'Fournisseurs',
        ][ $type ] ?? $type;
    }

    // ------------------------------------------------------------------ template

    /**
     * Excel template: sheet « Données » (headers only, required ones in bold blue) and sheet « Aide »
     * (what each column expects, an example row, the allowed values).
     */
    public function template( string $type ): string
    {
        $columns = $this->columns( $type );
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle( 'Données' );

        $index = 1;
        foreach ( $columns as $key => [ $label, $required, $help ] ) {
            $cell = Coordinate::stringFromColumnIndex( $index ) . '1';
            $sheet->setCellValue( $cell, $label . ( $required ? ' *' : '' ) );
            $sheet->getStyle( $cell )->getFont()->setBold( true )->getColor()->setRGB( $required ? 'FFFFFF' : '0A0E45' );
            $sheet->getStyle( $cell )->getFill()->setFillType( Fill::FILL_SOLID )->getStartColor()->setRGB( $required ? '0F5FFD' : 'DCE7FF' );
            $sheet->getColumnDimensionByColumn( $index )->setWidth( max( 14, min( 40, mb_strlen( $label ) + 6 ) ) );

            if ( $help !== '' ) {
                $sheet->getComment( $cell )->getText()->createTextRun( $help );
            }

            if ( $this->isYesNo( $key ) ) {
                $column = Coordinate::stringFromColumnIndex( $index );
                $validation = $sheet->getCell( $column . '2' )->getDataValidation();
                $validation->setType( DataValidation::TYPE_LIST )->setAllowBlank( true )->setShowDropDown( true )->setFormula1( '"Oui,Non"' );
                $sheet->setDataValidation( $column . '2:' . $column . ( self::MAX_ROWS + 1 ), clone $validation );
            }

            $index++;
        }

        $sheet->freezePane( 'A2' );
        $sheet->getRowDimension( 1 )->setRowHeight( 22 );

        $help = $spreadsheet->createSheet();
        $help->setTitle( 'Aide' );
        $help->setCellValue( 'A1', 'Import ' . $this->label( $type ) . ' — H Dental POS' );
        $help->getStyle( 'A1' )->getFont()->setBold( true )->setSize( 14 );
        $help->setCellValue( 'A2', 'Remplissez l\'onglet « Données » à partir de la ligne 2 (une ligne par élément). Les colonnes marquées * sont obligatoires. Le fichier est vérifié avant tout enregistrement.' );
        $help->setCellValue( 'A4', 'Colonne' );
        $help->setCellValue( 'B4', 'Obligatoire' );
        $help->setCellValue( 'C4', 'Contenu' );
        $help->setCellValue( 'D4', 'Exemple' );
        $help->getStyle( 'A4:D4' )->getFont()->setBold( true );

        $row = 5;
        foreach ( $columns as [ $label, $required, $text, $example ] ) {
            $help->setCellValue( 'A' . $row, $label );
            $help->setCellValue( 'B' . $row, $required ? 'Oui' : '' );
            $help->setCellValue( 'C' . $row, $text );
            $help->setCellValueExplicit( 'D' . $row, $example, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING );
            $row++;
        }

        $row++;
        foreach ( $this->allowedValues( $type ) as $title => $values ) {
            $help->setCellValue( 'A' . $row, $title );
            $help->getStyle( 'A' . $row )->getFont()->setBold( true );
            $help->setCellValue( 'C' . $row, $values ?: '—' );
            $row++;
        }

        if ( $type === 'products' ) {
            $row++;
            $help->setCellValue( 'A' . $row, 'Photos' );
            $help->getStyle( 'A' . $row )->getFont()->setBold( true );
            $help->setCellValue( 'C' . $row, 'Trois façons : 1) collez la photo sur la ligne du produit (Insertion › Images ; laissez-la sur les cellules, pas « dans la cellule ») ; 2) mettez les photos dans un fichier ZIP et écrivez le nom du fichier (ex. gants.jpg) dans la colonne Photo ; 3) écrivez une adresse https://… de la photo.' );
        }

        $help->getColumnDimension( 'A' )->setWidth( 26 );
        $help->getColumnDimension( 'B' )->setWidth( 12 );
        $help->getColumnDimension( 'C' )->setWidth( 90 );
        $help->getColumnDimension( 'D' )->setWidth( 34 );
        $help->getStyle( 'C1:C' . $row )->getAlignment()->setWrapText( true );

        $spreadsheet->setActiveSheetIndex( 0 );

        $file = $this->workDir( 'templates' ) . DIRECTORY_SEPARATOR . 'modele-' . Str::slug( $this->label( $type ) ) . '.xlsx';
        IOFactory::createWriter( $spreadsheet, 'Xlsx' )->save( $file );

        return $file;
    }

    /**
     * @return array<string, string>
     */
    protected function allowedValues( string $type ): array
    {
        return match ( $type ) {
            'products' => [
                'Catégories existantes' => ProductCategory::orderBy( 'name' )->pluck( 'name' )->implode( ' · ' ),
                'Marques existantes' => Brand::orderBy( 'name' )->pluck( 'name' )->implode( ' · ' ),
                'Unités' => $this->unitGroup()?->units()->orderBy( 'value' )->pluck( 'name' )->implode( ' · ' ) ?? '',
            ],
            'categories' => [ 'Catégories existantes' => ProductCategory::orderBy( 'name' )->pluck( 'name' )->implode( ' · ' ) ],
            'customers' => [ 'Groupes de clients' => CustomerGroup::orderBy( 'name' )->pluck( 'name' )->implode( ' · ' ) ],
            default => [],
        };
    }

    // ------------------------------------------------------------------ analysis

    /**
     * Stores the uploaded file(s) and checks every row without writing anything.
     *
     * @return array<string, mixed>
     */
    public function analyze( string $type, UploadedFile $file, ?UploadedFile $zip = null ): array
    {
        $this->columns( $type );
        $token = Str::lower( Str::random( 24 ) );
        $dir = $this->workDir( 'imports' . DIRECTORY_SEPARATOR . $token );

        $extension = strtolower( $file->getClientOriginalExtension() ?: 'xlsx' );
        if ( ! in_array( $extension, [ 'xlsx', 'xls', 'csv', 'ods' ], true ) ) {
            throw new NotAllowedException( __( 'Choisissez un fichier Excel (.xlsx, .xls), .ods ou .csv.' ) );
        }

        $file->move( $dir, 'donnees.' . $extension );

        if ( $zip instanceof UploadedFile ) {
            if ( strtolower( $zip->getClientOriginalExtension() ) !== 'zip' ) {
                throw new NotAllowedException( __( 'Les photos doivent être dans un fichier .zip.' ) );
            }

            $zip->move( $dir, 'photos.zip' );
        }

        file_put_contents( $dir . DIRECTORY_SEPARATOR . 'meta.json', json_encode( [
            'type' => $type,
            'name' => $file->getClientOriginalName(),
            'user_id' => Auth::id(),
            'created_at' => now()->toIso8601String(),
        ] ) );

        return array_merge( [ 'token' => $token, 'type' => $type, 'file' => $file->getClientOriginalName() ], $this->check( $type, $dir ) );
    }

    /**
     * @return array<string, mixed> rows, counts, can_import
     */
    protected function check( string $type, string $dir ): array
    {
        $rows = $this->readRows( $type, $dir );
        $context = [ 'seen' => [] ];
        $checked = [];

        foreach ( $rows as $line => $values ) {
            $checked[] = $this->checkRow( $type, $line, $values, $context );
        }

        /**
         * A parent category must be in the file or already in the POS.
         */
        foreach ( $context[ 'parents' ] ?? [] as [ $line, $parent ] ) {
            $inFile = isset( $context[ 'seen' ][ 'name' ][ Str::lower( trim( $parent ) ) ] );

            if ( ! $inFile && ! $this->findByName( ProductCategory::class, $parent ) ) {
                foreach ( $checked as &$row ) {
                    if ( $row[ 'line' ] === $line ) {
                        $row[ 'errors' ][] = sprintf( __( 'Catégorie parente « %s » introuvable (ni dans le fichier, ni dans le POS).' ), $parent );
                    }
                }
                unset( $row );
            }
        }

        $counts = [
            'total' => count( $checked ),
            'create' => collect( $checked )->filter( fn( $row ) => empty( $row[ 'errors' ] ) && $row[ 'action' ] === 'create' )->count(),
            'update' => collect( $checked )->filter( fn( $row ) => empty( $row[ 'errors' ] ) && $row[ 'action' ] === 'update' )->count(),
            'errors' => collect( $checked )->filter( fn( $row ) => ! empty( $row[ 'errors' ] ) )->count(),
            'warnings' => collect( $checked )->filter( fn( $row ) => ! empty( $row[ 'warnings' ] ) )->count(),
        ];

        return [
            'rows' => $checked,
            'counts' => $counts,
            'can_import' => $counts[ 'total' ] > 0 && $counts[ 'errors' ] === 0,
        ];
    }

    /**
     * Reads the « Données » sheet (or the first one): header row matched by name, then one entry per
     * non-empty row, keyed by its Excel row number.
     *
     * @return array<int, array<string, string>>
     */
    protected function readRows( string $type, string $dir ): array
    {
        $file = collect( glob( $dir . DIRECTORY_SEPARATOR . 'donnees.*' ) )->first();

        if ( ! $file ) {
            throw new NotAllowedException( __( 'Fichier introuvable : recommencez l\'analyse.' ) );
        }

        try {
            $reader = IOFactory::createReaderForFile( $file );
            $reader->setReadEmptyCells( false );
            $spreadsheet = $reader->load( $file );
        } catch ( \Throwable $exception ) {
            throw new NotAllowedException( __( 'Le fichier ne peut pas être lu. Enregistrez-le au format Excel (.xlsx) puis réessayez.' ) );
        }

        $sheet = $spreadsheet->getSheetByName( 'Données' ) ?? $spreadsheet->getSheet( 0 );
        $map = $this->headerMap( $type, $sheet );

        $missing = collect( $this->columns( $type ) )
            ->filter( fn( $column ) => $column[ 1 ] )
            ->keys()
            ->reject( fn( $key ) => in_array( $key, $map, true ) )
            ->map( fn( $key ) => $this->columns( $type )[ $key ][ 0 ] )
            ->values();

        if ( $missing->isNotEmpty() ) {
            throw new NotAllowedException( sprintf( __( 'Colonnes obligatoires absentes de la ligne 1 : %s. Utilisez le modèle à télécharger.' ), $missing->implode( ', ' ) ) );
        }

        $rows = [];
        $highest = min( $sheet->getHighestDataRow(), self::MAX_ROWS + 1 );

        for ( $row = 2; $row <= $highest; $row++ ) {
            $values = [];

            foreach ( $map as $column => $key ) {
                $cell = $sheet->getCell( $column . $row );
                $value = $cell->getCalculatedValue();

                if ( is_float( $value ) && floor( $value ) === $value && abs( $value ) < 1e15 ) {
                    $value = (string) (int) $value;
                }

                $values[ $key ] = trim( (string) $value );
            }

            if ( collect( $values )->filter( fn( $value ) => $value !== '' )->isEmpty() ) {
                continue;
            }

            $rows[ $row ] = $values;
        }

        if ( $sheet->getHighestDataRow() > self::MAX_ROWS + 1 ) {
            throw new NotAllowedException( sprintf( __( 'Le fichier dépasse %d lignes : découpez-le en plusieurs fichiers.' ), self::MAX_ROWS ) );
        }

        if ( $type === 'products' ) {
            $this->collectImages( $sheet, $dir );
        }

        return $rows;
    }

    /**
     * Column letter => field key, from the labels of row 1 (accents, case, * and spaces ignored).
     *
     * @return array<string, string>
     */
    protected function headerMap( string $type, Worksheet $sheet ): array
    {
        $labels = collect( $this->columns( $type ) )->mapWithKeys( fn( $column, $key ) => [ $this->normalize( $column[ 0 ] ) => $key ] );
        $aliases = [
            'designation' => 'name', 'nom' => $type === 'products' ? 'name' : 'first_name', 'produit' => 'name', 'libelle' => 'name',
            'ref' => 'sku', 'reference' => 'sku', 'sku' => 'sku', 'codebarre' => 'barcode', 'codebarres' => 'barcode', 'ean' => 'barcode',
            'prix' => 'wholesale_price', 'prixdevente' => 'wholesale_price', 'prixcomptoir' => 'wholesale_price', 'prixgros' => 'wholesale_price',
            'prixboutique' => 'retail_price', 'prixachat' => 'cost', 'cout' => 'cost', 'stock' => 'opening_stock', 'quantite' => 'opening_stock',
            'image' => 'image', 'photo' => 'image', 'tel' => 'phone', 'telephone' => 'phone', 'mobile' => 'phone', 'email' => 'email', 'mail' => 'email',
            'categorieparente' => 'parent', 'parent' => 'parent',
        ];
        $highestColumn = Coordinate::columnIndexFromString( $sheet->getHighestDataColumn() );
        $map = [];

        for ( $index = 1; $index <= $highestColumn; $index++ ) {
            $column = Coordinate::stringFromColumnIndex( $index );
            $header = $this->normalize( (string) $sheet->getCell( $column . '1' )->getValue() );

            if ( $header === '' ) {
                continue;
            }

            $key = $labels[ $header ] ?? ( $aliases[ $header ] ?? null );

            if ( $key !== null && array_key_exists( $key, $this->columns( $type ) ) && ! in_array( $key, $map, true ) ) {
                $map[ $column ] = $key;
            }
        }

        return $map;
    }

    protected function normalize( string $value ): string
    {
        return preg_replace( '/[^a-z0-9]/', '', Str::lower( Str::ascii( str_replace( '*', '', $value ) ) ) );
    }

    /**
     * Pictures placed on the rows of the sheet, and the pictures of the ZIP.
     */
    protected function collectImages( Worksheet $sheet, string $dir ): void
    {
        $this->rowImages = [];
        $target = $dir . DIRECTORY_SEPARATOR . 'images';
        @mkdir( $target, 0775, true );

        foreach ( $sheet->getDrawingCollection() as $index => $drawing ) {
            [ , $row ] = Coordinate::coordinateFromString( $drawing->getCoordinates() );
            $path = null;

            if ( $drawing instanceof MemoryDrawing ) {
                $path = $target . DIRECTORY_SEPARATOR . 'ligne-' . $row . '-' . $index . '.png';
                imagepng( $drawing->getImageResource(), $path );
            } elseif ( $drawing instanceof Drawing ) {
                $extension = strtolower( $drawing->getExtension() ?: 'png' );
                $extension = in_array( $extension, [ 'jpg', 'jpeg', 'png', 'gif', 'webp' ], true ) ? $extension : 'png';
                $content = @file_get_contents( $drawing->getPath() );

                if ( $content !== false ) {
                    $path = $target . DIRECTORY_SEPARATOR . 'ligne-' . $row . '-' . $index . '.' . $extension;
                    file_put_contents( $path, $content );
                }
            }

            if ( $path ) {
                $this->rowImages[ (int) $row ][] = $path;
            }
        }

        $this->zipImages = [];
        $zipFile = $dir . DIRECTORY_SEPARATOR . 'photos.zip';

        if ( is_file( $zipFile ) ) {
            $zip = new ZipArchive;

            if ( $zip->open( $zipFile ) === true ) {
                for ( $i = 0; $i < $zip->numFiles; $i++ ) {
                    $name = $zip->getNameIndex( $i );
                    $base = basename( str_replace( '\\', '/', $name ) );
                    $extension = strtolower( pathinfo( $base, PATHINFO_EXTENSION ) );

                    if ( $base === '' || str_starts_with( $base, '.' ) || ! in_array( $extension, [ 'jpg', 'jpeg', 'png', 'gif', 'webp' ], true ) ) {
                        continue;
                    }

                    $path = $target . DIRECTORY_SEPARATOR . 'zip-' . $i . '.' . $extension;
                    file_put_contents( $path, $zip->getFromIndex( $i ) );
                    $this->zipImages[ Str::lower( $base ) ] = $path;
                    $this->zipImages[ Str::lower( pathinfo( $base, PATHINFO_FILENAME ) ) ] ??= $path;
                }

                $zip->close();
            }
        }
    }

    /**
     * @param  array<string, string> $values
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    protected function checkRow( string $type, int $line, array $values, array &$context ): array
    {
        $errors = [];
        $warnings = [];
        $action = 'create';
        $existingId = null;

        foreach ( $this->columns( $type ) as $key => [ $label, $required ] ) {
            if ( $required && ( $values[ $key ] ?? '' ) === '' ) {
                $errors[] = sprintf( __( '« %s » est obligatoire.' ), $label );
            }
        }

        foreach ( [ 'wholesale_price', 'retail_price', 'cost', 'opening_stock', 'low_quantity', 'credit_limit_amount', 'payment_terms_days' ] as $key ) {
            if ( isset( $values[ $key ] ) && $values[ $key ] !== '' ) {
                $number = $this->number( $values[ $key ] );

                if ( $number === null || $number < 0 ) {
                    $errors[] = sprintf( __( '« %s » doit être un nombre positif (lu : %s).' ), $this->columns( $type )[ $key ][ 0 ], $values[ $key ] );
                }
            }
        }

        foreach ( [ 'stock_management', 'expires', 'status', 'displays_on_pos' ] as $key ) {
            if ( isset( $values[ $key ] ) && $values[ $key ] !== '' && $this->yesNo( $values[ $key ] ) === null ) {
                $errors[] = sprintf( __( '« %s » : écrivez Oui ou Non (lu : %s).' ), $this->columns( $type )[ $key ][ 0 ], $values[ $key ] );
            }
        }

        if ( ! empty( $values[ 'email' ] ) && ! filter_var( $values[ 'email' ], FILTER_VALIDATE_EMAIL ) ) {
            $errors[] = sprintf( __( 'E-mail invalide : %s.' ), $values[ 'email' ] );
        }

        switch ( $type ) {
            case 'products':
                $existing = ! empty( $values[ 'sku' ] ) ? Product::where( 'sku', $values[ 'sku' ] )->first() : null;

                if ( $existing ) {
                    $action = 'update';
                    $existingId = $existing->id;

                    if ( ( $values[ 'opening_stock' ] ?? '' ) !== '' ) {
                        $warnings[] = __( 'Produit existant : le stock initial est ignoré (utilisez un ajustement de stock).' );
                    }
                }

                if ( ! empty( $values[ 'sku' ] ) && $this->seen( $context, 'sku', $values[ 'sku' ], $line ) ) {
                    $errors[] = sprintf( __( 'Référence %s en double dans le fichier (ligne %d).' ), $values[ 'sku' ], $context[ 'seen' ][ 'sku' ][ Str::lower( $values[ 'sku' ] ) ] );
                }

                if ( ! empty( $values[ 'barcode' ] ) ) {
                    $other = Product::where( 'barcode', $values[ 'barcode' ] )->when( $existing, fn( $q ) => $q->where( 'id', '<>', $existing->id ) )->first();

                    if ( $other ) {
                        $errors[] = sprintf( __( 'Code-barres %s déjà utilisé par « %s ».' ), $values[ 'barcode' ], $other->name );
                    }

                    if ( $this->seen( $context, 'barcode', $values[ 'barcode' ], $line ) ) {
                        $errors[] = sprintf( __( 'Code-barres %s en double dans le fichier.' ), $values[ 'barcode' ] );
                    }
                }

                if ( ! empty( $values[ 'category' ] ) && ! $this->findByName( ProductCategory::class, $values[ 'category' ] ) ) {
                    $warnings[] = sprintf( __( 'Nouvelle catégorie « %s » (sera créée).' ), $values[ 'category' ] );
                }

                if ( ! empty( $values[ 'brand' ] ) && ! $this->findByName( Brand::class, $values[ 'brand' ] ) ) {
                    $warnings[] = sprintf( __( 'Nouvelle marque « %s » (sera créée).' ), $values[ 'brand' ] );
                }

                if ( ! empty( $values[ 'unit' ] ) && ! $this->unitByName( $values[ 'unit' ] ) ) {
                    $errors[] = sprintf( __( 'Unité inconnue : %s (voir l\'onglet Aide du modèle).' ), $values[ 'unit' ] );
                } elseif ( $existing && ! empty( $values[ 'unit' ] ) ) {
                    $warnings[] = __( 'Produit existant : seule l\'unité principale est mise à jour, les autres unités sont gardées.' );
                }

                $image = $this->resolveImage( $line, $values[ 'image' ] ?? '' );

                if ( ( $values[ 'image' ] ?? '' ) !== '' && $image === null ) {
                    $errors[] = sprintf( __( 'Photo introuvable : %s (ajoutez-la dans le ZIP ou vérifiez le nom).' ), $values[ 'image' ] );
                }

                break;

            case 'categories':
                $existing = ! empty( $values[ 'name' ] ) ? $this->findByName( ProductCategory::class, $values[ 'name' ] ) : null;

                if ( $existing ) {
                    $action = 'update';
                    $existingId = $existing->id;
                }

                if ( ! empty( $values[ 'name' ] ) && $this->seen( $context, 'name', $values[ 'name' ], $line ) ) {
                    $errors[] = sprintf( __( 'Catégorie « %s » en double dans le fichier.' ), $values[ 'name' ] );
                }

                if ( ! empty( $values[ 'parent' ] ) ) {
                    if ( Str::lower( $values[ 'parent' ] ) === Str::lower( $values[ 'name' ] ?? '' ) ) {
                        $errors[] = __( 'Une catégorie ne peut pas être sa propre parente.' );
                    }

                    $context[ 'parents' ][] = [ $line, $values[ 'parent' ] ];
                }

                break;

            case 'customers':
                $existing = null;

                if ( ! empty( $values[ 'email' ] ) ) {
                    $existing = Customer::where( 'email', $values[ 'email' ] )->first();
                }

                if ( ! $existing && ! empty( $values[ 'phone' ] ) ) {
                    $existing = Customer::where( 'phone', $values[ 'phone' ] )->first();
                }

                if ( $existing ) {
                    $action = 'update';
                    $existingId = $existing->id;
                }

                foreach ( [ 'email', 'phone' ] as $key ) {
                    if ( ! empty( $values[ $key ] ) && $this->seen( $context, $key, $values[ $key ], $line ) ) {
                        $errors[] = sprintf( __( '%s %s en double dans le fichier.' ), $key === 'email' ? 'E-mail' : 'Téléphone', $values[ $key ] );
                    }
                }

                if ( ! empty( $values[ 'group' ] ) && ! $this->findByName( CustomerGroup::class, $values[ 'group' ] ) ) {
                    $errors[] = sprintf( __( 'Groupe de clients inconnu : %s.' ), $values[ 'group' ] );
                }

                break;

            case 'providers':
                $existing = ! empty( $values[ 'first_name' ] ) ? Provider::whereRaw( 'LOWER(first_name) = ?', [ Str::lower( $values[ 'first_name' ] ) ] )->first() : null;

                if ( $existing ) {
                    $action = 'update';
                    $existingId = $existing->id;
                }

                if ( ! empty( $values[ 'first_name' ] ) && $this->seen( $context, 'first_name', $values[ 'first_name' ], $line ) ) {
                    $errors[] = sprintf( __( 'Fournisseur « %s » en double dans le fichier.' ), $values[ 'first_name' ] );
                }

                break;
        }

        return [
            'line' => $line,
            'label' => $values[ 'name' ] ?? $values[ 'first_name' ] ?? '',
            'reference' => $values[ 'sku' ] ?? ( $values[ 'phone' ] ?? ( $values[ 'email' ] ?? '' ) ),
            'action' => $action,
            'existing_id' => $existingId,
            'has_image' => $type === 'products' && $this->resolveImage( $line, $values[ 'image' ] ?? '' ) !== null,
            'errors' => $errors,
            'warnings' => $warnings,
            'values' => $values,
        ];
    }

    /**
     * @param array<string, mixed> $context
     */
    protected function seen( array &$context, string $key, string $value, int $line ): bool
    {
        $normalized = Str::lower( trim( $value ) );

        if ( isset( $context[ 'seen' ][ $key ][ $normalized ] ) ) {
            return true;
        }

        $context[ 'seen' ][ $key ][ $normalized ] = $line;

        return false;
    }

    /**
     * Path of the picture of a row: placed on the row in Excel, from the ZIP, or an http(s) address (kept as is).
     */
    protected function resolveImage( int $line, string $value ): ?string
    {
        if ( ! empty( $this->rowImages[ $line ] ) ) {
            return $this->rowImages[ $line ][ 0 ];
        }

        $value = trim( $value );

        if ( $value === '' ) {
            return null;
        }

        if ( preg_match( '#^https?://#i', $value ) ) {
            return $value;
        }

        $base = Str::lower( basename( str_replace( '\\', '/', $value ) ) );

        return $this->zipImages[ $base ] ?? ( $this->zipImages[ Str::lower( pathinfo( $base, PATHINFO_FILENAME ) ) ] ?? null );
    }

    // ------------------------------------------------------------------ import

    /**
     * Checks the stored file again and writes every row in one transaction.
     *
     * @return array<string, mixed>
     */
    public function import( string $token ): array
    {
        $dir = $this->workDir( 'imports' . DIRECTORY_SEPARATOR . preg_replace( '/[^a-z0-9]/', '', Str::lower( $token ) ) );
        $metaFile = $dir . DIRECTORY_SEPARATOR . 'meta.json';

        if ( ! is_file( $metaFile ) ) {
            throw new NotAllowedException( __( 'Analyse expirée : choisissez à nouveau le fichier.' ) );
        }

        $meta = json_decode( (string) file_get_contents( $metaFile ), true );
        $type = (string) ( $meta[ 'type' ] ?? '' );
        $result = $this->check( $type, $dir );

        if ( ! $result[ 'can_import' ] ) {
            throw new NotAllowedException( __( 'Le fichier contient des erreurs : corrigez-les puis analysez-le à nouveau.' ) );
        }

        $created = 0;
        $updated = 0;

        DB::transaction( function () use ( $type, $result, &$created, &$updated ) {
            if ( $type === 'categories' ) {
                $this->importCategories( $result[ 'rows' ], $created, $updated );

                return;
            }

            foreach ( $result[ 'rows' ] as $row ) {
                try {
                    match ( $type ) {
                        'products' => $this->importProduct( $row ),
                        'customers' => $this->importCustomer( $row ),
                        'providers' => $this->importProvider( $row ),
                    };
                } catch ( NotAllowedException $exception ) {
                    throw new NotAllowedException( sprintf( __( 'Ligne %d : %s Rien n\'a été importé.' ), $row[ 'line' ], $exception->getMessage() ) );
                }

                $row[ 'action' ] === 'update' ? $updated++ : $created++;
            }
        } );

        $this->logger->log( 'imported', $type, sprintf( __( 'Import Excel %s : %d créé(s), %d mis à jour (%s)' ), Str::lower( $this->label( $type ) ), $created, $updated, $meta[ 'name' ] ?? '' ) );

        $this->deleteDir( $dir );

        return [ 'created' => $created, 'updated' => $updated, 'type' => $type ];
    }

    /**
     * @param array<string, mixed> $row
     */
    protected function importProduct( array $row ): void
    {
        $values = $row[ 'values' ];
        $product = $row[ 'existing_id' ] ? Product::with( [ 'unit_quantities', 'galleries' ] )->find( $row[ 'existing_id' ] ) : null;
        $group = $product ? UnitGroup::find( $product->unit_group ) : $this->unitGroup();

        if ( ! $group instanceof UnitGroup ) {
            throw new NotAllowedException( __( 'Aucun groupe d\'unités : créez-en un dans Produits › Unités.' ) );
        }

        $unit = ! empty( $values[ 'unit' ] ) ? $this->unitByName( $values[ 'unit' ], $group ) : null;
        $unit = $unit ?? Unit::where( 'group_id', $group->id )->where( 'base_unit', true )->first() ?? Unit::where( 'group_id', $group->id )->orderBy( 'value' )->first();

        if ( ! $unit instanceof Unit ) {
            throw new NotAllowedException( sprintf( __( 'Unité « %s » absente du groupe d\'unités du produit.' ), $values[ 'unit' ] ?? '' ) );
        }

        $category = $this->findByName( ProductCategory::class, $values[ 'category' ] ) ?? $this->createCategory( $values[ 'category' ] );
        $brand = ! empty( $values[ 'brand' ] ) ? ( $this->findByName( Brand::class, $values[ 'brand' ] ) ?? $this->createBrand( $values[ 'brand' ] ) ) : null;

        $mainUnit = [
            'unit_id' => $unit->id,
            'wholesale_price' => $this->number( $values[ 'wholesale_price' ] ) ?? 0,
            'retail_price' => $this->number( $values[ 'retail_price' ] ?? '' ) ?? 0,
            'cost' => $this->number( $values[ 'cost' ] ?? '' ) ?? 0,
            'low_quantity' => $this->number( $values[ 'low_quantity' ] ?? '' ) ?? 0,
        ];

        $units = [ $mainUnit ];

        /**
         * An existing product keeps its other units (prices unchanged).
         */
        if ( $product ) {
            foreach ( $product->unit_quantities as $unitQuantity ) {
                if ( (int) $unitQuantity->unit_id === (int) $unit->id ) {
                    if ( ( $values[ 'cost' ] ?? '' ) === '' ) {
                        $units[ 0 ][ 'cost' ] = (float) $unitQuantity->cogs;
                    }

                    if ( ( $values[ 'low_quantity' ] ?? '' ) === '' ) {
                        $units[ 0 ][ 'low_quantity' ] = (float) $unitQuantity->low_quantity;
                    }

                    if ( ( $values[ 'retail_price' ] ?? '' ) === '' ) {
                        $units[ 0 ][ 'retail_price' ] = (float) $unitQuantity->sale_price;
                    }

                    continue;
                }

                $units[] = [
                    'unit_id' => $unitQuantity->unit_id,
                    'wholesale_price' => app( CatalogService::class )->counterPrice( $unitQuantity ),
                    'retail_price' => (float) $unitQuantity->sale_price,
                    'cost' => (float) $unitQuantity->cogs,
                    'low_quantity' => (float) $unitQuantity->low_quantity,
                ];
            }
        }

        $images = $product ? $product->galleries->sortByDesc( 'featured' )->map( fn( $image ) => [ 'url' => $image->url, 'featured' => (bool) $image->featured ] )->values()->toArray() : [];
        $imagePath = $this->resolveImage( (int) $row[ 'line' ], $values[ 'image' ] ?? '' );

        if ( $imagePath !== null ) {
            $url = $this->storeImage( $imagePath, $values[ 'name' ] );

            if ( $url ) {
                $images = array_merge( [ [ 'url' => $url, 'featured' => true ] ], array_map( fn( $image ) => array_merge( $image, [ 'featured' => false ] ), $images ) );
            }
        }

        $data = [
            'name' => $values[ 'name' ],
            'sku' => $values[ 'sku' ] ?? '',
            'barcode' => $values[ 'barcode' ] ?: ( $product->barcode ?? '' ),
            'barcode_type' => $product->barcode_type ?? ( ! empty( $values[ 'barcode' ] ) && preg_match( '/^\d{13}$/', $values[ 'barcode' ] ) ? 'ean13' : 'code128' ),
            'category_id' => $category->id,
            'brand_id' => $brand?->id,
            'description' => ( $values[ 'description' ] ?? '' ) !== '' ? $values[ 'description' ] : ( $product ? strip_tags( (string) $product->description ) : '' ),
            'status' => ( $values[ 'status' ] ?? '' ) === '' ? ( $product->status ?? 'available' ) : ( $this->yesNo( $values[ 'status' ] ) ? 'available' : 'unavailable' ),
            'stock_management' => ( $values[ 'stock_management' ] ?? '' ) === '' ? ( $product ? $product->stock_management === Product::STOCK_MANAGEMENT_ENABLED : true ) : (bool) $this->yesNo( $values[ 'stock_management' ] ),
            'expires' => ( $values[ 'expires' ] ?? '' ) === '' ? (bool) ( $product->expires ?? false ) : (bool) $this->yesNo( $values[ 'expires' ] ),
            'unit_group_id' => $group->id,
            'units' => $units,
            'images' => $images,
            'opening_stock' => $product ? 0 : ( $this->number( $values[ 'opening_stock' ] ?? '' ) ?? 0 ),
        ];

        $this->products->save( $data, $product );
    }

    /**
     * Categories in two passes so that a parent may come later in the file.
     *
     * @param array<int, array<string, mixed>> $rows
     */
    protected function importCategories( array $rows, int &$created, int &$updated ): void
    {
        $saved = [];

        foreach ( $rows as $row ) {
            $values = $row[ 'values' ];
            $category = $row[ 'existing_id' ] ? ProductCategory::find( $row[ 'existing_id' ] ) : new ProductCategory;

            if ( ! $category->exists ) {
                $category->author_id = Auth::id();
                $created++;
            } else {
                $updated++;
            }

            $category->name = $values[ 'name' ];

            if ( ( $values[ 'description' ] ?? '' ) !== '' ) {
                $category->description = $values[ 'description' ];
            }

            $category->displays_on_pos = ( $values[ 'displays_on_pos' ] ?? '' ) === '' ? ( $category->displays_on_pos ?? true ) : (bool) $this->yesNo( $values[ 'displays_on_pos' ] );
            $category->save();
            $saved[ $row[ 'line' ] ] = $category;
        }

        foreach ( $rows as $row ) {
            $parentName = $row[ 'values' ][ 'parent' ] ?? '';

            if ( $parentName === '' ) {
                continue;
            }

            $parent = $this->findByName( ProductCategory::class, $parentName );

            if ( ! $parent ) {
                throw new NotAllowedException( sprintf( __( 'Ligne %d : catégorie parente « %s » introuvable (ni dans le fichier, ni dans le POS). Rien n\'a été importé.' ), $row[ 'line' ], $parentName ) );
            }

            $category = $saved[ $row[ 'line' ] ];

            if ( (int) $parent->id === (int) $category->id ) {
                continue;
            }

            $category->parent_id = $parent->id;
            $category->save();
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    protected function importCustomer( array $row ): void
    {
        $values = $row[ 'values' ];
        $group = ! empty( $values[ 'group' ] ) ? $this->findByName( CustomerGroup::class, $values[ 'group' ] ) : null;
        $customer = $row[ 'existing_id' ] ? Customer::find( $row[ 'existing_id' ] ) : null;

        if ( ! $customer ) {
            $slug = Str::slug( $values[ 'first_name' ] . ' ' . ( $values[ 'last_name' ] ?? '' ) ) ?: 'client';
            $email = ! empty( $values[ 'email' ] ) ? $values[ 'email' ] : $slug . '-' . Str::lower( Str::random( 5 ) ) . '@clients.hdentalproducts.dz';

            $customer = app( CustomerService::class )->create( [
                'first_name' => $values[ 'first_name' ],
                'last_name' => $values[ 'last_name' ] ?? '',
                'username' => $slug . '-' . Str::lower( Str::random( 5 ) ),
                'email' => $email,
                'password' => bcrypt( Str::random( 32 ) ),
                'phone' => $values[ 'phone' ] ?: null,
                'group_id' => $group?->id,
                'credit_limit_amount' => $this->number( $values[ 'credit_limit_amount' ] ?? '' ) ?? 0,
                'address' => [],
            ] )[ 'data' ][ 'customer' ];
        } else {
            $customer->first_name = $values[ 'first_name' ];

            foreach ( [ 'last_name', 'phone', 'email' ] as $field ) {
                if ( ( $values[ $field ] ?? '' ) !== '' ) {
                    $customer->$field = $values[ $field ];
                }
            }

            if ( $group ) {
                $customer->group_id = $group->id;
            }

            if ( ( $values[ 'credit_limit_amount' ] ?? '' ) !== '' ) {
                $customer->credit_limit_amount = $this->number( $values[ 'credit_limit_amount' ] ) ?? 0;
            }

            $customer->save();
        }

        $profile = CustomerProfile::firstOrNew( [ 'customer_id' => $customer->id ] );

        foreach ( [ 'company_name', 'nif', 'rc', 'nis', 'ai', 'address', 'city', 'notes' ] as $field ) {
            if ( ( $values[ $field ] ?? '' ) !== '' ) {
                $profile->$field = $values[ $field ];
            }
        }

        if ( ( $values[ 'payment_terms_days' ] ?? '' ) !== '' ) {
            $profile->payment_terms_days = (int) $this->number( $values[ 'payment_terms_days' ] );
        }

        $profile->save();
    }

    /**
     * @param array<string, mixed> $row
     */
    protected function importProvider( array $row ): void
    {
        $values = $row[ 'values' ];
        $provider = $row[ 'existing_id' ] ? Provider::find( $row[ 'existing_id' ] ) : new Provider;

        if ( ! $provider->exists ) {
            $provider->author_id = Auth::id();
        }

        $provider->first_name = $values[ 'first_name' ];

        foreach ( [ 'last_name', 'phone', 'email', 'address_1', 'address_2', 'description' ] as $field ) {
            if ( ( $values[ $field ] ?? '' ) !== '' || ! $provider->exists ) {
                $provider->$field = $values[ $field ] ?? ( $field === 'last_name' ? '' : null );
            }
        }

        $provider->last_name = $provider->last_name ?? '';
        $provider->save();
    }

    // ------------------------------------------------------------------ helpers

    protected function createCategory( string $name ): ProductCategory
    {
        $category = new ProductCategory;
        $category->name = $name;
        $category->displays_on_pos = true;
        $category->author_id = Auth::id();
        $category->save();

        return $category;
    }

    protected function createBrand( string $name ): Brand
    {
        $brand = new Brand;
        $brand->name = $name;
        $brand->author_id = Auth::id();
        $brand->save();

        return $brand;
    }

    /**
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  class-string<T> $model
     * @return T|null
     */
    protected function findByName( string $model, string $name )
    {
        return $model::whereRaw( 'LOWER(TRIM(name)) = ?', [ Str::lower( trim( $name ) ) ] )->first();
    }

    protected function unitGroup(): ?UnitGroup
    {
        return UnitGroup::where( 'name', 'Conditionnements' )->first() ?? UnitGroup::orderBy( 'id' )->first();
    }

    protected function unitByName( string $name, ?UnitGroup $group = null ): ?Unit
    {
        $group = $group ?? $this->unitGroup();
        $needle = $this->normalize( $name );

        return Unit::when( $group, fn( $query ) => $query->where( 'group_id', $group->id ) )
            ->get()
            ->first( fn( Unit $unit ) => $this->normalize( $unit->name ) === $needle || $this->normalize( (string) $unit->identifier ) === $needle );
    }

    protected function number( string $value ): ?float
    {
        $clean = str_replace( [ ' ', "\u{00A0}", "\u{202F}", 'DA', 'da', 'DZD' ], '', trim( $value ) );

        if ( $clean === '' ) {
            return null;
        }

        /**
         * 1 234,50 / 1234.50 / 1.234,50
         */
        if ( str_contains( $clean, ',' ) && str_contains( $clean, '.' ) ) {
            $clean = strrpos( $clean, ',' ) > strrpos( $clean, '.' ) ? str_replace( [ '.', ',' ], [ '', '.' ], $clean ) : str_replace( ',', '', $clean );
        } else {
            $clean = str_replace( ',', '.', $clean );
        }

        return is_numeric( $clean ) ? (float) $clean : null;
    }

    protected function yesNo( string $value ): ?bool
    {
        $value = $this->normalize( $value );

        return match ( true ) {
            in_array( $value, [ 'oui', 'o', 'yes', 'y', '1', 'vrai', 'true', 'x', 'actif', 'active' ], true ) => true,
            in_array( $value, [ 'non', 'n', 'no', '0', 'faux', 'false', 'inactif', 'inactive' ], true ) => false,
            default => null,
        };
    }

    protected function isYesNo( string $key ): bool
    {
        return in_array( $key, [ 'stock_management', 'expires', 'status', 'displays_on_pos' ], true );
    }

    /**
     * Saves a picture with the media library (same sizes as the product editor) and returns its URL.
     */
    protected function storeImage( string $path, string $name ): ?string
    {
        if ( preg_match( '#^https?://#i', $path ) ) {
            return $path;
        }

        if ( ! is_file( $path ) ) {
            return null;
        }

        $extension = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) ?: 'png';
        $file = new UploadedFile( $path, Str::slug( $name ) . '.' . $extension, null, null, true );
        $media = app( MediaService::class )->upload( $file );

        if ( ! $media ) {
            return null;
        }

        $sizes = (array) ( $media->sizes ?? [] );

        return $sizes[ 'original' ] ?? ( $sizes[ 'medium' ] ?? null );
    }

    protected function workDir( string $sub ): string
    {
        $dir = storage_path( 'app' . DIRECTORY_SEPARATOR . 'hdental' . DIRECTORY_SEPARATOR . $sub );

        if ( ! is_dir( $dir ) ) {
            mkdir( $dir, 0775, true );
        }

        return $dir;
    }

    protected function deleteDir( string $dir ): void
    {
        if ( ! is_dir( $dir ) ) {
            return;
        }

        $items = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::CHILD_FIRST );

        foreach ( $items as $item ) {
            $item->isDir() ? @rmdir( $item->getPathname() ) : @unlink( $item->getPathname() );
        }

        @rmdir( $dir );
    }
}
