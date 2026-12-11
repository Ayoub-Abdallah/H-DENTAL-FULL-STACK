<?php

namespace App\Http\Controllers\Dashboard\HDental;

use App\Exceptions\NotAllowedException;
use App\Http\Controllers\DashboardController;
use App\Models\Product;
use App\Services\HDental\ActivityLogger;
use App\Services\HDental\WebCatalogService;
use App\Services\HDental\WebShopService;
use Illuminate\Http\Request;

/**
 * Online catalogue managed from the POS: what is published on the shop,
 * online texts (Arabic / English), categories and synchronisation.
 */
class WebCatalogController extends DashboardController
{
    use Concerns;

    public function __construct( protected WebCatalogService $catalog, protected WebShopService $shop, protected ActivityLogger $logger )
    {
        // ...
    }

    public function index()
    {
        return array_merge( $this->catalog->overview(), [ 'categories' => $this->catalog->categories() ] );
    }

    public function publish( Request $request )
    {
        $data = $request->validate( [
            'ids' => 'required|array|min:1|max:1000',
            'ids.*' => 'integer',
            'published' => 'required|boolean',
            'prices' => 'nullable|array',
            'prices.*' => 'nullable|numeric|min:0',
        ] );

        $count = $this->catalog->setPublished( $data[ 'ids' ], (bool) $data[ 'published' ], array_map( 'floatval', array_filter( $data[ 'prices' ] ?? [], fn( $price ) => $price !== null ) ) );
        $this->logger->log( 'updated', 'webshop', sprintf( $data[ 'published' ] ? __( '%d produit(s) publié(s) sur la boutique' ) : __( '%d produit(s) retiré(s) de la boutique' ), $count ) );
        $sync = $this->pushQuietly();

        return $this->success( $this->message( $data[ 'published' ] ? __( '%d produit(s) publié(s).' ) : __( '%d produit(s) retiré(s) de la boutique.' ), $count, $sync ), [ 'count' => $count, 'sync' => $sync ] );
    }

    public function update( Request $request, Product $product )
    {
        $data = $request->validate( $this->rules() );
        $this->catalog->save( $product, $data );
        $sync = $this->pushQuietly();

        return $this->success( $sync[ 'error' ] ?? __( 'Fiche en ligne enregistrée.' ), [ 'web' => $this->catalog->forEditor( $product->fresh() ), 'sync' => $sync ] );
    }

    public function push()
    {
        $this->ensureConnected();
        $summary = $this->catalog->push( true );

        if ( $summary[ 'errors' ] > 0 ) {
            throw new NotAllowedException( (string) ns()->option->get( 'hd_webshop_last_catalog_error' ) ?: __( 'L\'envoi à la boutique a échoué.' ) );
        }

        return $this->success( sprintf( __( 'Catalogue envoyé : %d produit(s) à jour sur la boutique (%d nouveau(x), %d photo(s)).' ), $summary[ 'sent' ], $summary[ 'created' ], $summary[ 'images' ] ), $summary );
    }

    public function hideOthers()
    {
        $this->ensureConnected();
        $this->catalog->push();
        $result = $this->catalog->hideOthers();
        $this->logger->log( 'updated', 'webshop', sprintf( __( '%d produit(s) non publiés par le POS masqués sur la boutique' ), $result[ 'hidden' ] ) );

        return $this->success( sprintf( __( '%d produit(s) qui ne venaient pas du POS sont maintenant masqués sur la boutique.' ), $result[ 'hidden' ] ), $result );
    }

    /**
     * Removes the demo catalogue (and anything not sent by the POS) from the shop for good.
     */
    public function purgeOthers()
    {
        $this->ensureConnected();
        $this->catalog->push();
        $result = $this->catalog->purgeOthers();
        $this->logger->log( 'deleted', 'webshop', sprintf(
            __( 'Boutique nettoyée : %d produit(s), %d catégorie(s), %d marque(s) et %d photo(s) qui ne venaient pas du POS supprimés' ),
            $result[ 'products' ], $result[ 'categories' ], $result[ 'brands' ], $result[ 'images' ]
        ) );

        return $this->success( sprintf(
            __( 'Boutique nettoyée : %d produit(s), %d catégorie(s) et %d marque(s) qui ne venaient pas du POS ont été supprimés.' ),
            $result[ 'products' ], $result[ 'categories' ], $result[ 'brands' ]
        ), $result );
    }

