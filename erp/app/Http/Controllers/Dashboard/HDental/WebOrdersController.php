<?php

namespace App\Http\Controllers\Dashboard\HDental;

use App\Http\Controllers\DashboardController;
use App\Models\HDental\Invoice;
use App\Models\HDental\WebOrder;
use App\Models\Order;
use App\Services\HDental\WebShopService;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Commandes reçues de la boutique en ligne et de l'assistant (site, WhatsApp),
 * connexion à la boutique et correspondance des produits.
 */
class WebOrdersController extends DashboardController
{
    use Concerns;

    public function __construct( protected WebShopService $webShop )
    {
        // ...
    }

    public function index( Request $request )
    {
        $query = WebOrder::query()
            ->when( $request->query( 'status' ), fn( $query, $status ) => $query->where( 'status', $status ) )
            ->when( $request->query( 'source' ), fn( $query, $source ) => $query->where( 'source', $source ) )
            ->when( $request->query( 'from' ), fn( $query, $from ) => $query->where( 'placed_at', '>=', Carbon::parse( $from )->startOfDay() ) )
            ->when( $request->query( 'to' ), fn( $query, $to ) => $query->where( 'placed_at', '<=', Carbon::parse( $to )->endOfDay() ) )
            ->when( trim( (string) $request->query( 'search' ) ), function ( $query, $search ) {
                $query->where( fn( $query ) => $query
                    ->where( 'number', 'like', "%{$search}%" )
                    ->orWhere( 'customer_name', 'like', "%{$search}%" )
                    ->orWhere( 'phone', 'like', "%{$search}%" )
                    ->orWhere( 'email', 'like', "%{$search}%" )
                    ->orWhere( 'wilaya', 'like', "%{$search}%" ) );
            } )
            ->orderByRaw( "CASE WHEN status = 'pending' THEN 0 ELSE 1 END" )
            ->orderByDesc( 'placed_at' );

        $counts = WebOrder::selectRaw( 'status, COUNT(*) as total' )->groupBy( 'status' )->pluck( 'total', 'status' );

        return $this->paginated( $query->paginate( min( 100, max( 5, (int) $request->query( 'per_page', 20 ) ) ) ), fn( WebOrder $order ) => $this->row( $order ), [
            'counts' => $counts,
            'unseen' => WebOrder::whereNull( 'seen_at' )->count(),
            'shop' => [
                'enabled' => $this->webShop->isEnabled(),
                'configured' => $this->webShop->isConfigured(),
                'last_sync_at' => ns()->option->get( 'hd_webshop_last_sync_at' ),
                'last_error' => ns()->option->get( 'hd_webshop_last_error' ),
            ],
        ] );
    }

    public function show( WebOrder $webOrder )
    {
        if ( ! $webOrder->seen_at ) {
            $webOrder->seen_at = now();
            $webOrder->saveQuietly();
        }

        $order = $webOrder->order_id ? Order::find( $webOrder->order_id ) : null;
        $invoiceNumber = $order ? Invoice::where( 'order_id', $order->id )->value( 'number' ) : null;

        return array_merge( $this->row( $webOrder ), [
            'company' => $webOrder->company,
            'address' => $webOrder->address,
            'commune' => $webOrder->commune,
            'country' => $webOrder->country,
            'notes' => $webOrder->notes,
            'locale' => $webOrder->locale,
            'subtotal' => (float) $webOrder->subtotal,
            'shipping_fee' => (float) $webOrder->shipping_fee,
            'items' => $this->webShop->mappedItems( $webOrder ),
            'events' => collect( $webOrder->events ?? [] )->values(),
            'push_error' => $webOrder->push_error,
            'conversation_id' => $webOrder->conversation_id,
            'customer_id' => $webOrder->customer_id,
            'invoice' => $order ? [
                'id' => $order->id,
                'code' => $invoiceNumber ?: $order->code,
                'total' => (float) $order->total,
                'payment_status' => $order->payment_status,
                'url' => ns()->url( '/dashboard/factures/' . $order->id ),
            ] : null,
        ] );
    }

    public function updateStatus( Request $request, WebOrder $webOrder )
    {
        $data = $request->validate( [
            'status' => 'required|in:' . implode( ',', WebOrder::STATUSES ),
            'note' => 'nullable|string|max:500',
            'notify' => 'nullable|boolean',
        ], [ 'status.in' => __( 'Statut de commande inconnu.' ) ] );

        $order = $this->webShop->updateStatus( $webOrder, $data[ 'status' ], $data[ 'note' ] ?? null, (bool) ( $data[ 'notify' ] ?? true ) );

        return $this->success(
            $order->push_error
                ? __( 'Statut enregistré. La boutique sera mise à jour dès qu\'elle répond.' )
                : __( 'Statut mis à jour.' ),
            $this->row( $order )
        );
    }

    public function destroy( WebOrder $webOrder )
    {
        $number = $webOrder->number;
        $this->webShop->deleteOrder( $webOrder );

        return $this->success( sprintf( __( 'Commande %s supprimée.' ), $number ) );
    }

