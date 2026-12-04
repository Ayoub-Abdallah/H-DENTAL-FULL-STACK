<?php

namespace App\Http\Controllers\Dashboard\HDental;

use App\Exceptions\NotAllowedException;
use App\Http\Controllers\DashboardController;
use App\Models\HDental\PurchaseOrder;
use App\Models\Procurement;
use App\Models\Provider;
use App\Services\HDental\ActivityLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Fournisseurs: fiches, historique des achats et montants enregistrés.
 */
class ProvidersController extends DashboardController
{
    use Concerns;

    public function __construct( protected ActivityLogger $logger )
    {
        // ...
    }

    public function index( Request $request )
    {
        $query = Provider::query();

        if ( $search = trim( (string) $request->query( 'search', '' ) ) ) {
            $query->where( function ( Builder $query ) use ( $search ) {
                $query->where( 'first_name', 'like', '%' . $search . '%' )
                    ->orWhere( 'last_name', 'like', '%' . $search . '%' )
                    ->orWhere( 'phone', 'like', '%' . $search . '%' )
                    ->orWhere( 'email', 'like', '%' . $search . '%' );
            } );
        }

        $providers = $query->orderBy( 'first_name' )->get();
        $stats = PurchaseOrder::whereIn( 'provider_id', $providers->pluck( 'id' ) )
            ->where( 'status', '<>', PurchaseOrder::STATUS_CANCELLED )
            ->select(
                'provider_id',
                DB::raw( 'COUNT(*) as count' ),
                DB::raw( 'SUM(total) as total' ),
                DB::raw( 'MAX(order_date) as last_at' ),
                DB::raw( "SUM(CASE WHEN status IN ('ordered','partially_received') THEN 1 ELSE 0 END) as pending" )
            )
            ->groupBy( 'provider_id' )
            ->get()
            ->keyBy( 'provider_id' );

        $rows = $providers->map( fn( Provider $provider ) => [
            'id' => $provider->id,
            'name' => trim( $provider->first_name . ' ' . $provider->last_name ),
            'phone' => $provider->phone,
            'email' => $provider->email,
            'address' => trim( implode( ', ', array_filter( [ $provider->address_1, $provider->address_2 ] ) ) ),
            'orders_count' => (int) ( $stats[ $provider->id ]->count ?? 0 ),
            'total' => round( (float) ( $stats[ $provider->id ]->total ?? 0 ), 2 ),
            'pending' => (int) ( $stats[ $provider->id ]->pending ?? 0 ),
            'last_order' => $stats[ $provider->id ]->last_at ?? null,
        ] );

        return $this->paginateCollection( $rows->values(), (int) $request->query( 'page', 1 ), min( 100, max( 5, (int) $request->query( 'per_page', 20 ) ) ), [
            'summary' => [
                'count' => $rows->count(),
                'total' => round( $rows->sum( 'total' ), 2 ),
                'pending' => $rows->sum( 'pending' ),
            ],
        ] );
    }

    public function show( Provider $provider )
    {
        $orders = PurchaseOrder::where( 'provider_id', $provider->id )->orderByDesc( 'order_date' )->orderByDesc( 'id' )->limit( 100 )->get();

        return [
            'id' => $provider->id,
            'first_name' => $provider->first_name,
            'last_name' => $provider->last_name,
            'name' => trim( $provider->first_name . ' ' . $provider->last_name ),
            'phone' => $provider->phone,
            'email' => $provider->email,
            'address_1' => $provider->address_1,
            'address_2' => $provider->address_2,
            'description' => $provider->description,
            'last_order' => $orders->first()?->order_date,
            'stats' => [
                'orders' => $orders->where( 'status', '<>', PurchaseOrder::STATUS_CANCELLED )->count(),
                'total' => round( (float) $orders->where( 'status', '<>', PurchaseOrder::STATUS_CANCELLED )->sum( 'total' ), 2 ),
                'pending' => $orders->whereIn( 'status', [ PurchaseOrder::STATUS_ORDERED, PurchaseOrder::STATUS_PARTIALLY_RECEIVED ] )->count(),
            ],
            'orders' => $orders->map( fn( PurchaseOrder $order ) => [
                'id' => $order->id,
                'code' => $order->code,
                'status' => $order->status,
                'origin' => $order->origin,
                'order_date' => $order->order_date,
                'currency' => $order->currency,
                'total' => (float) $order->total,
            ] )->values(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function validated( Request $request ): array
    {
        return $request->validate( [
            'first_name' => 'required|string|max:191',
            'last_name' => 'nullable|string|max:191',
            'phone' => 'nullable|string|max:60',
            'email' => 'nullable|email|max:191',
            'address_1' => 'nullable|string|max:255',
            'address_2' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:2000',
        ], [
            'first_name.required' => __( 'Le nom du fournisseur est obligatoire.' ),
            'email.email' => __( 'Adresse e-mail invalide.' ),
        ] );
    }

    public function store( Request $request )
    {
        $data = $this->validated( $request );

        $provider = new Provider;
        foreach ( $data as $field => $value ) {
            $provider->$field = $value;
        }
        $provider->last_name = $data[ 'last_name' ] ?? '';
        $provider->author_id = Auth::id();
        $provider->save();

        $this->logger->log( 'created', 'providers', sprintf( __( 'Fournisseur %s créé' ), $provider->first_name ), $provider, $provider->first_name );

        return $this->success( sprintf( __( 'Fournisseur « %s » créé.' ), $provider->first_name ), [ 'id' => $provider->id ] );
    }

    public function update( Request $request, Provider $provider )
    {
        $data = $this->validated( $request );

        foreach ( $data as $field => $value ) {
            $provider->$field = $value;
        }
        $provider->last_name = $data[ 'last_name' ] ?? '';
        $provider->save();

        $this->logger->log( 'updated', 'providers', sprintf( __( 'Fournisseur %s modifié' ), $provider->first_name ), $provider, $provider->first_name );

        return $this->success( __( 'Fiche fournisseur enregistrée.' ), [ 'id' => $provider->id ] );
    }

    public function destroy( Provider $provider )
    {
        if ( PurchaseOrder::where( 'provider_id', $provider->id )->exists() || Procurement::where( 'provider_id', $provider->id )->exists() ) {
            throw new NotAllowedException( __( 'Ce fournisseur a un historique d\'achats : il ne peut pas être supprimé.' ) );
        }

        $name = $provider->first_name;
        $provider->delete();

        $this->logger->log( 'deleted', 'providers', sprintf( __( 'Fournisseur %s supprimé' ), $name ), null, $name );

        return $this->success( sprintf( __( 'Fournisseur « %s » supprimé.' ), $name ) );
    }
}