    public function translate( Request $request, Product $product )
    {
        $data = $request->validate( [
            'name' => 'nullable|string|max:191',
            'short_fr' => 'nullable|string|max:400',
            'description' => 'nullable|string|max:5000',
        ] );

        return $this->success( __( 'Traduction prête : vérifiez-la puis enregistrez.' ), [ 'texts' => $this->catalog->translate( $product, $data ) ] );
    }

    /**
     * Translation of a product that is not saved yet (new product form).
     */
    public function translateDraft( Request $request )
    {
        $data = $request->validate( [
            'name' => 'required|string|max:191',
            'short_fr' => 'nullable|string|max:400',
            'description' => 'nullable|string|max:5000',
        ] );

        $draft = new Product;
        $draft->name = $data[ 'name' ];

        return $this->success( __( 'Traduction prête : vérifiez-la puis enregistrez.' ), [ 'texts' => $this->catalog->translate( $draft, $data ) ] );
    }

    public function saveCategories( Request $request )
    {
        $data = $request->validate( [
            'categories' => 'required|array|max:500',
            'categories.*.id' => 'required|integer',
            'categories.*.ar' => 'nullable|string|max:120',
            'categories.*.en' => 'nullable|string|max:120',
        ] );

        $this->catalog->saveCategoryTexts( collect( $data[ 'categories' ] )->mapWithKeys( fn( $category ) => [ $category[ 'id' ] => $category ] )->toArray() );
        $sync = $this->pushQuietly();

        return $this->success( $sync[ 'error' ] ?? __( 'Noms des catégories enregistrés.' ), [ 'categories' => $this->catalog->categories(), 'sync' => $sync ] );
    }

    public function translateCategories()
    {
        $texts = $this->catalog->translateCategories();
        $sync = $this->pushQuietly();

        return $this->success( count( $texts ) ? sprintf( __( '%d catégorie(s) traduite(s).' ), count( $texts ) ) : __( 'Toutes les catégories ont déjà leur nom en arabe et en anglais.' ), [ 'categories' => $this->catalog->categories(), 'sync' => $sync ] );
    }

    /**
     * Validation rules of the online section of a product (also used by the product editor).
     *
     * @return array<string, string>
     */
    public static function rules( string $prefix = '' ): array
    {
        return [
            $prefix . 'published' => 'nullable|boolean',
            $prefix . 'featured' => 'nullable|boolean',
            $prefix . 'badge' => 'nullable|in:top,new,promo',
            $prefix . 'compare_at_price' => 'nullable|numeric|min:0',
            $prefix . 'name_ar' => 'nullable|string|max:191',
            $prefix . 'name_en' => 'nullable|string|max:191',
            $prefix . 'short_fr' => 'nullable|string|max:400',
            $prefix . 'short_ar' => 'nullable|string|max:400',
            $prefix . 'short_en' => 'nullable|string|max:400',
            $prefix . 'description_ar' => 'nullable|string|max:10000',
            $prefix . 'description_en' => 'nullable|string|max:10000',
        ];
    }

    /**
     * Sends the changes right away when the shop is connected; a failure is reported
     * but does not cancel the save (the minute synchronisation retries).
     *
     * @return array{sent?: int, error?: string}
     */
    protected function pushQuietly(): array
    {
        if ( ! $this->shop->isConfigured() ) {
            return [];
        }

        $summary = $this->catalog->push();

        return $summary[ 'errors' ] > 0
            ? [ 'error' => __( 'Enregistré, mais la boutique n\'a pas pu être mise à jour : ' ) . ns()->option->get( 'hd_webshop_last_catalog_error' ) ]
            : [ 'sent' => $summary[ 'sent' ] ];
    }

    protected function message( string $format, int $count, array $sync ): string
    {
        return sprintf( $format, $count ) . ( isset( $sync[ 'error' ] ) ? ' ' . $sync[ 'error' ] : '' );
    }

    protected function ensureConnected(): void
    {
        if ( ! $this->shop->isConfigured() ) {
            throw new NotAllowedException( __( 'Connectez d\'abord la boutique (Boutique en ligne › Connexion).' ) );
        }
    }
}
