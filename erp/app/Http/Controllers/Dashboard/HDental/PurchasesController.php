<?php

namespace App\Http\Controllers\Dashboard\HDental;

use App\Http\Controllers\DashboardController;
use App\Models\HDental\PurchaseOrder;
use App\Models\HDental\Reception;
use App\Services\HDental\PurchaseService;
use Illuminate\Http\Request;

class PurchasesController extends DashboardController
{
    use Concerns;

    public function __construct( protected PurchaseService $purchases )
    {
        // ...
    }

    public function index( Request $request )
    {
        $query = PurchaseOrder::with( 'provider' )->withCount( 'items' );

        if ( $search = trim( (string) $request->query( 'search' ) ) ) {
            $query->where( function ( $q ) use ( $search ) {
                $q->where( 'code', 'like', "%{$search}%" )
                    ->orWhere( 'supplier_reference', 'like', "%{$search}%" )
                    ->orWhereHas( 'provider', fn( $p ) => $p->where( 'first_name', 'like', "%{$search}%" )->orWhere( 'last_name', 'like', "%{$search}%" ) );
            } );
        }

        foreach ( [ 'status', 'provider_id', 'origin' ] as $filter ) {
            if ( $value = $request->query( $filter ) ) {
                $query->where( $filter, $value );
            }
        }

        $counts = PurchaseOrder::selectRaw( 'status, COUNT(*) as total' )->groupBy( 'status' )->pluck( 'total', 'status' );

        return $this->paginated(
            $query->orderByDesc( 'order_date' )->orderByDesc( 'id' )->paginate( (int) $request->query( 'per_page', 15 ) ),
            fn( PurchaseOrder $purchase ) => $this->summary( $purchase ),
            [ 'counts' => $counts ]
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function summary( PurchaseOrder $purchase ): array
    {
        $ordered = (float) $purchase->items()->sum( 'quantity_ordered' );
        $received = (float) $purchase->items()->sum( 'quantity_received' );

        return [
            'id' => $purchase->id,
            'code' => $purchase->code,
            'status' => $purchase->status,
            'origin' => $purchase->origin,
            'provider' => [ 'id' => $purchase->provider_id, 'name' => trim( ( $purchase->provider->first_name ?? '' ) . ' ' . ( $purchase->provider->last_name ?? '' ) ) ],
            'order_date' => optional( $purchase->order_date )->toDateString(),
            'expected_date' => optional( $purchase->expected_date )->toDateString(),
            'currency' => $purchase->currency,
            'subtotal' => (float) $purchase->subtotal,
            'total_fees' => (float) $purchase->total_fees,
            'total' => (float) $purchase->total,
            'items_count' => $purchase->items_count ?? $purchase->items()->count(),
            'progress' => $ordered > 0 ? round( $received / $ordered, 3 ) : 0,
            'supplier_reference' => $purchase->supplier_reference,
        ];
    }

    public function show( PurchaseOrder $purchaseOrder )
    {
        $purchaseOrder->load( [ 'items', 'provider', 'receptions.items.product', 'author' ] );
        $costs = $this->purchases->landedCosts( $purchaseOrder );

        return array_merge( $this->summary( $purchaseOrder ), [
            'exchange_rate' => (float) $purchaseOrder->exchange_rate,
            'transport_fees' => (float) $purchaseOrder->transport_fees,
            'customs_fees' => (float) $purchaseOrder->customs_fees,
            'transit_fees' => (float) $purchaseOrder->transit_fees,
            'other_fees' => (float) $purchaseOrder->other_fees,
            'fees_allocation' => $purchaseOrder->fees_allocation,
            'notes' => $purchaseOrder->notes,
            'author' => $purchaseOrder->author->username ?? null,
            'provider' => [
                'id' => $purchaseOrder->provider_id,
                'name' => trim( ( $purchaseOrder->provider->first_name ?? '' ) . ' ' . ( $purchaseOrder->provider->last_name ?? '' ) ),
                'phone' => $purchaseOrder->provider->phone ?? null,
                'email' => $purchaseOrder->provider->email ?? null,
            ],
            'items' => $purchaseOrder->items->map( fn( $item ) => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'unit_id' => $item->unit_id,
                'name' => $item->name,
                'sku' => $item->sku,
                'unit_name' => $item->unit_name,
                'quantity_ordered' => (float) $item->quantity_ordered,
                'quantity_received' => (float) $item->quantity_received,
                'quantity_remaining' => max( 0, (float) $item->quantity_ordered - (float) $item->quantity_received ),
                'unit_price' => (float) $item->unit_price,
                'total' => (float) $item->total,
                'unit_price_dzd' => $costs[ $item->id ][ 'unit_price_dzd' ] ?? 0,
                'fees_per_unit' => $costs[ $item->id ][ 'fees_per_unit' ] ?? 0,
                'landed_unit_cost' => $costs[ $item->id ][ 'landed_unit_cost' ] ?? 0,
            ] ),
            'receptions' => $purchaseOrder->receptions->map( fn( Reception $reception ) => [
                'id' => $reception->id,
                'code' => $reception->code,
                'reception_date' => optional( $reception->reception_date )->toDateString(),
                'supplier_delivery_reference' => $reception->supplier_delivery_reference,
                'total_cost' => (float) $reception->total_cost,
                'procurement_id' => $reception->procurement_id,
                'items' => $reception->items->map( fn( $item ) => [
                    'name' => $item->product->name ?? '',
                    'quantity' => (float) $item->quantity,
                    'lot_number' => $item->lot_number,
                    'expiration_date' => optional( $item->expiration_date )->toDateString(),
                    'unit_cost' => (float) $item->unit_cost,
                ] ),
            ] ),
        ] );
    }

    public function store( Request $request )
    {
        $this->validatePurchase( $request );
        $purchase = $this->purchases->save( $request->all() );

        return $this->success( sprintf( __( 'Commande %s enregistrée.' ), $purchase->code ), [ 'id' => $purchase->id ] );
    }

    public function update( Request $request, PurchaseOrder $purchaseOrder )
    {
        $this->validatePurchase( $request );
        $purchase = $this->purchases->save( $request->all(), $purchaseOrder );

        return $this->success( sprintf( __( 'Commande %s mise à jour.' ), $purchase->code ), [ 'id' => $purchase->id ] );
    }

    protected function validatePurchase( Request $request ): void
    {
        $request->validate( [
            'provider_id' => 'required|integer',
            'order_date' => 'nullable|date',
            'expected_date' => 'nullable|date',
            'currency' => 'nullable|string|max:5',
            'exchange_rate' => 'nullable|numeric|gt:0',
            'transport_fees' => 'nullable|numeric|min:0',
            'customs_fees' => 'nullable|numeric|min:0',
            'transit_fees' => 'nullable|numeric|min:0',
            'other_fees' => 'nullable|numeric|min:0',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|integer',
            'items.*.quantity_ordered' => 'required|numeric|gt:0',
            'items.*.unit_price' => 'required|numeric|min:0',
        ], [
            'provider_id.required' => __( 'Veuillez sélectionner un fournisseur.' ),
            'items.required' => __( 'Ajoutez au moins un produit.' ),
        ] );
    }

    public function order( PurchaseOrder $purchaseOrder )
    {
        $this->purchases->markOrdered( $purchaseOrder );

        return $this->success( __( 'Commande passée au fournisseur.' ) );
    }

    public function cancel( PurchaseOrder $purchaseOrder )
    {
        $this->purchases->cancel( $purchaseOrder );

        return $this->success( __( 'Commande annulée.' ) );
    }

    public function destroy( PurchaseOrder $purchaseOrder )
    {
        $this->purchases->delete( $purchaseOrder );

        return $this->success( __( 'Commande supprimée.' ) );
    }

    public function receive( Request $request, PurchaseOrder $purchaseOrder )
    {
        $request->validate( [
            'reception_date' => 'nullable|date',
            'items' => 'required|array|min:1',
            'items.*.purchase_order_item_id' => 'required|integer',
            'items.*.quantity' => 'required|numeric|min:0',
            'items.*.expiration_date' => 'nullable|date',
        ] );

        $reception = $this->purchases->receive( $purchaseOrder, $request->all() );

        return $this->success( sprintf( __( 'Réception %s enregistrée : le stock a été mis à jour.' ), $reception->code ), [ 'id' => $reception->id, 'code' => $reception->code ] );
    }

    public function receptions( Request $request )
    {
        $query = Reception::with( [ 'purchaseOrder.provider' ] )->withCount( 'items' );

        if ( $search = trim( (string) $request->query( 'search' ) ) ) {
            $query->where( function ( $q ) use ( $search ) {
                $q->where( 'code', 'like', "%{$search}%" )
                    ->orWhere( 'supplier_delivery_reference', 'like', "%{$search}%" )
                    ->orWhereHas( 'purchaseOrder', fn( $p ) => $p->where( 'code', 'like', "%{$search}%" ) );
            } );
        }

        return $this->paginated(
            $query->orderByDesc( 'reception_date' )->orderByDesc( 'id' )->paginate( (int) $request->query( 'per_page', 15 ) ),
            fn( Reception $reception ) => [
                'id' => $reception->id,
                'code' => $reception->code,
                'reception_date' => optional( $reception->reception_date )->toDateString(),
                'purchase' => [ 'id' => $reception->purchase_order_id, 'code' => $reception->purchaseOrder->code ?? null ],
                'provider' => trim( ( $reception->purchaseOrder->provider->first_name ?? '' ) . ' ' . ( $reception->purchaseOrder->provider->last_name ?? '' ) ),
                'items_count' => $reception->items_count,
                'total_cost' => (float) $reception->total_cost,
                'supplier_delivery_reference' => $reception->supplier_delivery_reference,
            ]
        );
    }
}
