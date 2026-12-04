<?php

namespace App\Http\Controllers\Dashboard\HDental;

use App\Exceptions\NotAllowedException;
use App\Http\Controllers\DashboardController;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\HDental\CustomerProfile;
use App\Models\HDental\Quote;
use App\Models\HDental\SaleReturn;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Services\CustomerService;
use App\Services\HDental\ActivityLogger;
use App\Services\HDental\CatalogService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Clients H Dental: liste avec chiffre d'affaires et créances, fiche (création / modification).
 */
class CustomersController extends DashboardController
{
    use Concerns;

    public function __construct(
        protected CustomerService $customers,
        protected CatalogService $catalog,
        protected ActivityLogger $logger,
    ) {
        // ...
    }

    public function index( Request $request )
    {
        $walkIn = (int) ns()->option->get( 'ns_customers_default' );
        $query = Customer::query()->with( 'group' );

        if ( $search = trim( (string) $request->query( 'search', '' ) ) ) {
            $profileIds = CustomerProfile::where( 'company_name', 'like', '%' . $search . '%' )
                ->orWhere( 'city', 'like', '%' . $search . '%' )
                ->pluck( 'customer_id' );

            $query->where( function ( Builder $query ) use ( $search, $profileIds ) {
                $query->where( 'first_name', 'like', '%' . $search . '%' )
                    ->orWhere( 'last_name', 'like', '%' . $search . '%' )
                    ->orWhere( 'phone', 'like', '%' . $search . '%' )
                    ->orWhere( 'email', 'like', '%' . $search . '%' )
                    ->orWhereIn( 'id', $profileIds );
            } );
        }

        if ( $request->query( 'group_id' ) ) {
            $query->where( 'group_id', (int) $request->query( 'group_id' ) );
        }

        $customers = $query->orderBy( 'first_name' )->get();
        $ids = $customers->pluck( 'id' );

        $totals = Order::whereIn( 'customer_id', $ids )
            ->whereNotIn( 'payment_status', [ Order::PAYMENT_VOID, Order::PAYMENT_HOLD ] )
            ->select( 'customer_id', DB::raw( 'SUM(total) as total' ), DB::raw( 'COUNT(*) as count' ), DB::raw( 'MAX(created_at) as last_at' ) )
            ->groupBy( 'customer_id' )
            ->get()
            ->keyBy( 'customer_id' );

        $paid = OrderPayment::query()
            ->join( 'nexopos_orders', 'nexopos_orders.id', '=', 'nexopos_orders_payments.order_id' )
            ->whereIn( 'nexopos_orders.customer_id', $ids )
            ->whereNotIn( 'nexopos_orders.payment_status', [ Order::PAYMENT_VOID, Order::PAYMENT_HOLD ] )
            ->select( 'nexopos_orders.customer_id', DB::raw( 'SUM(nexopos_orders_payments.value) as paid' ) )
            ->groupBy( 'nexopos_orders.customer_id' )
            ->pluck( 'paid', 'customer_id' );

        $refunded = SaleReturn::whereIn( 'customer_id', $ids )
            ->select( 'customer_id', DB::raw( 'SUM(refunded_amount) as refunded' ) )
            ->groupBy( 'customer_id' )
            ->pluck( 'refunded', 'customer_id' );

        $profiles = CustomerProfile::whereIn( 'customer_id', $ids )->get()->keyBy( 'customer_id' );

        $rows = $customers->map( function ( Customer $customer ) use ( $totals, $paid, $refunded, $profiles, $walkIn ) {
            $total = (float) ( $totals[ $customer->id ]->total ?? 0 );
            $net = (float) ( $paid[ $customer->id ] ?? 0 ) - (float) ( $refunded[ $customer->id ] ?? 0 );
            $profile = $profiles->get( $customer->id );

            return [
                'id' => $customer->id,
                'name' => $this->catalog->customerName( $customer ),
                'company' => $profile?->company_name,
                'group' => $customer->group->name ?? null,
                'phone' => $customer->phone,
                'email' => str_ends_with( (string) $customer->email, '@clients.hdentalproducts.dz' ) ? null : $customer->email,
                'city' => $profile?->city,
                'orders_count' => (int) ( $totals[ $customer->id ]->count ?? 0 ),
                'total' => round( $total, 2 ),
                'due' => round( max( 0, $total - $net ), 2 ),
                'last_purchase' => $totals[ $customer->id ]->last_at ?? null,
                'walk_in' => $customer->id === $walkIn,
            ];
        } );

        if ( $request->query( 'filter' ) === 'debt' ) {
            $rows = $rows->filter( fn( $row ) => $row[ 'due' ] > 0.009 );
        }

        $sort = $request->query( 'sort', 'name' );
        $rows = match ( $sort ) {
            'total' => $rows->sortByDesc( 'total' ),
            'due' => $rows->sortByDesc( 'due' ),
            'recent' => $rows->sortByDesc( 'last_purchase' ),
            default => $rows->sortBy( fn( $row ) => ( $row[ 'walk_in' ] ? '0' : '1' ) . Str::lower( $row[ 'name' ] ) ),
        };

        return $this->paginateCollection( $rows->values(), (int) $request->query( 'page', 1 ), min( 100, max( 5, (int) $request->query( 'per_page', 20 ) ) ), [
            'summary' => [
                'count' => $customers->count(),
                'with_debt' => $rows->filter( fn( $row ) => $row[ 'due' ] > 0.009 )->count(),
                'due' => round( $rows->sum( 'due' ), 2 ),
            ],
            'groups' => CustomerGroup::orderBy( 'name' )->get( [ 'id', 'name' ] ),
        ] );
    }

