<?php

namespace App\Services\HDental;

use App\Exceptions\NotAllowedException;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\HDental\ChatConversation;
use App\Models\HDental\CustomerProfile;
use App\Models\HDental\Invoice;
use App\Models\HDental\WebListing;
use App\Models\HDental\WebOrder;
use App\Models\Product;
use App\Models\ProductUnitQuantity;
use App\Services\CustomerService;
use App\Services\HDental\Assistant\HostedAssistant;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Link between the POS and the H Dental online shop (NestJS on Cloudflare).
 *
 * - Orders are pulled every minute from /api/integration/orders (cursor on
 *   updated_at) and also received instantly through a signed webhook.
 * - Status changes made in the POS are pushed back to the shop.
 * - Stock and prices of linked products are pushed to the shop (POS = stock master).
 * - The online catalogue (published products, categories, photos) is managed
 *   from the POS through WebCatalogService.
 */
class WebShopService
{
    public function __construct(
        protected InvoiceService $invoices,
        protected CatalogService $catalog,
        protected ActivityLogger $logger,
    ) {
        // ...
    }

    /**
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        $key = $this->apiKey();

        return [
            'enabled' => ns()->option->get( 'hd_webshop_enabled', 'no' ) === 'yes',
            'url' => (string) ns()->option->get( 'hd_webshop_url', '' ),
            'has_key' => $key !== '',
            'key_hint' => $key !== '' ? '••••' . substr( $key, -4 ) : '',
            'push_stock' => ns()->option->get( 'hd_webshop_push_stock', 'yes' ) === 'yes',
            'last_sync_at' => ns()->option->get( 'hd_webshop_last_sync_at' ),
            'last_error' => ns()->option->get( 'hd_webshop_last_error' ),
            'last_stock_push_at' => ns()->option->get( 'hd_webshop_last_stock_push_at' ),
            'webhook_url' => ns()->url( '/api/hdental/public/webshop/webhook' ),
            'linked_products' => Product::whereNotNull( 'hd_web_sku' )->count(),
            'show_prices' => ns()->option->get( 'hd_webshop_show_prices', 'yes' ) === 'yes',
            'facebook_url' => (string) ns()->option->get( 'hd_webshop_facebook_url', '' ),
            'instagram_url' => (string) ns()->option->get( 'hd_webshop_instagram_url', '' ),
            'youtube_url' => (string) ns()->option->get( 'hd_webshop_youtube_url', '' ),
            'shop_contact' => $this->shopSettingsPayload(),
            'shop_settings_pushed_at' => ns()->option->get( 'hd_webshop_settings_pushed_at' ),
            'shop_settings_error' => ns()->option->get( 'hd_webshop_settings_error' ),
        ];
    }

    /**
     * Shop settings managed from the POS: prices shown or "on request", contact details of the company
     * (Paramètres › Société) and social pages.
     *
     * @return array<string, mixed>
     */
    public function shopSettingsPayload(): array
    {
        $company = app( CompanyService::class );
        $phones = array_filter( [ $company->get( 'hd_company_phone' ), $company->get( 'hd_company_phone2' ) ] );

        return [
            'show_prices' => ns()->option->get( 'hd_webshop_show_prices', 'yes' ) === 'yes',
            'contact_phone' => implode( ' / ', $phones ),
            'contact_email' => (string) $company->get( 'hd_company_email', '' ),
            'contact_address' => trim( implode( ', ', array_filter( [ $company->get( 'hd_company_address' ), $company->get( 'hd_company_city' ) ] ) ) ),
            'facebook_url' => (string) ns()->option->get( 'hd_webshop_facebook_url', '' ),
            'instagram_url' => (string) ns()->option->get( 'hd_webshop_instagram_url', '' ),
            'youtube_url' => (string) ns()->option->get( 'hd_webshop_youtube_url', '' ),
        ];
    }

