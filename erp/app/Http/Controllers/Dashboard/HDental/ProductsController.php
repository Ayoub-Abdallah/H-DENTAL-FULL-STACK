<?php

namespace App\Http\Controllers\Dashboard\HDental;

use App\Http\Controllers\DashboardController;
use App\Models\Product;
use App\Services\HDental\ProductAdminService;
use App\Services\HDental\WebCatalogService;
use App\Services\HDental\WebShopService;
use App\Services\MediaService;
use Illuminate\Http\Request;

/**
 * Fiches produits H Dental (liste, création, modification, archivage)
 * et téléversement des images.
 */
class ProductsController extends DashboardController
{
    use Concerns;

    public function __construct( protected ProductAdminService $admin )
    {
        // ...
    }

    public function index( Request $request )
    {
        return $this->admin->list(
            $request->only( [ 'search', 'category_id', 'brand_id', 'status', 'stock', 'sort' ] ),
            (int) $request->query( 'page', 1 ),
            min( 100, max( 5, (int) $request->query( 'per_page', 20 ) ) )
        );
    }

    public function options()
    {
        return $this->admin->options();
    }

    public function show( Product $product )
    {
        return $this->admin->show( $product );
    }

    /**
     * @return array<string, mixed>
     */
    protected function validated( Request $request ): array
    {
        return $request->validate( [
            'name' => 'required|string|max:191',
            'sku' => 'nullable|string|max:120',
            'barcode' => 'nullable|string|max:120',
            'barcode_type' => 'nullable|in:ean8,ean13,codabar,code128,code39,code11,upca,upce',
            'category_id' => 'required|integer|exists:nexopos_products_categories,id',
            'brand_id' => 'nullable|integer',
            'description' => 'nullable|string|max:5000',
            'status' => 'nullable|in:available,unavailable',
            'stock_management' => 'nullable|boolean',
            'expires' => 'nullable|boolean',
            'on_expiration' => 'nullable|in:prevent_sales,allow_sales',
            'unit_group_id' => 'required|integer',
            'units' => 'required|array|min:1',
            'units.*.unit_id' => 'required|integer',
            'units.*.wholesale_price' => 'required_without:units.*.sale_price|nullable|numeric|min:0',
            'units.*.sale_price' => 'nullable|numeric|min:0',
            'units.*.retail_price' => 'nullable|numeric|min:0',
            'units.*.cost' => 'nullable|numeric|min:0',
            'units.*.low_quantity' => 'nullable|numeric|min:0',
            'images' => 'nullable|array|max:8',
            'images.*.url' => 'required|string|max:500',
            'images.*.featured' => 'nullable|boolean',
            'opening_stock' => 'nullable|numeric|min:0',
            'web' => 'nullable|array',
            ...WebCatalogController::rules( 'web.' ),
        ], [
            'name.required' => __( 'Le nom du produit est obligatoire.' ),
            'category_id.required' => __( 'Choisissez une catégorie.' ),
            'category_id.exists' => __( 'La catégorie choisie n\'existe plus.' ),
            'unit_group_id.required' => __( 'Choisissez un groupe d\'unités.' ),
            'units.required' => __( 'Ajoutez au moins une unité de vente.' ),
            'units.*.wholesale_price.required_without' => __( 'Le prix de gros (prix comptoir) est obligatoire.' ),
        ] );
    }

    public function store( Request $request )
    {
        $data = $this->validated( $request );
        $product = $this->admin->save( $data );
        $this->saveOnline( $product, $data );

        return $this->success( sprintf( __( 'Produit « %s » créé.' ), $product->name ), [ 'id' => $product->id ] );
    }

    public function update( Request $request, Product $product )
    {
        $data = $this->validated( $request );
        $product = $this->admin->save( $data, $product );
        $this->saveOnline( $product, $data );

        return $this->success( sprintf( __( 'Produit « %s » enregistré.' ), $product->name ), [ 'id' => $product->id ] );
    }

    /**
     * Online section of the editor: saved with the product, then sent to the shop when it is connected.
     *
     * @param array<string, mixed> $data
     */
    protected function saveOnline( Product $product, array $data ): void
    {
        if ( ! isset( $data[ 'web' ] ) || ! is_array( $data[ 'web' ] ) ) {
            return;
        }

        $catalog = app( WebCatalogService::class );

        /**
         * The editor shows both prices: publishing from it confirms the online price.
         */
        if ( ! empty( $data[ 'web' ][ 'published' ] ) ) {
            $data[ 'web' ][ 'retail_confirmed' ] = true;
        }

        $listing = $catalog->save( $product, $data[ 'web' ] );

        if ( ( $listing->published || $listing->pushed_at ) && app( WebShopService::class )->isConfigured() ) {
            $catalog->push();
        }
    }

    public function destroy( Product $product )
    {
        $result = $this->admin->delete( $product );

        return $this->success(
            $result === 'archived'
                ? sprintf( __( '« %s » a un historique de ventes ou d\'achats : il a été archivé (indisponible à la vente).' ), $product->name )
                : sprintf( __( 'Produit « %s » supprimé.' ), $product->name ),
            [ 'result' => $result ]
        );
    }

    public function toggleStatus( Product $product )
    {
        $product->status = $product->status === 'available' ? 'unavailable' : 'available';
        $product->save();

        return $this->success( $product->status === 'available' ? __( 'Produit remis en vente.' ) : __( 'Produit retiré de la vente.' ), [ 'status' => $product->status ] );
    }

    /**
     * Drag & drop / file picker upload: returns the public URL of the image.
     */
    public function upload( Request $request, MediaService $media )
    {
        $request->validate( [
            'file' => 'required|file|image|mimes:jpg,jpeg,png,webp,gif|max:5120',
        ], [
            'file.required' => __( 'Aucune image reçue.' ),
            'file.image' => __( 'Le fichier doit être une image (JPG, PNG, WebP).' ),
            'file.mimes' => __( 'Formats acceptés : JPG, PNG, WebP, GIF.' ),
            'file.max' => __( 'L\'image ne doit pas dépasser 5 Mo.' ),
        ] );

        $result = $media->upload( $request->file( 'file' ) );

        if ( ! $result ) {
            return response()->json( [ 'status' => 'error', 'message' => __( 'Format d\'image non pris en charge.' ) ], 422 );
        }

        $sizes = (array) ( $result->sizes ?? [] );

        return $this->success( __( 'Image téléversée.' ), [
            'url' => $sizes[ 'original' ] ?? ( $sizes[ 'medium' ] ?? null ),
            'thumb' => $sizes[ 'thumb' ] ?? ( $sizes[ 'original' ] ?? null ),
        ] );
    }
}