    public function show( Customer $customer )
    {
        $profile = CustomerProfile::where( 'customer_id', $customer->id )->first();

        return [
            'id' => $customer->id,
            'first_name' => $customer->first_name,
            'last_name' => $customer->last_name,
            'phone' => $customer->phone,
            'email' => str_ends_with( (string) $customer->email, '@clients.hdentalproducts.dz' ) ? '' : $customer->email,
            'group_id' => $customer->group_id,
            'credit_limit_amount' => (float) $customer->credit_limit_amount,
            'company_name' => $profile?->company_name,
            'nif' => $profile?->nif,
            'rc' => $profile?->rc,
            'nis' => $profile?->nis,
            'ai' => $profile?->ai,
            'address' => $profile?->address,
            'city' => $profile?->city,
            'payment_terms_days' => $profile?->payment_terms_days,
            'notes' => $profile?->notes,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function validated( Request $request ): array
    {
        return $request->validate( [
            'first_name' => 'required|string|max:120',
            'last_name' => 'nullable|string|max:120',
            'phone' => 'nullable|string|max:40',
            'email' => 'nullable|email|max:191',
            'group_id' => 'nullable|integer',
            'credit_limit_amount' => 'nullable|numeric|min:0',
            'company_name' => 'nullable|string|max:191',
            'nif' => 'nullable|string|max:60',
            'rc' => 'nullable|string|max:60',
            'nis' => 'nullable|string|max:60',
            'ai' => 'nullable|string|max:60',
            'address' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:120',
            'payment_terms_days' => 'nullable|integer|min:0|max:365',
            'notes' => 'nullable|string|max:2000',
        ], [
            'first_name.required' => __( 'Le nom du client est obligatoire.' ),
            'email.email' => __( 'Adresse e-mail invalide.' ),
        ] );
    }

    public function store( Request $request )
    {
        $data = $this->validated( $request );
        $slug = Str::slug( $data[ 'first_name' ] . ' ' . ( $data[ 'last_name' ] ?? '' ) ) ?: 'client';
        $email = ! empty( $data[ 'email' ] ) ? $data[ 'email' ] : $slug . '-' . Str::lower( Str::random( 5 ) ) . '@clients.hdentalproducts.dz';

        if ( Customer::where( 'email', $email )->exists() ) {
            throw new NotAllowedException( __( 'Un client utilise déjà cette adresse e-mail.' ) );
        }

        $customer = DB::transaction( function () use ( $data, $slug, $email ) {
            $customer = $this->customers->create( [
                'first_name' => $data[ 'first_name' ],
                'last_name' => $data[ 'last_name' ] ?? '',
                'username' => $slug . '-' . Str::lower( Str::random( 5 ) ),
                'email' => $email,
                'password' => bcrypt( Str::random( 32 ) ),
                'phone' => $data[ 'phone' ] ?? null,
                'group_id' => $data[ 'group_id' ] ?? null,
                'credit_limit_amount' => $data[ 'credit_limit_amount' ] ?? 0,
                'address' => [],
            ] )[ 'data' ][ 'customer' ];

            $this->saveProfile( $customer->id, $data );

            return $customer;
        } );

        return $this->success( sprintf( __( 'Client « %s » créé.' ), $this->catalog->customerName( $customer ) ), [ 'id' => $customer->id, 'name' => $this->catalog->customerName( $customer ) ] );
    }

    public function update( Request $request, Customer $customer )
    {
        $data = $this->validated( $request );

        if ( ! empty( $data[ 'email' ] ) && Customer::where( 'email', $data[ 'email' ] )->where( 'id', '<>', $customer->id )->exists() ) {
            throw new NotAllowedException( __( 'Un autre client utilise déjà cette adresse e-mail.' ) );
        }

        DB::transaction( function () use ( $customer, $data ) {
            $customer->first_name = $data[ 'first_name' ];
            $customer->last_name = $data[ 'last_name' ] ?? '';
            $customer->phone = $data[ 'phone' ] ?? null;
            $customer->group_id = $data[ 'group_id' ] ?? null;
            $customer->credit_limit_amount = $data[ 'credit_limit_amount' ] ?? 0;

            if ( ! empty( $data[ 'email' ] ) ) {
                $customer->email = $data[ 'email' ];
            }

            $customer->save();
            $this->saveProfile( $customer->id, $data );
        } );

        $this->logger->log( 'updated', 'customers', sprintf( __( 'Fiche client %s modifiée' ), $this->catalog->customerName( $customer ) ), $customer, $this->catalog->customerName( $customer ) );

        return $this->success( __( 'Fiche client enregistrée.' ), [ 'id' => $customer->id ] );
    }

    public function destroy( Customer $customer )
    {
        if ( $customer->id === (int) ns()->option->get( 'ns_customers_default' ) ) {
            throw new NotAllowedException( __( 'Le client comptoir par défaut ne peut pas être supprimé.' ) );
        }

        if ( Order::where( 'customer_id', $customer->id )->exists() || Quote::where( 'customer_id', $customer->id )->exists() ) {
            throw new NotAllowedException( __( 'Ce client a des ventes ou des devis : il ne peut pas être supprimé.' ) );
        }

        $name = $this->catalog->customerName( $customer );
        CustomerProfile::where( 'customer_id', $customer->id )->delete();
        $this->customers->delete( $customer );

        $this->logger->log( 'deleted', 'customers', sprintf( __( 'Client %s supprimé' ), $name ), null, $name );

        return $this->success( sprintf( __( 'Client « %s » supprimé.' ), $name ) );
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function saveProfile( int $customerId, array $data ): void
    {
        $profile = CustomerProfile::firstOrNew( [ 'customer_id' => $customerId ] );

        foreach ( [ 'company_name', 'nif', 'rc', 'nis', 'ai', 'address', 'city', 'payment_terms_days', 'notes' ] as $field ) {
            if ( array_key_exists( $field, $data ) ) {
                $profile->$field = $data[ $field ];
            }
        }

        $profile->save();
    }
}