    /**
     * Sends the shop settings when they changed since the last successful send (or always with $force).
     */
    public function pushShopSettings( bool $force = false ): bool
    {
        $payload = $this->shopSettingsPayload();
        $hash = hash( 'sha256', json_encode( $payload ) );

        if ( ! $force && $hash === ns()->option->get( 'hd_webshop_settings_hash' ) ) {
            return false;
        }

        try {
            $this->client()->post( 'shop-settings', $payload )->throw();
        } catch ( Throwable $exception ) {
            ns()->option->set( 'hd_webshop_settings_error', Str::limit( $this->explain( $exception ), 300 ) );

            throw $exception;
        }

        ns()->option->set( 'hd_webshop_settings_hash', $hash );
        ns()->option->set( 'hd_webshop_settings_pushed_at', ns()->date->toDateTimeString() );
        ns()->option->set( 'hd_webshop_settings_error', '' );

        return true;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function saveSettings( array $data ): void
    {
        ns()->option->set( 'hd_webshop_enabled', ! empty( $data[ 'enabled' ] ) ? 'yes' : 'no' );
        ns()->option->set( 'hd_webshop_url', rtrim( trim( (string) ( $data[ 'url' ] ?? '' ) ), '/' ) );
        ns()->option->set( 'hd_webshop_push_stock', ( $data[ 'push_stock' ] ?? true ) ? 'yes' : 'no' );

        if ( array_key_exists( 'show_prices', $data ) ) {
            ns()->option->set( 'hd_webshop_show_prices', $data[ 'show_prices' ] ? 'yes' : 'no' );
        }

        foreach ( [ 'facebook_url', 'instagram_url', 'youtube_url' ] as $field ) {
            if ( array_key_exists( $field, $data ) ) {
                ns()->option->set( 'hd_webshop_' . $field, trim( (string) $data[ $field ] ) );
            }
        }

        if ( ! empty( $data[ 'api_key' ] ) ) {
            ns()->option->set( 'hd_webshop_api_key', Crypt::encryptString( trim( (string) $data[ 'api_key' ] ) ) );
        }
    }

    public function apiKey(): string
    {
        $stored = ns()->option->get( 'hd_webshop_api_key' );

        if ( empty( $stored ) ) {
            return '';
        }

        try {
            return Crypt::decryptString( $stored );
        } catch ( Throwable ) {
            return '';
        }
    }

    public function isConfigured(): bool
    {
        return ns()->option->get( 'hd_webshop_url' ) && strlen( $this->apiKey() ) >= 24;
    }

    public function isEnabled(): bool
    {
        return ns()->option->get( 'hd_webshop_enabled', 'no' ) === 'yes' && $this->isConfigured();
    }

    public function client(): PendingRequest
    {
        if ( ! $this->isConfigured() ) {
            throw new NotAllowedException( __( 'La boutique en ligne n\'est pas configurée (adresse et clé d\'intégration).' ) );
        }

        return Http::baseUrl( ns()->option->get( 'hd_webshop_url' ) . '/api/integration' )
            ->withToken( $this->apiKey() )
            ->acceptJson()
            ->asJson()
            ->timeout( 20 )
            ->connectTimeout( 8 );
    }

    /**
     * @return array<string, mixed>
     */
    public function testConnection(): array
    {
        $response = $this->client()->get( 'ping' );

        if ( $response->status() === 401 ) {
            throw new NotAllowedException( __( 'La boutique a refusé la clé d\'intégration. Vérifiez qu\'elle est identique des deux côtés.' ) );
        }

        if ( $response->status() === 503 ) {
            throw new NotAllowedException( __( 'L\'intégration n\'est pas activée sur la boutique (secret POS_API_KEY manquant).' ) );
        }

        $response->throw();

        return $response->json();
    }

    /**
     * Full synchronisation: pending status pushes, new orders, stock.
     *
     * @return array<string, mixed>
     */
    public function sync( bool $forceStock = false ): array
    {
        $summary = [ 'orders' => 0, 'new' => 0, 'assistant' => null, 'catalog' => null, 'stock' => null, 'retried' => 0 ];

        try {
            $summary[ 'retried' ] = $this->retryPendingPushes();

            /**
             * Conversations first: orders taken by the assistant are then linked to them.
             * An assistant error is recorded on its own and does not stop the orders.
             */
            try {
                $summary[ 'assistant' ] = app( HostedAssistant::class )->sync();
            } catch ( Throwable ) {
                $summary[ 'assistant' ] = null;
            }

            [ $summary[ 'orders' ], $summary[ 'new' ] ] = $this->pullOrders();

            $summary[ 'catalog' ] = app( WebCatalogService::class )->push();

            /**
             * Prices shown or not, contact details: sent when they changed (e.g. company settings edited).
             */
            try {
                $summary[ 'settings' ] = $this->pushShopSettings();
            } catch ( Throwable ) {
                $summary[ 'settings' ] = null;
            }

            if ( ns()->option->get( 'hd_webshop_push_stock', 'yes' ) === 'yes' ) {
                $summary[ 'stock' ] = $this->pushStock( $forceStock );
            }

            ns()->option->set( 'hd_webshop_last_sync_at', ns()->date->toDateTimeString() );
            ns()->option->set( 'hd_webshop_last_error', '' );
        } catch ( Throwable $exception ) {
            ns()->option->set( 'hd_webshop_last_error', Str::limit( $this->explain( $exception ), 300 ) );

            throw $exception;
        }

        return $summary;
    }

    /**
     * @return array{0: int, 1: int} [received, new]
     */
    public function pullOrders(): array
    {
        $cursor = (string) ns()->option->get( 'hd_webshop_cursor', '1970-01-01 00:00:00' );
        $received = 0;
        $new = 0;

        for ( $page = 0; $page < 20; $page++ ) {
            $response = $this->client()->get( 'orders', [ 'updated_since' => $cursor, 'limit' => 100 ] )->throw();
            $orders = $response->json( 'data' ) ?? [];

            foreach ( $orders as $payload ) {
                $existed = WebOrder::where( 'number', $payload[ 'number' ] ?? '' )->exists();
                $this->upsert( $payload, in_array( $payload[ 'source' ] ?? '', [ WebOrder::SOURCE_ASSISTANT, WebOrder::SOURCE_WHATSAPP ], true ) ? $payload[ 'source' ] : WebOrder::SOURCE_WEB );
                $received++;
                $new += $existed ? 0 : 1;
            }

            $next = (string) ( $response->json( 'nextCursor' ) ?? $cursor );
            $advanced = $next !== $cursor;
            $cursor = $next;
            ns()->option->set( 'hd_webshop_cursor', $cursor );

            if ( count( $orders ) < 100 || ! $advanced ) {
                break;
            }
        }

        return [ $received, $new ];
    }

    /**
     * Creates or refreshes a web order from the shop payload.
     *
     * @param array<string, mixed> $payload
     */
    public function upsert( array $payload, string $source = WebOrder::SOURCE_WEB ): WebOrder
    {
        $number = strtoupper( trim( (string) ( $payload[ 'number' ] ?? '' ) ) );

        if ( $number === '' ) {
            throw new NotAllowedException( __( 'Commande web sans numéro.' ) );
        }

        return DB::transaction( function () use ( $payload, $number, $source ) {
            $order = WebOrder::where( 'number', $number )->lockForUpdate()->first() ?? new WebOrder( [ 'number' => $number, 'source' => $source ] );
            $webUpdatedAt = ! empty( $payload[ 'updatedAt' ] ) ? Carbon::parse( $payload[ 'updatedAt' ] ) : now();

            /**
             * A status changed in the POS but not yet delivered to the shop wins
             * over an older shop status.
             */
            $keepLocalStatus = $order->exists && $order->push_error && $order->web_updated_at && $webUpdatedAt->lessThanOrEqualTo( $order->updated_at );

            $order->fill( [
                'web_id' => $payload[ 'id' ] ?? $order->web_id,
                'customer_name' => (string) ( $payload[ 'customer' ][ 'fullName' ] ?? $order->customer_name ?? '' ),
                'email' => $payload[ 'customer' ][ 'email' ] ?? null,
                'phone' => $payload[ 'customer' ][ 'phone' ] ?? null,
                'company' => $payload[ 'customer' ][ 'company' ] ?? null,
                'country' => $payload[ 'shipping' ][ 'country' ] ?? 'DZ',
                'wilaya' => $payload[ 'shipping' ][ 'wilaya' ] ?? null,
                'commune' => $payload[ 'shipping' ][ 'commune' ] ?? null,
                'address' => $payload[ 'shipping' ][ 'address' ] ?? null,
                'notes' => $payload[ 'notes' ] ?? null,
                'payment_method' => $payload[ 'paymentMethod' ] ?? null,
                'locale' => $payload[ 'locale' ] ?? 'fr',
                'subtotal' => (float) ( $payload[ 'subtotal' ] ?? 0 ),
                'shipping_fee' => (float) ( $payload[ 'shippingFee' ] ?? 0 ),
                'total' => (float) ( $payload[ 'total' ] ?? 0 ),
                'items' => collect( $payload[ 'items' ] ?? [] )->map( fn( $item ) => [
                    'sku' => (string) ( $item[ 'sku' ] ?? '' ),
                    'name' => (string) ( $item[ 'name' ] ?? '' ),
                    'image' => $this->absoluteUrl( $item[ 'image' ] ?? null ),
                    'unit_price' => (float) ( $item[ 'unitPrice' ] ?? 0 ),
                    'quantity' => (float) ( $item[ 'quantity' ] ?? 0 ),
                    'line_total' => (float) ( $item[ 'lineTotal' ] ?? 0 ),
                ] )->values()->toArray(),
                'events' => $payload[ 'events' ] ?? [],
                'placed_at' => ! empty( $payload[ 'createdAt' ] ) ? Carbon::parse( $payload[ 'createdAt' ] ) : ( $order->placed_at ?? now() ),
                'web_updated_at' => $webUpdatedAt,
            ] );

            if ( ! $keepLocalStatus && in_array( $payload[ 'status' ] ?? '', WebOrder::STATUSES ) ) {
                $order->status = $payload[ 'status' ];
            }

            if ( ! empty( $payload[ 'conversationToken' ] ) && ! $order->conversation_id ) {
                $order->conversation_id = ChatConversation::where( 'token', $payload[ 'conversationToken' ] )->value( 'id' );
            }

            $isNew = ! $order->exists;
            $order->save();

            if ( $isNew ) {
                $this->logger->log( 'created', 'webshop', sprintf(
                    __( 'Commande web %s reçue de %s (%s)' ),
                    $order->number,
                    $order->customer_name,
                    ns()->currency->define( $order->total )->format()
                ), $order, $order->number );
            }

            return $order;
        } );
    }

    /**
     * Verifies the HMAC-SHA256 signature sent by the shop and stores the order.
     */
    public function handleWebhook( string $body, ?string $signature ): ?WebOrder
    {
        $key = $this->apiKey();

        if ( strlen( $key ) < 24 || ! $signature ) {
            return null;
        }

        $expected = 'sha256=' . hash_hmac( 'sha256', $body, $key );

        if ( ! hash_equals( $expected, trim( $signature ) ) ) {
            return null;
        }

        $data = json_decode( $body, true );

        if ( ! is_array( $data ) || empty( $data[ 'order' ][ 'number' ] ) ) {
            return null;
        }

        $source = $data[ 'order' ][ 'source' ] ?? WebOrder::SOURCE_WEB;

        return $this->upsert( $data[ 'order' ], in_array( $source, [ WebOrder::SOURCE_ASSISTANT, WebOrder::SOURCE_WHATSAPP ], true ) ? $source : WebOrder::SOURCE_WEB );
    }

    /**
     * Product line of a web order matched to the POS catalogue.
     *
     * @return array<int, array<string, mixed>>
     */
    public function mappedItems( WebOrder $order ): array
    {
        $skus = collect( $order->items ?? [] )->pluck( 'sku' )->filter()->unique();
        $products = Product::with( 'unit_quantities.unit' )
            ->where( fn( $query ) => $query->whereIn( 'hd_web_sku', $skus )->orWhereIn( 'sku', $skus ) )
            ->get();

        return collect( $order->items ?? [] )->map( function ( $item ) use ( $products ) {
            $product = $products->firstWhere( 'hd_web_sku', $item[ 'sku' ] ) ?? $products->firstWhere( 'sku', $item[ 'sku' ] );
            $unitQuantity = $product?->unit_quantities->first();

            return array_merge( $item, [
                'product_id' => $product?->id,
                'product_name' => $product?->name,
                'product_sku' => $product?->sku,
                'unit_quantity_id' => $unitQuantity?->id,
                'unit_id' => $unitQuantity?->unit_id,
                'unit_name' => $unitQuantity?->unit->name ?? null,
                'stock' => $unitQuantity ? (float) $unitQuantity->quantity : null,
                'enough_stock' => $unitQuantity ? (float) $unitQuantity->quantity >= (float) $item[ 'quantity' ] : false,
            ] );
        } )->values()->toArray();
    }

    /**
     * Changes the status locally and on the shop.
     */
    public function updateStatus( WebOrder $order, string $status, ?string $note = null, bool $notify = true ): WebOrder
    {
        if ( ! in_array( $status, WebOrder::STATUSES ) ) {
            throw new NotAllowedException( __( 'Statut de commande inconnu.' ) );
        }

        $order->status = $status;
        $order->events = array_merge( $order->events ?? [], [ [ 'status' => $status, 'note' => $note, 'createdAt' => now()->toDateTimeString(), 'by' => 'pos' ] ] );
        $order->save();

        if ( $order->isFromWeb() ) {
            $this->pushStatus( $order, $note, $notify );
        }

        $this->logger->log( 'updated', 'webshop', sprintf( __( 'Commande web %s : statut « %s »' ), $order->number, $status ), $order, $order->number );

        return $order->fresh();
    }

    protected function pushStatus( WebOrder $order, ?string $note, bool $notify ): void
    {
        try {
            $response = $this->client()->post( 'orders/' . rawurlencode( $order->number ) . '/status', array_filter( [
                'status' => $order->status,
                'note' => $note,
                'notify' => $notify,
            ], fn( $value ) => $value !== null ) );

            $response->throw();
            $order->push_error = null;
            $order->web_updated_at = isset( $response->json()[ 'updatedAt' ] ) ? Carbon::parse( $response->json( 'updatedAt' ) ) : now();
        } catch ( Throwable $exception ) {
            $order->push_error = Str::limit( $exception->getMessage(), 300 );
        }

        $order->save();
    }

    public function retryPendingPushes(): int
    {
        $pending = WebOrder::whereNotNull( 'push_error' )
            ->where( fn( $query ) => $query->where( 'source', WebOrder::SOURCE_WEB )->orWhereNotNull( 'web_id' ) )
            ->limit( 20 )
            ->get();

        foreach ( $pending as $order ) {
            $this->pushStatus( $order, null, false );
        }

        return $pending->count();
    }

    /**
     * Sends stock and price of every linked product to the shop.
     *
     * @return array<string, mixed>|null
     */
    public function pushStock( bool $force = false ): ?array
    {
        $listings = WebListing::pluck( 'published', 'product_id' );
        $items = Product::with( 'unit_quantities' )
            ->whereNotNull( 'hd_web_sku' )
            ->get()
            ->map( function ( Product $product ) use ( $listings ) {
                $unitQuantity = $product->unit_quantities->first();

                /**
                 * A product managed from the catalogue is online only while it is published;
                 * a product only linked to a shop product follows its sale status.
                 */
                $online = $listings->has( $product->id ) ? (bool) $listings->get( $product->id ) : true;

                return [
                    'sku' => $product->hd_web_sku,
                    'stock' => (int) max( 0, floor( (float) ( $unitQuantity->quantity ?? 0 ) ) ),
                    'price' => (int) round( (float) ( $unitQuantity->sale_price ?? 0 ) ),
                    'active' => $online && $product->status === 'available',
                ];
            } )
            ->values();

        if ( $items->isEmpty() ) {
            return null;
        }

        $hash = md5( $items->toJson() );

        if ( ! $force && $hash === ns()->option->get( 'hd_webshop_stock_hash' ) ) {
            return [ 'updated' => 0, 'unchanged' => true ];
        }

        $result = [ 'updated' => 0, 'unknown' => [] ];

        foreach ( $items->chunk( 500 ) as $chunk ) {
            $response = $this->client()->post( 'stock', [ 'items' => $chunk->values()->toArray() ] )->throw();
            $result[ 'updated' ] += (int) $response->json( 'updated', 0 );
            $result[ 'unknown' ] = array_merge( $result[ 'unknown' ], $response->json( 'unknown', [] ) );
        }

        ns()->option->set( 'hd_webshop_stock_hash', $hash );
        ns()->option->set( 'hd_webshop_last_stock_push_at', ns()->date->toDateTimeString() );

        return $result;
    }

    /**
     * Shop catalogue with the matching POS product (linked, or suggested).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function productMatches(): Collection
    {
        try {
            $webProducts = collect( $this->client()->get( 'products' )->throw()->json() ?? [] );
        } catch ( NotAllowedException $exception ) {
            throw $exception;
        } catch ( Throwable $exception ) {
            throw new NotAllowedException( $this->explain( $exception ) );
        }

        $posProducts = Product::with( 'unit_quantities' )->excludeVariations()->get();

        return $webProducts->map( function ( $web ) use ( $posProducts ) {
            $linked = $posProducts->firstWhere( 'hd_web_sku', $web[ 'sku' ] );
            $suggested = $linked ? null : ( $posProducts->first( fn( Product $product ) => strcasecmp( (string) $product->sku, (string) $web[ 'sku' ] ) === 0 || ( $product->barcode && $product->barcode === $web[ 'sku' ] ) ) ?? $this->closestByName( $posProducts, (string) $web[ 'name' ] ) );

            return [
                'web_sku' => $web[ 'sku' ],
                'web_name' => $web[ 'name' ],
                'web_price' => (float) $web[ 'price' ],
                'web_stock' => (int) $web[ 'stock' ],
                'web_active' => (bool) $web[ 'active' ],
                'web_pos_managed' => (bool) ( $web[ 'posManaged' ] ?? false ),
                'product_id' => $linked?->id,
                'product_name' => $linked?->name,
                'product_sku' => $linked?->sku,
                'product_stock' => $linked ? (float) ( $linked->unit_quantities->first()->quantity ?? 0 ) : null,
                'suggestion' => $suggested ? [ 'id' => $suggested->id, 'name' => $suggested->name, 'sku' => $suggested->sku ] : null,
            ];
        } )->values();
    }

    protected function closestByName( Collection $products, string $name ): ?Product
    {
        $needle = Str::lower( Str::ascii( $name ) );
        $best = null;
        $bestScore = 0;

        foreach ( $products as $product ) {
            similar_text( $needle, Str::lower( Str::ascii( (string) $product->name ) ), $percent );

            if ( $percent > $bestScore ) {
                $bestScore = $percent;
                $best = $product;
            }
        }

        return $bestScore >= 62 ? $best : null;
    }

    /**
     * @param array<int, array{web_sku: string, product_id: int|null}> $links
     */
    public function saveLinks( array $links ): int
    {
        return DB::transaction( function () use ( $links ) {
            $count = 0;

            foreach ( $links as $link ) {
                $webSku = trim( (string) ( $link[ 'web_sku' ] ?? '' ) );

                if ( $webSku === '' ) {
                    continue;
                }

                Product::where( 'hd_web_sku', $webSku )->update( [ 'hd_web_sku' => null ] );

                if ( ! empty( $link[ 'product_id' ] ) ) {
                    Product::where( 'id', (int) $link[ 'product_id' ] )->update( [ 'hd_web_sku' => $webSku ] );
                    $count++;
                }
            }

            ns()->option->set( 'hd_webshop_stock_hash', '' );

            return $count;
        } );
    }

    /**
     * Turns a web order into a POS invoice (stock leaves the POS, customer
     * is found by phone/e-mail or created).
     *
     * @param array<string, mixed> $options
     */
    public function invoice( WebOrder $order, array $options = [] ): Invoice
    {
        if ( $order->order_id ) {
            throw new NotAllowedException( __( 'Cette commande web est déjà facturée.' ) );
        }

        if ( $order->status === WebOrder::STATUS_CANCELLED ) {
            throw new NotAllowedException( __( 'Une commande annulée ne peut pas être facturée.' ) );
        }

        $items = collect( $this->mappedItems( $order ) );
        $missing = $items->filter( fn( $item ) => empty( $item[ 'product_id' ] ) );

        if ( $missing->isNotEmpty() ) {
            throw new NotAllowedException( sprintf(
                __( 'Associez d\'abord ces produits de la boutique à des produits du POS : %s.' ),
                $missing->pluck( 'name' )->implode( ', ' )
            ) );
        }

        return DB::transaction( function () use ( $order, $items, $options ) {
            $customer = $this->customerFor( $order );
            $total = round( (float) $order->subtotal + (float) $order->shipping_fee, 2 );
            $paid = ! empty( $options[ 'paid' ] );

            $invoice = $this->invoices->create( [
                'customer_id' => $customer->id,
                'source_type' => Invoice::SOURCE_WEB,
                'source_id' => $order->id,
                // Shop prices are retail prices, final for the customer: the invoice adds no TVA on top.
                'apply_tva' => false,
                'notes' => trim( sprintf( __( 'Commande en ligne %s' ), $order->number ) . ( $order->notes ? ' — ' . $order->notes : '' ) ),
                'shipping' => (float) $order->shipping_fee,
                'items' => $items->map( fn( $item ) => [
                    'product_id' => $item[ 'product_id' ],
                    'unit_quantity_id' => $item[ 'unit_quantity_id' ],
                    'unit_id' => $item[ 'unit_id' ],
                    'name' => $item[ 'product_name' ],
                    'quantity' => $item[ 'quantity' ],
                    'unit_price' => $item[ 'unit_price' ],
                    'discount_percentage' => 0,
                ] )->toArray(),
                'payments' => $paid ? [ [
                    'identifier' => $options[ 'payment_identifier' ] ?? ( $order->payment_method === 'bank_transfer' ? 'bank-payment' : 'cash-payment' ),
                    'value' => $total,
                    'reference' => $order->number,
                ] ] : [],
            ] );

            $order->order_id = $invoice->order_id;
            $order->customer_id = $customer->id;
            $order->save();

            return $invoice;
        } );
    }

    protected function customerFor( WebOrder $order ): Customer
    {
        $digits = preg_replace( '/\D/', '', (string) $order->phone );
        $local = str_starts_with( $digits, '213' ) ? '0' . substr( $digits, 3 ) : $digits;

        $customer = $order->customer_id ? Customer::find( $order->customer_id ) : null;

        if ( ! $customer && $local !== '' ) {
            $customer = Customer::query()->get( [ 'id', 'phone', 'email', 'first_name', 'last_name', 'username' ] )
                ->first( function ( $candidate ) use ( $local ) {
                    $candidateDigits = preg_replace( '/\D/', '', (string) $candidate->phone );
                    $candidateLocal = str_starts_with( $candidateDigits, '213' ) ? '0' . substr( $candidateDigits, 3 ) : $candidateDigits;

                    return $candidateLocal !== '' && $candidateLocal === $local;
                } );
        }

        if ( ! $customer && $order->email ) {
            $customer = Customer::where( 'email', $order->email )->first();
        }

        if ( $customer ) {
            return $customer;
        }

        $slug = Str::slug( $order->customer_name ) ?: 'client-web';
        $email = $order->email && ! Customer::where( 'email', $order->email )->exists()
            ? $order->email
            : $slug . '-' . Str::lower( Str::random( 5 ) ) . '@clients.hdentalproducts.dz';

        $customer = app( CustomerService::class )->create( [
            'first_name' => $order->customer_name,
            'last_name' => '',
            'username' => $slug . '-' . Str::lower( Str::random( 5 ) ),
            'email' => $email,
            'password' => bcrypt( Str::random( 32 ) ),
            'phone' => $order->phone,
            'group_id' => CustomerGroup::where( 'name', $order->company ? 'Cabinets dentaires' : 'Particuliers' )->value( 'id' ),
            'address' => [],
        ] )[ 'data' ][ 'customer' ];

        $profile = CustomerProfile::firstOrNew( [ 'customer_id' => $customer->id ] );
        $profile->company_name = $order->company;
        $profile->address = trim( implode( ', ', array_filter( [ $order->address, $order->commune ] ) ) );
        $profile->city = $order->wilaya;
        $profile->save();

        return $customer;
    }

    /**
     * Deletes a web order (test orders): on the shop first (its stock comes back there), then in the POS.
     * An invoiced order stays: the invoice is a legal document.
     */
    public function deleteOrder( WebOrder $order ): void
    {
        if ( $order->order_id ) {
            throw new NotAllowedException( __( 'Cette commande est facturée : annulez d\'abord la facture (avoir), elle ne peut pas être supprimée.' ) );
        }

        if ( $order->isFromWeb() && $this->isConfigured() ) {
            try {
                $response = $this->client()->delete( 'orders/' . rawurlencode( $order->number ) );

                if ( $response->status() !== 404 ) {
                    $response->throw();
                }
            } catch ( Throwable $exception ) {
                throw new NotAllowedException( __( 'La commande n\'a pas pu être supprimée sur la boutique : ' ) . $this->explain( $exception ) );
            }
        }

        $this->logger->log( 'deleted', 'webshop', sprintf( __( 'Commande web %s supprimée' ), $order->number ), $order, $order->number );
        $order->delete();
    }

    /**
     * Error of a call to the shop, in words the team can act on.
     */
    public function explain( Throwable $exception ): string
    {
        if ( $exception instanceof ConnectionException ) {
            return __( 'La boutique est injoignable (réseau ou adresse incorrecte). Nouvel essai à la prochaine synchronisation.' );
        }

        if ( $exception instanceof RequestException ) {
            $code = (string) $exception->response->json( 'code', '' );

            return match ( true ) {
                $code === 'INTEGRATION_DISABLED' => __( 'La boutique n\'a pas encore la clé d\'intégration : ajoutez-la comme secret POS_API_KEY sur GitHub (dépôt de la boutique), puis redéployez.' ),
                $exception->response->status() === 401 => __( 'La boutique a refusé la clé d\'intégration : elle doit être identique dans le POS et dans le secret POS_API_KEY de la boutique.' ),
                $exception->response->serverError() => sprintf( __( 'La boutique a répondu par une erreur (%d). Nouvel essai à la prochaine synchronisation.' ), $exception->response->status() ),
                default => sprintf( __( 'La boutique a refusé la demande : %s' ), (string) $exception->response->json( 'message', $exception->response->status() ) ),
            };
        }

        return $exception->getMessage();
    }

    /**
     * Products shown on the shop: used by the assistant to link to product pages.
     */
    public function shopUrl(): string
    {
        return (string) ns()->option->get( 'hd_webshop_url', '' );
    }

    /**
     * Images of the shop are sent as paths (/api/media/…).
     */
    protected function absoluteUrl( ?string $path ): ?string
    {
        if ( ! $path || preg_match( '#^https?://#i', $path ) ) {
            return $path ?: null;
        }

        $base = $this->shopUrl();

        return $base !== '' ? rtrim( $base, '/' ) . '/' . ltrim( $path, '/' ) : $path;
    }

    public function stockOf( Product $product ): float
    {
        return (float) ProductUnitQuantity::where( 'product_id', $product->id )->sum( 'quantity' );
    }
}
