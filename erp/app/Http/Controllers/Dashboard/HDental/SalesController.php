<?php

namespace App\Http\Controllers\Dashboard\HDental;

use App\Http\Controllers\DashboardController;
use App\Models\Order;
use App\Services\HDental\SalesService;
use Illuminate\Http\Request;

/**
 * Ventes du jour / historique des ventes: liste, synthèse, retours, annulation.
 */
class SalesController extends DashboardController
{
    use Concerns;

    public function __construct( protected SalesService $sales )
    {
        // ...
    }

    /**
     * @return array<string, mixed>
     */
    protected function filters( Request $request ): array
    {
        return $request->only( [ 'from', 'to', 'search', 'status', 'payment', 'author_id', 'type' ] );
    }

    public function index( Request $request )
    {
        return $this->sales->list( $this->filters( $request ), min( 100, max( 5, (int) $request->query( 'per_page', 20 ) ) ) );
    }

    public function summary( Request $request )
    {
        return $this->sales->summary( $this->filters( $request ) );
    }

    public function show( Order $order )
    {
        return $this->sales->detail( $order );
    }

    public function storeReturn( Request $request, Order $order )
    {
        $request->validate( [
            'lines' => 'required|array|min:1',
            'lines.*.order_product_id' => 'required|integer',
            'lines.*.quantity' => 'required|numeric|min:0',
            'lines.*.condition' => 'nullable|in:unspoiled,damaged',
            'refund_method' => 'nullable|string',
            'reason' => 'nullable|string|max:500',
        ], [ 'lines.required' => __( 'Indiquez au moins une quantité à retourner.' ) ] );

        $return = $this->sales->returnProducts( $order, $request->all() );

        return $this->success( sprintf( __( 'Retour %s enregistré.' ), $return->number ), [
            'id' => $return->id,
            'number' => $return->number,
            'returned_value' => $return->returned_value,
            'refunded_amount' => $return->refunded_amount,
        ] );
    }

    public function void( Request $request, Order $order )
    {
        $data = $request->validate( [
            'reason' => 'required|string|min:3|max:500',
        ], [ 'reason.required' => __( 'Le motif d\'annulation est obligatoire.' ), 'reason.min' => __( 'Précisez le motif d\'annulation.' ) ] );

        $this->sales->void( $order, $data[ 'reason' ] );

        return $this->success( sprintf( __( 'Vente %s annulée, stock réintégré.' ), $order->code ) );
    }

    public function note( Request $request, Order $order )
    {
        $data = $request->validate( [ 'note' => 'nullable|string|max:1000' ] );

        $this->sales->updateNote( $order, $data[ 'note' ] ?? null );

        return $this->success( __( 'Note enregistrée.' ) );
    }
}
