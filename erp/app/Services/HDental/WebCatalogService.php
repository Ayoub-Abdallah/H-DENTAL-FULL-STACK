<?php

namespace App\Services\HDental;

use App\Exceptions\NotAllowedException;
use App\Models\HDental\Brand;
use App\Models\HDental\WebListing;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductUnitQuantity;
use App\Services\TaxService;
use App\Services\HDental\Assistant\AssistantSettings;
use App\Services\HDental\Assistant\GeminiClient;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Online catalogue managed from the POS.
 *
 * The POS decides which products are on the shop: each published product is sent
 * with its category, brand, prices, stock, photos and texts (French from the POS,
 * Arabic / English from the listing, filled by Gemini when asked). Only products
 * whose content changed since the last synchronisation are sent again.
 */
class WebCatalogService
{
    const CHUNK = 50;

    const IMAGE_TYPES = [ 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif', 'avif' => 'image/avif' ];

    public function __construct( protected WebShopService $shop, protected AssistantSettings $assistant, protected GeminiClient $gemini )
    {
        // ...
    }

    public function listing( Product $product ): WebListing
    {
        return WebListing::firstOrNew( [ 'product_id' => $product->id ] );
    }

    /**
     * The online (retail) price is missing, or equals the counter (wholesale) price without the team having
     * confirmed it: publishing the product asks for it.
     */
    public function needsRetailPrice( Product $product, ?WebListing $listing = null ): bool
    {
        $unitQuantity = $product->unit_quantities()->orderBy( 'id' )->first();

        if ( ! $unitQuantity instanceof ProductUnitQuantity ) {
            return true;
        }

        $catalog = app( CatalogService::class );
        $retail = $catalog->retailPrice( $unitQuantity );

        return $retail <= 0 || ( abs( $retail - $catalog->counterPrice( $unitQuantity ) ) < 0.005 && ! ( $listing ?? $this->listing( $product ) )->retail_confirmed );
    }

    /**
     * Sets the online price of the product (main unit) and records that the team chose it.
     */
    public function setRetailPrice( Product $product, float $price ): void
    {
        if ( $price <= 0 ) {
            throw new NotAllowedException( sprintf( __( 'Le prix de détail de « %s » doit être supérieur à zéro.' ), $product->name ) );
        }

        $unitQuantity = $product->unit_quantities()->orderBy( 'id' )->firstOrFail();
        $unitQuantity->sale_price_edit = round( $price, 2 );
        app( TaxService::class )->computeTax( $unitQuantity, $product->tax_group_id, $product->tax_type );

        $listing = $this->listing( $product );
        $listing->retail_confirmed = true;
        $listing->save();
    }

    /**
     * Online section of the product editor.
     *
     * @return array<string, mixed>
     */
    public function forEditor( Product $product ): array
    {
        $listing = $this->listing( $product );

        return [
            'published' => (bool) $listing->published,
            'featured' => (bool) $listing->featured,
            'badge' => $listing->badge,
            'compare_at_price' => $listing->compare_at_price,
            'name_ar' => $listing->name_ar,
            'name_en' => $listing->name_en,
            'short_fr' => $listing->short_fr,
            'short_ar' => $listing->short_ar,
            'short_en' => $listing->short_en,
            'description_ar' => $listing->description_ar,
            'description_en' => $listing->description_en,
            'state' => $this->state( $listing ),
            'retail_confirmed' => (bool) $listing->retail_confirmed,
            'needs_retail' => $product->exists ? $this->needsRetailPrice( $product, $listing ) : true,
            'pushed_at' => $listing->pushed_at?->toDateTimeString(),
            'push_error' => $listing->push_error,
            'url' => $listing->published && $this->shop->shopUrl() !== '' ? rtrim( $this->shop->shopUrl(), '/' ) . '/ref/' . rawurlencode( $this->webSku( $product ) ) : null,
            'shop_connected' => $this->shop->isConfigured(),
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function save( Product $product, array $data ): WebListing
    {
        $listing = $this->listing( $product );
        $fields = [ 'name_ar', 'name_en', 'short_fr', 'short_ar', 'short_en', 'description_ar', 'description_en' ];

        foreach ( $fields as $field ) {
            if ( array_key_exists( $field, $data ) ) {
                $value = trim( (string) $data[ $field ] );
                $listing->{$field} = $value === '' ? null : $value;
            }
        }

        foreach ( [ 'published', 'featured', 'retail_confirmed' ] as $flag ) {
            if ( array_key_exists( $flag, $data ) ) {
                $listing->{$flag} = (bool) $data[ $flag ];
            }
        }

        if ( array_key_exists( 'badge', $data ) ) {
            $listing->badge = in_array( $data[ 'badge' ], WebListing::BADGES, true ) ? $data[ 'badge' ] : null;
        }

        if ( array_key_exists( 'compare_at_price', $data ) ) {
            $listing->compare_at_price = is_numeric( $data[ 'compare_at_price' ] ) && (float) $data[ 'compare_at_price' ] > 0 ? (float) $data[ 'compare_at_price' ] : null;
        }

        $listing->save();

        return $listing;
    }

    /**
     * @param array<int, int>   $productIds
     * @param array<int, float> $retailPrices online price per product id, for products that do not have one yet
     */
    public function setPublished( array $productIds, bool $published, array $retailPrices = [] ): int
    {
        $products = Product::excludeVariations()->whereIn( 'id', $productIds )->get();

        if ( $published ) {
            $missing = [];

            foreach ( $products as $product ) {
                if ( isset( $retailPrices[ $product->id ] ) && (float) $retailPrices[ $product->id ] > 0 ) {
                    $this->setRetailPrice( $product, (float) $retailPrices[ $product->id ] );
                } elseif ( $this->needsRetailPrice( $product ) ) {
                    $missing[] = $product->name;
                }
            }

            if ( $missing ) {
                throw new NotAllowedException( sprintf( __( 'Indiquez le prix de détail (prix en ligne) de : %s.' ), implode( ', ', $missing ) ) );
            }
        }

        foreach ( $products as $product ) {
            $listing = $this->listing( $product );
            $listing->published = $published;
            $listing->save();
        }

        return $products->count();
    }

    /**
     * Catalogue manager: every POS product with its online state.
     *
     * @return array<string, mixed>
     */
    public function overview(): array
    {
        $listings = WebListing::all()->keyBy( 'product_id' );
        $products = Product::excludeVariations()
            ->with( [ 'unit_quantities.unit', 'category', 'brand', 'galleries' ] )
            ->orderBy( 'name' )
            ->get();

        $rows = $products->map( function ( Product $product ) use ( $listings ) {
            $listing = $listings->get( $product->id );
            $unitQuantity = $product->unit_quantities->first();
            $image = $this->images( $product )->first();

            $catalog = app( CatalogService::class );
            $retail = $unitQuantity ? $catalog->retailPrice( $unitQuantity ) : 0.0;
            $counter = $unitQuantity ? $catalog->counterPrice( $unitQuantity ) : 0.0;

            return [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'web_sku' => $this->webSku( $product ),
                'category' => $product->category?->name,
                'brand' => $product->brand?->name,
                'price' => $retail,
                'wholesale_price' => $counter,
                'needs_retail' => $retail <= 0 || ( abs( $retail - $counter ) < 0.005 && ! $listing?->retail_confirmed ),
                'stock' => (float) ( $unitQuantity->quantity ?? 0 ),
                'unit' => $unitQuantity?->unit?->name,
                'image' => $image,
                'available' => $product->status === 'available',
                'published' => (bool) $listing?->published,
                'featured' => (bool) $listing?->featured,
                'badge' => $listing?->badge,
                'translated' => (bool) ( $listing?->name_ar && $listing?->name_en ),
                'state' => $listing ? $this->state( $listing ) : 'off',
                'pushed_at' => $listing?->pushed_at?->toDateTimeString(),
                'push_error' => $listing?->push_error,
            ];
        } )->values();

        return [
            'rows' => $rows,
            'connected' => $this->shop->isConfigured(),
            'enabled' => $this->shop->isEnabled(),
            'shop_url' => $this->shop->shopUrl(),
            'last_push_at' => ns()->option->get( 'hd_webshop_last_catalog_push_at' ),
            'last_error' => ns()->option->get( 'hd_webshop_last_catalog_error' ),
        ];
    }

    /**
     * off: not on the shop · pending: changes not sent yet · online: up to date · error: last send failed.
     */
    public function state( WebListing $listing ): string
    {
        if ( ! $listing->exists || ( ! $listing->published && ! $listing->pushed_at ) ) {
            return 'off';
        }

        if ( $listing->push_error ) {
            return 'error';
        }

        $product = $listing->relationLoaded( 'product' ) ? $listing->product : $listing->product()->with( [ 'unit_quantities.unit', 'category', 'brand', 'galleries' ] )->first();

        if ( ! $product ) {
            return 'off';
        }

        if ( $listing->pushed_hash !== $this->hash( $product, $listing ) ) {
            return 'pending';
        }

        return $listing->published ? 'online' : 'off';
    }

    /**
     * SKU used on the shop: the shop product it was linked to, else the POS reference.
     */
    public function webSku( Product $product ): string
    {
        return (string) ( $product->hd_web_sku ?: ( $product->sku ?: 'POS-' . $product->id ) );
    }

    /**
     * Sends the published products whose content changed (and the products just
     * unpublished, so they are hidden online).
     *
     * @return array{sent: int, created: int, updated: int, images: int, errors: int}
     */
    public function push( bool $force = false ): array
    {
        $summary = [ 'sent' => 0, 'created' => 0, 'updated' => 0, 'images' => 0, 'errors' => 0 ];

        $listings = WebListing::with( [ 'product.unit_quantities.unit', 'product.category', 'product.brand', 'product.galleries' ] )
            ->where( fn( $query ) => $query->where( 'published', true )->orWhereNotNull( 'pushed_at' ) )
            ->get()
            ->filter( fn( WebListing $listing ) => $listing->product !== null );

        $due = $listings->filter( fn( WebListing $listing ) => $force || $listing->pushed_hash !== $this->hash( $listing->product, $listing ) )->values();

        foreach ( $due->chunk( self::CHUNK ) as $chunk ) {
            try {
                $products = $chunk->map( function ( WebListing $listing ) use ( &$summary ) {
                    $summary[ 'images' ] += $this->uploadImages( $listing );

                    return $this->payload( $listing->product, $listing );
                } )->values();

                $result = $this->shop->client()->post( 'catalog', [
                    'categories' => $this->categoriesPayload( $chunk ),
                    'brands' => $this->brandsPayload( $chunk ),
                    'products' => $products->toArray(),
                ] )->throw()->json();

                foreach ( $chunk as $listing ) {
                    $listing->pushed_hash = $this->hash( $listing->product, $listing );
                    $listing->pushed_at = now();
                    $listing->push_error = null;
                    $listing->save();

                    if ( $listing->published && ! $listing->product->hd_web_sku ) {
                        $listing->product->hd_web_sku = $this->webSku( $listing->product );
                        $listing->product->save();
                    }
                }

                $summary[ 'sent' ] += $chunk->count();
                $summary[ 'created' ] += (int) ( $result[ 'created' ] ?? 0 );
                $summary[ 'updated' ] += (int) ( $result[ 'updated' ] ?? 0 );
            } catch ( Throwable $exception ) {
                $message = Str::limit( $this->shopError( $exception ), 300 );
                $summary[ 'errors' ] += $chunk->count();
                WebListing::whereIn( 'id', $chunk->pluck( 'id' ) )->update( [ 'push_error' => $message ] );
                ns()->option->set( 'hd_webshop_last_catalog_error', $message );
            }
        }

        if ( $summary[ 'errors' ] === 0 ) {
            ns()->option->set( 'hd_webshop_last_catalog_error', '' );
        }

        if ( $summary[ 'sent' ] > 0 ) {
            ns()->option->set( 'hd_webshop_stock_hash', '' );
        }

        ns()->option->set( 'hd_webshop_last_catalog_push_at', ns()->date->toDateTimeString() );

        return $summary;
    }

    /**
     * Hides on the shop every product the POS has not published (demo catalogue…).
     *
     * @return array{hidden: int}
     */
    public function hideOthers(): array
    {
        $keep = WebListing::with( 'product' )->where( 'published', true )->get()
            ->filter( fn( WebListing $listing ) => $listing->product !== null )
            ->map( fn( WebListing $listing ) => $this->webSku( $listing->product ) )
            ->values();

        if ( $keep->isEmpty() ) {
            throw new NotAllowedException( __( 'Publiez au moins un produit avant de masquer le reste du catalogue en ligne.' ) );
        }

        $result = $this->shop->client()->post( 'catalog/hide-others', [ 'keepSkus' => $keep->toArray(), 'hideEmptyCategories' => true ] )->throw()->json();

        return [ 'hidden' => (int) ( $result[ 'hidden' ] ?? 0 ) ];
    }

    /**
     * Deletes for good, on the shop, everything the POS does not manage (demo catalogue, old articles),
     * with their photos and the categories and brands left empty. Products sent by the POS are never touched.
     *
     * @return array{products: int, categories: int, brands: int, images: int}
     */
    public function purgeOthers(): array
    {
        $keep = WebListing::with( 'product' )->get()
            ->filter( fn( WebListing $listing ) => $listing->product !== null && ( $listing->published || $listing->pushed_at ) )
            ->map( fn( WebListing $listing ) => $this->webSku( $listing->product ) )
            ->values();

        $result = $this->shop->client()->timeout( 120 )->post( 'catalog/purge-others', [ 'keepSkus' => $keep->toArray() ] )->throw()->json();

        return [
            'products' => (int) ( $result[ 'products' ] ?? 0 ),
            'categories' => (int) ( $result[ 'categories' ] ?? 0 ),
            'brands' => (int) ( $result[ 'brands' ] ?? 0 ),
            'images' => (int) ( $result[ 'images' ] ?? 0 ),
        ];
    }

    /**
     * Arabic and English versions of the product texts, written by Gemini.
     *
     * @param array<string, mixed> $current texts typed in the editor (French name, description…)
     * @return array<string, string>
     */
    public function translate( Product $product, array $current = [] ): array
    {
        $apiKey = (string) $this->assistant->get( 'api_key' );

        if ( $apiKey === '' ) {
            throw new NotAllowedException( __( 'Ajoutez une clé Gemini dans Assistant IA › Réglages pour traduire automatiquement.' ) );
        }

        $source = array_filter( [
            'name' => trim( (string) ( $current[ 'name' ] ?? $product->name ) ),
            'short' => trim( (string) ( $current[ 'short_fr' ] ?? '' ) ),
            'description' => trim( strip_tags( (string) ( $current[ 'description' ] ?? $product->description ) ) ),
        ] );

        $result = $this->gemini->generate(
            $apiKey,
            (string) $this->assistant->get( 'model' ),
            [ [ 'role' => 'user', 'parts' => [ [ 'text' => json_encode( $source, JSON_UNESCAPED_UNICODE ) ] ] ] ],
            'You translate French dental product texts for an Algerian online shop. Answer with JSON only, no markdown: '
            . '{"name_ar":"","name_en":"","short_ar":"","short_en":"","description_ar":"","description_en":""}. '
            . 'Use Modern Standard Arabic. Keep brand names, model names, references, sizes and units (e.g. 3M, Filtek, A2, 4 g) unchanged. '
            . 'Leave a field empty when the French source for it is empty.',
            [],
            [ 'temperature' => 0.2, 'max_tokens' => 2048 ]
        );

        $text = collect( $result[ 'parts' ] )->pluck( 'text' )->filter()->implode( '' );
        $json = json_decode( trim( preg_replace( '/^```(?:json)?|```$/m', '', $text ) ), true );

        if ( ! is_array( $json ) ) {
            throw new NotAllowedException( __( 'La traduction automatique n\'a pas abouti, réessayez.' ) );
        }

        return collect( [ 'name_ar', 'name_en', 'short_ar', 'short_en', 'description_ar', 'description_en' ] )
            ->mapWithKeys( fn( $key ) => [ $key => Str::limit( trim( (string) ( $json[ $key ] ?? '' ) ), str_starts_with( $key, 'description' ) ? 10000 : ( str_starts_with( $key, 'short' ) ? 400 : 191 ), '' ) ] )
            ->toArray();
    }

    /**
     * Product as sent to the shop (images are added from the uploaded keys).
     *
     * @return array<string, mixed>
     */
    public function payload( Product $product, WebListing $listing ): array
    {
        $unitQuantity = $product->unit_quantities->first();
        $price = (int) round( (float) ( $unitQuantity->sale_price ?? 0 ) );
        $compare = $listing->compare_at_price && $listing->compare_at_price > $price ? (int) round( $listing->compare_at_price ) : null;
        $description = trim( strip_tags( (string) $product->description ) );
        $keys = collect( $this->images( $product ) )->map( fn( $url ) => $listing->image_keys[ $url ] ?? null )->filter()->values();

        return array_filter( [
            'sku' => $this->webSku( $product ),
            'name' => array_filter( [ 'fr' => Str::limit( (string) $product->name, 200, '' ), 'ar' => $listing->name_ar, 'en' => $listing->name_en ] ),
            'short' => $listing->short_fr || $listing->short_ar || $listing->short_en ? [ 'fr' => $listing->short_fr, 'ar' => $listing->short_ar, 'en' => $listing->short_en ] : null,
            'description' => $description !== '' ? [ 'fr' => $description, 'ar' => $listing->description_ar, 'en' => $listing->description_en ] : null,
            'categoryRef' => $product->category_id ? 'pos-cat-' . $product->category_id : null,
            'brandRef' => $product->brand_id ? 'pos-brand-' . $product->brand_id : null,
            'price' => $price,
            'compareAtPrice' => $compare,
            'stock' => (int) max( 0, floor( (float) ( $unitQuantity->quantity ?? 0 ) ) ),
            'unit' => $unitQuantity?->unit?->name,
            'badge' => $listing->badge,
            'featured' => (bool) $listing->featured,
            'active' => $listing->published && $product->status === 'available',
            'images' => $keys->isNotEmpty() ? $keys->toArray() : null,
        ], fn( $value ) => $value !== null );
    }

    /**
     * Fingerprint of what is shown online (stock excluded: it follows every minute through the stock push).
     */
    public function hash( Product $product, WebListing $listing ): string
    {
        $payload = $this->payload( $product, $listing );
        unset( $payload[ 'stock' ], $payload[ 'images' ] );
        $payload[ 'image_sources' ] = $this->images( $product )->values()->toArray();
        $payload[ 'category' ] = $product->category?->name;
        $payload[ 'brand' ] = $product->brand?->name;
        $payload[ 'category_texts' ] = $product->category_id ? $this->categoryTexts( (int) $product->category_id ) : null;

        return sha1( json_encode( $payload ) );
    }

    /**
     * Photo URLs of a product, featured first.
     *
     * @return Collection<int, string>
     */
    public function images( Product $product ): Collection
    {
        return $product->galleries
            ->sortBy( fn( $image ) => [ $image->featured ? 0 : 1, $image->order, $image->id ] )
            ->pluck( 'url' )
            ->filter()
            ->take( 8 )
            ->values();
    }

    /**
     * Uploads the photos the shop does not have yet.
     */
    protected function uploadImages( WebListing $listing ): int
    {
        $keys = $listing->image_keys ?? [];
        $uploaded = 0;

        foreach ( $this->images( $listing->product ) as $url ) {
            if ( isset( $keys[ $url ] ) ) {
                continue;
            }

            $file = $this->readImage( $url );

            if ( ! $file ) {
                continue;
            }

            $response = $this->shop->client()->withBody( $file[ 'body' ], $file[ 'type' ] )->post( 'uploads' )->throw();
            $keys[ $url ] = (string) $response->json( 'key' );
            $uploaded++;
        }

        $listing->image_keys = array_intersect_key( $keys, array_flip( $this->images( $listing->product )->toArray() ) );

        if ( $listing->isDirty( 'image_keys' ) ) {
            $listing->save();
        }

        return $uploaded;
    }

    /**
     * Reads a product photo from the POS storage (or downloads it when it is a remote URL).
     *
     * @return array{body: string, type: string}|null
     */
    protected function readImage( string $url ): ?array
    {
        $path = (string) parse_url( $url, PHP_URL_PATH );
        $extension = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
        $type = self::IMAGE_TYPES[ $extension ] ?? null;

        if ( ! $type ) {
            return null;
        }

        $relative = str_contains( $path, '/storage/' ) ? Str::after( $path, '/storage/' ) : null;

        if ( $relative && Storage::disk( 'public' )->exists( $relative ) ) {
            $body = Storage::disk( 'public' )->get( $relative );
        } elseif ( preg_match( '#^https?://#i', $url ) ) {
            try {
                $response = Http::timeout( 15 )->get( $url );
                $body = $response->successful() ? $response->body() : null;
            } catch ( Throwable ) {
                $body = null;
            }
        } else {
            $body = null;
        }

        if ( ! $body || strlen( $body ) > 8 * 1024 * 1024 ) {
            return null;
        }

        return [ 'body' => $body, 'type' => $type ];
    }

    /**
     * @param Collection<int, WebListing> $listings
     * @return array<int, array<string, mixed>>
     */
    protected function categoriesPayload( Collection $listings ): array
    {
        $ids = $listings->pluck( 'product.category_id' )->filter()->unique();

        return ProductCategory::whereIn( 'id', $ids )->get()->map( function ( ProductCategory $category ) {
            $texts = $this->categoryTexts( $category->id );

            return [
                'ref' => 'pos-cat-' . $category->id,
                'name' => array_filter( [ 'fr' => Str::limit( (string) $category->name, 120, '' ), 'ar' => $texts[ 'ar' ] ?? null, 'en' => $texts[ 'en' ] ?? null ] ),
                'sortOrder' => (int) $category->position,
                'active' => true,
            ];
        } )->values()->toArray();
    }

    /**
     * @param Collection<int, WebListing> $listings
     * @return array<int, array<string, mixed>>
     */
    protected function brandsPayload( Collection $listings ): array
    {
        $ids = $listings->pluck( 'product.brand_id' )->filter()->unique();

        return Brand::whereIn( 'id', $ids )->get()->map( fn( Brand $brand ) => array_filter( [
            'ref' => 'pos-brand-' . $brand->id,
            'name' => Str::limit( (string) $brand->name, 120, '' ),
            'country' => $brand->country ? Str::limit( (string) $brand->country, 80, '' ) : null,
            'active' => true,
        ], fn( $value ) => $value !== null ) )->values()->toArray();
    }

    /**
     * Arabic / English names of a POS category on the shop.
     *
     * @return array{ar?: string, en?: string}
     */
    public function categoryTexts( int $categoryId ): array
    {
        $all = json_decode( (string) ns()->option->get( 'hd_webshop_category_texts', '{}' ), true ) ?: [];

        return $all[ (string) $categoryId ] ?? [];
    }

    /**
     * @param array<int|string, array{ar?: string|null, en?: string|null}> $texts
     */
    public function saveCategoryTexts( array $texts ): void
    {
        $all = json_decode( (string) ns()->option->get( 'hd_webshop_category_texts', '{}' ), true ) ?: [];

        foreach ( $texts as $id => $values ) {
            $all[ (string) (int) $id ] = array_filter( [
                'ar' => trim( (string) ( $values[ 'ar' ] ?? '' ) ),
                'en' => trim( (string) ( $values[ 'en' ] ?? '' ) ),
            ] );
        }

        ns()->option->set( 'hd_webshop_category_texts', json_encode( $all, JSON_UNESCAPED_UNICODE ) );
    }

    /**
     * Categories with their online names, for the catalogue manager.
     *
     * @return array<int, array<string, mixed>>
     */
    public function categories(): array
    {
        return ProductCategory::orderBy( 'position' )->orderBy( 'name' )->get( [ 'id', 'name' ] )->map( fn( ProductCategory $category ) => [
            'id' => $category->id,
            'name' => $category->name,
            'ar' => $this->categoryTexts( $category->id )[ 'ar' ] ?? '',
            'en' => $this->categoryTexts( $category->id )[ 'en' ] ?? '',
        ] )->toArray();
    }

    /**
     * Arabic / English category names written by Gemini (only the missing ones).
     *
     * @return array<int, array{ar: string, en: string}>
     */
    public function translateCategories(): array
    {
        $apiKey = (string) $this->assistant->get( 'api_key' );

        if ( $apiKey === '' ) {
            throw new NotAllowedException( __( 'Ajoutez une clé Gemini dans Assistant IA › Réglages pour traduire automatiquement.' ) );
        }

        $missing = collect( $this->categories() )->filter( fn( $category ) => $category[ 'ar' ] === '' || $category[ 'en' ] === '' )->mapWithKeys( fn( $category ) => [ $category[ 'id' ] => $category[ 'name' ] ] );

        if ( $missing->isEmpty() ) {
            return [];
        }

        $result = $this->gemini->generate(
            $apiKey,
            (string) $this->assistant->get( 'model' ),
            [ [ 'role' => 'user', 'parts' => [ [ 'text' => json_encode( $missing, JSON_UNESCAPED_UNICODE ) ] ] ] ],
            'Translate these French dental product category names for an Algerian online shop. Answer with JSON only, no markdown, '
            . 'keyed by the same ids: {"<id>": {"ar": "...", "en": "..."}}. Use Modern Standard Arabic.',
            [],
            [ 'temperature' => 0.2, 'max_tokens' => 2048 ]
        );

        $text = collect( $result[ 'parts' ] )->pluck( 'text' )->filter()->implode( '' );
        $json = json_decode( trim( preg_replace( '/^```(?:json)?|```$/m', '', $text ) ), true );

        if ( ! is_array( $json ) ) {
            throw new NotAllowedException( __( 'La traduction automatique n\'a pas abouti, réessayez.' ) );
        }

        $texts = collect( $json )->only( $missing->keys()->map( fn( $id ) => (string) $id )->toArray() )
            ->map( fn( $values ) => [ 'ar' => Str::limit( trim( (string) ( $values[ 'ar' ] ?? '' ) ), 120, '' ), 'en' => Str::limit( trim( (string) ( $values[ 'en' ] ?? '' ) ), 120, '' ) ] )
            ->toArray();

        $this->saveCategoryTexts( $texts );

        return $texts;
    }

    protected function shopError( Throwable $exception ): string
    {
        return $this->shop->explain( $exception );
    }
}
