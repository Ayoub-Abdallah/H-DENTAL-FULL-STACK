<?php

namespace App\Http\Controllers\Dashboard\HDental;

use App\Http\Controllers\DashboardController;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\HDental\Brand;
use App\Models\PaymentType;
use App\Models\ProductCategory;
use App\Models\Provider;
use App\Services\HDental\CatalogService;
use App\Services\HDental\CompanyService;
use Illuminate\Http\Request;

/**
 * Lookups used by the document editors and filters.
 */
class CatalogController extends DashboardController
{
    public function __construct(
        protected CatalogService $catalog,
        protected CompanyService $company,
    ) {
        // ...
    }

    public function products( Request $request )
    {
        return $this->catalog->search( (string) $request->query( 'search', '' ), (int) $request->query( 'limit', 20 ) );
    }

    public function customers( Request $request )
    {
        $search = trim( (string) $request->query( 'search', '' ) );

        return Customer::with( 'group' )
            ->when( $search !== '', fn( $q ) => $q->where( fn( $s ) => $s->where( 'first_name', 'like', "%{$search}%" )
                ->orWhere( 'last_name', 'like', "%{$search}%" )
                ->orWhere( 'phone', 'like', "%{$search}%" )
                ->orWhere( 'email', 'like', "%{$search}%" ) ) )
            ->orderBy( 'first_name' )
            ->limit( (int) $request->query( 'limit', 20 ) )
            ->get()
            ->map( fn( Customer $customer ) => [
                'id' => $customer->id,
                'name' => $this->catalog->customerName( $customer ),
                'phone' => $customer->phone,
                'email' => $customer->email,
                'group' => $customer->group->name ?? null,
                'owed_amount' => (float) $customer->owed_amount,
            ] );
    }

    public function customer( Customer $customer )
    {
        return [
            'id' => $customer->id,
            'name' => $this->catalog->customerName( $customer ),
            'phone' => $customer->phone,
            'email' => $customer->email,
        ];
    }

    public function providers( Request $request )
    {
        $search = trim( (string) $request->query( 'search', '' ) );

        return Provider::query()
            ->when( $search !== '', fn( $q ) => $q->where( fn( $s ) => $s->where( 'first_name', 'like', "%{$search}%" )->orWhere( 'last_name', 'like', "%{$search}%" ) ) )
            ->orderBy( 'first_name' )
            ->limit( 50 )
            ->get()
            ->map( fn( Provider $provider ) => [
                'id' => $provider->id,
                'name' => trim( $provider->first_name . ' ' . $provider->last_name ),
                'phone' => $provider->phone,
                'email' => $provider->email,
            ] );
    }

    public function options()
    {
        return [
            'payment_types' => PaymentType::active()->orderBy( 'priority' )->get( [ 'identifier', 'label' ] ),
            'categories' => ProductCategory::orderBy( 'name' )->get( [ 'id', 'name' ] ),
            'brands' => Brand::orderBy( 'name' )->get( [ 'id', 'name' ] ),
            'customer_groups' => CustomerGroup::orderBy( 'name' )->get( [ 'id', 'name' ] ),
            'company' => [
                'tva_rate' => $this->company->tvaRate(),
                'tva_on' => app( \App\Services\HDental\TvaService::class )->switches(),
                'quote_validity_days' => (int) $this->company->get( 'hd_quote_validity_days' ),
                'invoice_due_days' => (int) $this->company->get( 'hd_invoice_due_days' ),
                'quote_terms' => $this->company->get( 'hd_quote_terms' ),
            ],
            'currency' => [
                'symbol' => trim( (string) ns()->option->get( 'ns_currency_symbol', 'DA' ) ),
                'iso' => ns()->option->get( 'ns_currency_iso', 'DZD' ),
            ],
        ];
    }
}
