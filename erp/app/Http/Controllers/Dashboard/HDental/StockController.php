<?php

namespace App\Http\Controllers\Dashboard\HDental;

use App\Http\Controllers\DashboardController;
use App\Services\HDental\StockInsightService;
use Illuminate\Http\Request;

class StockController extends DashboardController
{
    use Concerns;

    public function __construct( protected StockInsightService $stock )
    {
        // ...
    }

    public function overview( Request $request )
    {
        $rows = $this->stock->overview( $request->only( [ 'search', 'category_id', 'brand_id', 'status' ] ) );

        return $this->paginateCollection( $rows, (int) $request->query( 'page', 1 ), (int) $request->query( 'per_page', 20 ), [
            'summary' => $this->stock->summary(),
        ] );
    }

    public function lots( Request $request )
    {
        $rows = $this->stock->lots( $request->only( [ 'search', 'expiry', 'in_stock' ] ) );

        return $this->paginateCollection( $rows, (int) $request->query( 'page', 1 ), (int) $request->query( 'per_page', 20 ) );
    }

    public function alerts()
    {
        $rows = $this->stock->overview( [ 'status' => 'alert' ] );
        $lots = $this->stock->lots( [ 'in_stock' => true ] )->whereIn( 'expiry_status', [ 'soon', 'expired' ] )->values();

        return [
            'products' => $rows,
            'lots' => $lots,
            'summary' => $this->stock->summary(),
        ];
    }
}
