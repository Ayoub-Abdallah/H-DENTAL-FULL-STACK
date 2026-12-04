<?php

namespace App\Http\Controllers\Dashboard\HDental;

use App\Exceptions\NotAllowedException;
use App\Http\Controllers\DashboardController;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductHistory;
use App\Models\ProductUnitQuantity;
use App\Services\HDental\ActivityLogger;
use App\Services\ProductService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Mouvements de stock (journal) et saisie des entrées / sorties / inventaires.
 */
class StockMovementsController extends DashboardController
{
    use Concerns;

    /**
     * @var array<string, array{0: string, 1: string}>
     */
    protected array $labels = [
        ProductHistory::ACTION_STOCKED => [ 'Réception fournisseur', 'in' ],
        ProductHistory::ACTION_ADDED => [ 'Entrée manuelle', 'in' ],
        ProductHistory::ACTION_REMOVED => [ 'Sortie manuelle', 'out' ],
        ProductHistory::ACTION_DELETED => [ 'Suppression', 'out' ],
        ProductHistory::ACTION_SOLD => [ 'Vente', 'out' ],
        ProductHistory::ACTION_RETURNED => [ 'Retour client', 'in' ],
        ProductHistory::ACTION_DEFECTIVE => [ 'Casse / défectueux', 'out' ],
        ProductHistory::ACTION_LOST => [ 'Perte', 'out' ],
        ProductHistory::ACTION_VOID_RETURN => [ 'Annulation de vente', 'in' ],
        ProductHistory::ACTION_SET => [ 'Inventaire', 'set' ],
        ProductHistory::ACTION_ADJUSTMENT_RETURN => [ 'Ajustement (retour)', 'in' ],
        ProductHistory::ACTION_ADJUSTMENT_SALE => [ 'Ajustement (vente)', 'out' ],
        ProductHistory::ACTION_CONVERT_IN => [ 'Conversion (entrée)', 'in' ],
        ProductHistory::ACTION_CONVERT_OUT => [ 'Conversion (sortie)', 'out' ],
        ProductHistory::ACTION_TRANSFER_IN => [ 'Transfert entrant', 'in' ],
        ProductHistory::ACTION_TRANSFER_OUT => [ 'Transfert sortant', 'out' ],
    ];

    /**
     * @var array<string, string>
     */
    protected array $adjustmentTypes = [
        'in' => ProductHistory::ACTION_ADDED,
        'out' => ProductHistory::ACTION_REMOVED,
        'set' => ProductHistory::ACTION_SET,
        'defective' => ProductHistory::ACTION_DEFECTIVE,
        'lost' => ProductHistory::ACTION_LOST,
        'supplier_return' => ProductHistory::ACTION_REMOVED,
    ];

    public function __construct(
        protected ProductService $products,
        protected ActivityLogger $logger,
    ) {
        // ...
    }

    public function index( Request $request )
    {
        $query = ProductHistory::query()->with( [ 'product', 'unit' ] );

        if ( $search = trim( (string) $request->query( 'search', '' ) ) ) {
            $query->where( function ( Builder $query ) use ( $search ) {
                $query->whereHas( 'product', fn( Builder $product ) => $product->where( 'name', 'like', '%' . $search . '%' )->orWhere( 'sku', 'like', '%' . $search . '%' )->orWhere( 'barcode', 'like', '%' . $search . '%' ) )
                    ->orWhere( 'description', 'like', '%' . $search . '%' );
            } );
        }

        $direction = (string) $request->query( 'direction', '' );
        if ( in_array( $direction, [ 'in', 'out', 'set' ] ) ) {
            $types = collect( $this->labels )->filter( fn( $label ) => $label[ 1 ] === $direction )->keys();
            $query->whereIn( 'operation_type', $types );
        }

        if ( $request->query( 'type' ) ) {
            $query->where( 'operation_type', $request->query( 'type' ) );
        }

        if ( $request->query( 'product_id' ) ) {
            $query->where( 'product_id', (int) $request->query( 'product_id' ) );
        }

        if ( $request->query( 'from' ) ) {
            $query->where( 'created_at', '>=', Carbon::parse( $request->query( 'from' ) )->startOfDay() );
        }

        if ( $request->query( 'to' ) ) {
            $query->where( 'created_at', '<=', Carbon::parse( $request->query( 'to' ) )->endOfDay() );
        }

        $paginator = $query->orderByDesc( 'created_at' )->orderByDesc( 'id' )->paginate( min( 100, max( 5, (int) $request->query( 'per_page', 25 ) ) ) );
        $orderCodes = Order::whereIn( 'id', collect( $paginator->items() )->pluck( 'order_id' )->filter() )->pluck( 'code', 'id' );

        return $this->paginated( $paginator, function ( ProductHistory $history ) use ( $orderCodes ) {
            [ $label, $direction ] = $this->labels[ $history->operation_type ] ?? [ $history->operation_type, 'set' ];
            $quantity = (float) $history->quantity;

            return [
                'id' => $history->id,
                'date' => $history->created_at ? Carbon::parse( $history->created_at )->toDateTimeString() : null,
                'product_id' => $history->product_id,
                'product' => $history->product->name ?? '—',
                'sku' => $history->product->sku ?? null,
                'unit' => $history->unit->name ?? '',
                'type' => $history->operation_type,
                'label' => $label,
                'direction' => $direction,
                'quantity' => $direction === 'out' ? -abs( $quantity ) : ( $direction === 'in' ? abs( $quantity ) : $quantity ),
                'before' => (float) $history->before_quantity,
                'after' => (float) $history->after_quantity,
                'unit_price' => (float) $history->unit_price,
                'total' => (float) $history->total_price,
                'reference' => $history->order_id ? ( $orderCodes[ $history->order_id ] ?? null ) : null,
                'order_id' => $history->order_id,
                'description' => $history->description,
            ];
        }, [
            'types' => collect( $this->labels )->map( fn( $label, $type ) => [ 'value' => $type, 'label' => $label[ 0 ], 'direction' => $label[ 1 ] ] )->values(),
        ] );
    }