    public function invoice( Request $request, WebOrder $webOrder )
    {
        $data = $request->validate( [
            'paid' => 'nullable|boolean',
            'payment_identifier' => 'nullable|string|max:60',
            'confirm' => 'nullable|boolean',
        ] );

        $invoice = $this->webShop->invoice( $webOrder, $data );

        if ( ( $data[ 'confirm' ] ?? true ) && $webOrder->status === WebOrder::STATUS_PENDING ) {
            $this->webShop->updateStatus( $webOrder->fresh(), WebOrder::STATUS_CONFIRMED, __( 'Commande confirmée et facturée.' ) );
        }

        $order = Order::find( $invoice->order_id );

        return $this->success( sprintf( __( 'Facture %s créée.' ), $invoice->number ?: $order?->code ), [
            'order_id' => $invoice->order_id,
            'code' => $invoice->number ?: $order?->code,
            'url' => ns()->url( '/dashboard/factures/' . $invoice->order_id ),
        ] );
    }

    public function settings()
    {
        return $this->webShop->settings();
    }

    public function saveSettings( Request $request )
    {
        $data = $request->validate( [
            'enabled' => 'nullable|boolean',
            'url' => 'nullable|url|max:255',
            'api_key' => 'nullable|string|min:24|max:200',
            'push_stock' => 'nullable|boolean',
            'show_prices' => 'nullable|boolean',
            'facebook_url' => [ 'nullable', 'string', 'max:300', 'regex:/^https:\/\//' ],
            'instagram_url' => [ 'nullable', 'string', 'max:300', 'regex:/^https:\/\//' ],
            'youtube_url' => [ 'nullable', 'string', 'max:300', 'regex:/^https:\/\//' ],
        ], [
            'facebook_url.regex' => __( 'Lien Facebook invalide : il doit commencer par https://' ),
            'instagram_url.regex' => __( 'Lien Instagram invalide : il doit commencer par https://' ),
            'youtube_url.regex' => __( 'Lien YouTube invalide : il doit commencer par https://' ),
            'url.url' => __( 'Adresse de la boutique invalide (ex. https://hdentalproducts.dz).' ),
            'api_key.min' => __( 'La clé d\'intégration doit faire au moins 24 caractères.' ),
        ] );

        if ( ! empty( $data[ 'enabled' ] ) && empty( $data[ 'url' ] ) ) {
            return response()->json( [ 'status' => 'error', 'message' => __( 'Renseignez l\'adresse de la boutique avant d\'activer la synchronisation.' ) ], 422 );
        }

        $this->webShop->saveSettings( $data );

        /**
         * Prices shown or not, contact details and social links go to the shop right away.
         */
        if ( $this->webShop->isConfigured() ) {
            try {
                $this->webShop->pushShopSettings( true );
            } catch ( \Throwable $exception ) {
                return $this->success( sprintf( __( 'Paramètres enregistrés dans le POS, mais pas encore sur la boutique : %s' ), $this->webShop->explain( $exception ) ), $this->webShop->settings() );
            }
        }

        return $this->success( __( 'Paramètres de la boutique enregistrés.' ), $this->webShop->settings() );
    }

    public function test()
    {
        $result = $this->webShop->testConnection();

        return $this->success( __( 'Connexion réussie avec la boutique.' ), $result );
    }

    public function sync()
    {
        $summary = $this->webShop->sync( true );

        $message = $summary[ 'new' ] > 0
            ? sprintf( __( '%d nouvelle(s) commande(s) reçue(s).' ), $summary[ 'new' ] )
            : __( 'Synchronisation terminée : aucune nouvelle commande.' );

        return $this->success( $message, $summary );
    }

    public function matches()
    {
        return [ 'data' => $this->webShop->productMatches() ];
    }

    public function saveLinks( Request $request )
    {
        $data = $request->validate( [
            'links' => 'required|array|min:1',
            'links.*.web_sku' => 'required|string|max:120',
            'links.*.product_id' => 'nullable|integer|exists:nexopos_products,id',
        ] );

        $count = $this->webShop->saveLinks( $data[ 'links' ] );

        return $this->success( sprintf( __( '%d produit(s) lié(s) à la boutique.' ), $count ) );
    }

    /**
     * @return array<string, mixed>
     */
    protected function row( WebOrder $order ): array
    {
        return [
            'id' => $order->id,
            'number' => $order->number,
            'source' => $order->source,
            'status' => $order->status,
            'customer_name' => $order->customer_name,
            'phone' => $order->phone,
            'email' => $order->email,
            'wilaya' => $order->wilaya,
            'payment_method' => $order->payment_method,
            'total' => (float) $order->total,
            'items_count' => collect( $order->items ?? [] )->sum( 'quantity' ),
            'placed_at' => $order->placed_at?->toDateTimeString(),
            'is_new' => $order->seen_at === null,
            'order_id' => $order->order_id,
            'has_push_error' => (bool) $order->push_error,
        ];
    }
}
