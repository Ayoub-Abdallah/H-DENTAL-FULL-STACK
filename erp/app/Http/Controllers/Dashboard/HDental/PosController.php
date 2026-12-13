<?php

namespace App\Http\Controllers\Dashboard\HDental;

use App\Http\Controllers\DashboardController;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\HDental\CustomerProfile;
use App\Models\HDental\HeldSale;
use App\Models\PaymentType;
use App\Models\ProductCategory;
use App\Services\CustomerService;
use App\Services\HDental\CatalogService;
use App\Services\HDental\PosService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class PosController extends DashboardController
{
    use Concerns;

    public function __construct(
        protected PosService $pos,
        protected CatalogService $catalog,
    ) {
        // ...
    }

    public function bootstrap()
    {
        $walkIn = Customer::find( (int) ns()->option->get( 'ns_customers_default' ) );

        return [
            'categories' => ProductCategory::where( 'displays_on_pos', true )->orderBy( 'name' )->withCount( 'products' )->get( [ 'id', 'name' ] ),
            'payment_types' => PaymentType::active()->orderBy( 'priority' )->get( [ 'identifier', 'label' ] ),
            'customer_groups' => CustomerGroup::orderBy( 'name' )->get( [ 'id', 'name' ] ),
            'walk_in' => $walkIn ? [ 'id' => $walkIn->id, 'name' => $this->catalog->customerName( $walkIn ) ] : null,
            'max_discount' => $this->pos->maxDiscount(),
            'can_edit_price' => $this->pos->canEditPrice(),
            'can_read_sales' => Gate::allows( 'hdental.read.sales' ),
            'held_count' => HeldSale::count(),
            'tva_rate' => app( \App\Services\HDental\TvaService::class )->rate(),
            'tva_default' => app( \App\Services\HDental\TvaService::class )->enabledFor( \App\Services\HDental\TvaService::DOC_POS ),
        ];
    }

    /**
     * One card per product; products sold in several units expose them in "units".
     */
    public function products( Request $request )
    {
        return $this->catalog->search(
            (string) $request->query( 'search', '' ),
            (int) $request->query( 'limit', 60 ),
            $request->query( 'category_id' ) ? (int) $request->query( 'category_id' ) : null
        )
            ->groupBy( 'product_id' )
            ->map( function ( $entries ) {
                $first = $entries->first();
                $first[ 'units' ] = $entries->map( fn( $entry ) => [
                    'unit_quantity_id' => $entry[ 'unit_quantity_id' ],
                    'unit_id' => $entry[ 'unit_id' ],
                    'unit_name' => $entry[ 'unit_name' ],
                    'sale_price' => $entry[ 'sale_price' ],
                    'retail_price' => $entry[ 'retail_price' ],
                    'stock' => $entry[ 'stock' ],
                    'low_quantity' => $entry[ 'low_quantity' ],
                ] )->values();

                return $first;
            } )
            ->values();
    }

    public function heldSales()
    {
        return HeldSale::with( 'author' )
            ->orderByDesc( 'updated_at' )
            ->limit( 50 )
            ->get()
            ->map( fn( HeldSale $held ) => [
                'id' => $held->id,
                'label' => $held->label,
                'customer_id' => $held->customer_id,
                'customer_name' => $held->customer_name,
                'items_count' => $held->items_count,
                'total' => $held->total,
                'payload' => $held->payload,
                'author' => $held->author ? ( trim( ( $held->author->first_name ?? '' ) . ' ' . ( $held->author->last_name ?? '' ) ) ?: $held->author->username ) : '—',
                'updated_at' => $held->updated_at ? \Carbon\Carbon::parse( $held->updated_at )->toDateTimeString() : null,
            ] );
    }

    public function holdSale( Request $request )
    {
        $data = $request->validate( [
            'label' => 'nullable|string|max:120',
            'customer_id' => 'nullable|integer',
            'customer_name' => 'nullable|string|max:160',
            'total' => 'required|numeric|min:0',
            'payload' => 'required|array',
            'payload.cart' => 'required|array|min:1',
        ], [ 'payload.cart.required' => __( 'Le panier est vide.' ), 'payload.cart.min' => __( 'Le panier est vide.' ) ] );

        $held = $request->input( 'id' ) ? HeldSale::find( (int) $request->input( 'id' ) ) : null;
        $held = $held ?: new HeldSale;
        $held->label = trim( (string) ( $data[ 'label' ] ?? '' ) ) ?: sprintf( __( 'Panier %s' ), ns()->date->format( 'H:i' ) );
        $held->author_id = Auth::id();
        $held->customer_id = $data[ 'customer_id' ] ?? null;
        $held->customer_name = $data[ 'customer_name' ] ?? null;
        $held->items_count = count( $data[ 'payload' ][ 'cart' ] );
        $held->total = (float) $data[ 'total' ];
        $held->payload = $data[ 'payload' ];
        $held->save();

        return $this->success( __( 'Panier mis en attente.' ), [ 'id' => $held->id, 'count' => HeldSale::count() ] );
    }

    public function deleteHeldSale( HeldSale $held )
    {
        $held->delete();

        return $this->success( __( 'Panier en attente supprimé.' ), [ 'count' => HeldSale::count() ] );
    }

    public function sale( Request $request )
    {
        $request->validate( [
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|integer',
            'items.*.quantity' => 'required|numeric|gt:0',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.discount_percentage' => 'nullable|numeric|min:0|max:100',
            'discount_type' => 'nullable|in:flat,percentage',
            'discount_value' => 'nullable|numeric|min:0',
            'payments' => 'nullable|array',
            'payments.*.identifier' => 'required_with:payments|string',
            'payments.*.value' => 'required_with:payments|numeric|min:0',
        ], [ 'items.required' => __( 'Le panier est vide.' ) ] );

        $result = $this->pos->sale( $request->all() );

        return $this->success( sprintf( __( 'Vente %s enregistrée.' ), $result[ 'code' ] ), $result );
    }

    public function quickCustomer( Request $request, CustomerService $customers )
    {
        $data = $request->validate( [
            'name' => 'required|string|max:120',
            'phone' => 'nullable|string|max:40',
            'email' => 'nullable|email',
            'group_id' => 'nullable|integer',
            'city' => 'nullable|string|max:120',
        ], [ 'name.required' => __( 'Le nom du client est obligatoire.' ) ] );

        $slug = Str::slug( $data[ 'name' ] ) ?: 'client';

        $result = $customers->create( [
            'first_name' => $data[ 'name' ],
            'last_name' => '',
            'username' => $slug . '-' . Str::lower( Str::random( 5 ) ),
            'email' => $data[ 'email' ] ?? ( $slug . '-' . Str::lower( Str::random( 5 ) ) . '@clients.hdentalproducts.dz' ),
            'password' => bcrypt( Str::random( 32 ) ),
            'phone' => $data[ 'phone' ] ?? null,
            'group_id' => $data[ 'group_id' ] ?? null,
            'address' => [],
        ] );

        $customer = $result[ 'data' ][ 'customer' ];

        if ( ! empty( $data[ 'city' ] ) ) {
            CustomerProfile::create( [ 'customer_id' => $customer->id, 'city' => $data[ 'city' ], 'address' => $data[ 'city' ] ] );
        }

        return $this->success( __( 'Client créé.' ), [
            'id' => $customer->id,
            'name' => $this->catalog->customerName( $customer ),
            'phone' => $customer->phone,
        ] );
    }
}