    /**
     * Manual stock entries, exits and physical inventory.
     */
    public function adjust( Request $request )
    {
        $data = $request->validate( [
            'type' => 'required|in:' . implode( ',', array_keys( $this->adjustmentTypes ) ),
            'reason' => 'nullable|string|max:255',
            'lines' => 'required|array|min:1',
            'lines.*.product_id' => 'required|integer',
            'lines.*.unit_id' => 'required|integer',
            'lines.*.quantity' => 'required|numeric|min:0',
            'lines.*.unit_price' => 'nullable|numeric|min:0',
        ], [
            'lines.required' => __( 'Ajoutez au moins un produit.' ),
            'type.required' => __( 'Choisissez le type de mouvement.' ),
        ] );

        $action = $this->adjustmentTypes[ $data[ 'type' ] ];
        $reason = trim( (string) ( $data[ 'reason' ] ?? '' ) );

        if ( $data[ 'type' ] === 'supplier_return' ) {
            $reason = trim( __( 'Retour fournisseur' ) . ( $reason ? ' — ' . $reason : '' ) );
        }

        $count = DB::transaction( function () use ( $data, $action, $reason ) {
            $count = 0;

            foreach ( $data[ 'lines' ] as $line ) {
                $quantity = (float) $line[ 'quantity' ];

                if ( $quantity <= 0 && $action !== ProductHistory::ACTION_SET ) {
                    continue;
                }

                $product = Product::find( (int) $line[ 'product_id' ] );
                $unitQuantity = ProductUnitQuantity::where( 'product_id', (int) $line[ 'product_id' ] )->where( 'unit_id', (int) $line[ 'unit_id' ] )->first();

                if ( ! $product instanceof Product || ! $unitQuantity instanceof ProductUnitQuantity ) {
                    throw new NotAllowedException( __( 'Un produit ou une unité de la liste n\'existe plus.' ) );
                }

                if ( in_array( $action, [ ProductHistory::ACTION_REMOVED, ProductHistory::ACTION_DEFECTIVE, ProductHistory::ACTION_LOST ] ) && $quantity > (float) $unitQuantity->quantity + 0.0001 ) {
                    throw new NotAllowedException( sprintf(
                        __( 'Stock insuffisant pour « %s » : %s disponible(s).' ),
                        $product->name,
                        rtrim( rtrim( number_format( (float) $unitQuantity->quantity, 2, ',', '' ), '0' ), ',' )
                    ) );
                }

                $unitPrice = isset( $line[ 'unit_price' ] ) && $line[ 'unit_price' ] !== null ? (float) $line[ 'unit_price' ] : (float) $unitQuantity->cogs;

                $this->products->stockAdjustment( $action, [
                    'product_id' => $product->id,
                    'unit_id' => $unitQuantity->unit_id,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'total_price' => $unitPrice * $quantity,
                    'description' => $reason ?: null,
                ] );

                $count++;
            }

            return $count;
        } );

        $labels = [ 'in' => __( 'Entrée de stock' ), 'out' => __( 'Sortie de stock' ), 'set' => __( 'Inventaire' ), 'defective' => __( 'Casse / défectueux' ), 'lost' => __( 'Perte' ), 'supplier_return' => __( 'Retour fournisseur' ) ];

        $this->logger->log( 'stock', 'stock', sprintf( __( '%s : %d produit(s)%s' ), $labels[ $data[ 'type' ] ], $count, $reason ? ' — ' . $reason : '' ) );

        return $this->success( sprintf( __( '%s enregistrée pour %d produit(s).' ), $labels[ $data[ 'type' ] ], $count ), [ 'count' => $count ] );
    }
}
