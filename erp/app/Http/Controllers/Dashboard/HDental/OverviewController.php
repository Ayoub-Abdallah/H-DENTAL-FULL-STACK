<?php

namespace App\Http\Controllers\Dashboard\HDental;

use App\Http\Controllers\DashboardController;
use App\Models\Customer;
use App\Models\HDental\ActivityLog;
use App\Models\HDental\CustomerProfile;
use App\Models\HDental\DeliveryNote;
use App\Models\HDental\Invoice;
use App\Models\HDental\Quote;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\PaymentType;
use App\Models\User;
use App\Services\HDental\ActivityLogger;
use App\Services\HDental\CatalogService;
use App\Services\HDental\CompanyService;
use App\Services\HDental\DashboardService;
use App\Services\HDental\InvoiceService;
use App\Services\HDental\ReportService;
use App\Services\HDental\SalesReportService;
use App\Services\HDental\SearchService;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Dashboard, global search, customer profile, reports and settings endpoints.
 */
class OverviewController extends DashboardController
{
    use Concerns;

    public function __construct(
        protected DashboardService $dashboard,
        protected SearchService $searchService,
        protected CatalogService $catalog,
        protected InvoiceService $invoices,
        protected ReportService $reports,
        protected CompanyService $company,
        protected ActivityLogger $logger,
    ) {
        // ...
    }

    public function dashboard( Request $request )
    {
        $period = in_array( $request->query( 'period' ), [ 'today', 'week', 'month', 'year' ] ) ? $request->query( 'period' ) : 'today';
        $range = in_array( $request->query( 'range' ), [ '7d', '30d', '90d', '1y' ] ) ? $request->query( 'range' ) : '7d';

        return $this->dashboard->data( $period, $range );
    }

    public function chart( Request $request )
    {
        $range = in_array( $request->query( 'range' ), [ '7d', '30d', '90d', '1y' ] ) ? $request->query( 'range' ) : '7d';

        return $this->dashboard->chart( $range );
    }

    public function search( Request $request )
    {
        return [ 'results' => $this->searchService->search( (string) $request->query( 'q', '' ) ) ];
    }

    public function customer( Customer $customer )
    {
        $customer->load( 'group' );
        $profile = CustomerProfile::firstOrNew( [ 'customer_id' => $customer->id ] );

        $orders = Order::where( 'customer_id', $customer->id )
            ->whereNotIn( 'payment_status', [ Order::PAYMENT_HOLD ] )
            ->with( 'payments' )
            ->orderByDesc( 'created_at' )
            ->get();

        $invoiceNumbers = Invoice::whereIn( 'order_id', $orders->pluck( 'id' ) )->get()->keyBy( 'order_id' );
        $valid = $orders->whereNotIn( 'payment_status', [ Order::PAYMENT_VOID ] );

        $totalPurchases = (float) $valid->sum( 'total' );
        $totalPaid = (float) $valid->sum( fn( $order ) => $order->payments->sum( 'value' ) );

        $quotes = Quote::where( 'customer_id', $customer->id )->orderByDesc( 'issue_date' )->orderByDesc( 'id' )->get();
        $deliveries = DeliveryNote::where( 'customer_id', $customer->id )->orderByDesc( 'delivery_date' )->orderByDesc( 'id' )->get();
        $types = PaymentType::pluck( 'label', 'identifier' );

        $payments = OrderPayment::whereIn( 'order_id', $orders->pluck( 'id' ) )
            ->leftJoin( 'hdental_payment_details as d', 'd.payment_id', '=', 'nexopos_orders_payments.id' )
            ->select( 'nexopos_orders_payments.*', 'd.receipt_number', 'd.reference' )
            ->orderByDesc( 'nexopos_orders_payments.created_at' )
            ->get();

        return [
            'customer' => [
                'id' => $customer->id,
                'name' => $this->catalog->customerName( $customer ),
                'first_name' => $customer->first_name,
                'last_name' => $customer->last_name,
                'phone' => $customer->phone,
                'email' => $customer->email,
                'group' => $customer->group->name ?? null,
                'credit_limit' => (float) $customer->credit_limit_amount,
                'account_amount' => (float) $customer->account_amount,
                'created_at' => optional( $customer->created_at )->toDateString(),
            ],
            'profile' => [
                'company_name' => $profile->company_name,
                'nif' => $profile->nif,
                'rc' => $profile->rc,
                'nis' => $profile->nis,
                'ai' => $profile->ai,
                'address' => $profile->address,
                'city' => $profile->city,
                'payment_terms_days' => $profile->payment_terms_days,
                'notes' => $profile->notes,
            ],
            'stats' => [
                'total_purchases' => round( $totalPurchases, 2 ),
                'total_paid' => round( $totalPaid, 2 ),
                'balance_due' => round( max( 0, $totalPurchases - $totalPaid ), 2 ),
                'orders' => $valid->count(),
                'quotes' => $quotes->count(),
                'deliveries' => $deliveries->count(),
                'last_purchase' => optional( $valid->first() )->created_at ? Carbon::parse( $valid->first()->created_at )->toDateString() : null,
                'average_basket' => $valid->count() > 0 ? round( $totalPurchases / $valid->count(), 2 ) : 0,
            ],
            'invoices' => $orders->take( 50 )->map( fn( Order $order ) => [
                'id' => $order->id,
                'number' => $invoiceNumbers->get( $order->id )->number ?? null,
                'code' => $order->code,
                'date' => Carbon::parse( $order->created_at )->toDateString(),
                'total' => (float) $order->total,
                'paid' => (float) $order->payments->sum( 'value' ),
                'due' => max( 0, round( (float) $order->total - (float) $order->payments->sum( 'value' ), 2 ) ),
                'status' => $this->invoices->statusFor( $order, $invoiceNumbers->get( $order->id ) ),
            ] )->values(),
            'quotes' => $quotes->take( 50 )->map( fn( Quote $quote ) => [
                'id' => $quote->id,
                'code' => $quote->code,
                'date' => optional( $quote->issue_date )->toDateString(),
                'total' => (float) $quote->total,
                'status' => $quote->status,
            ] )->values(),
            'delivery_notes' => $deliveries->take( 50 )->map( fn( DeliveryNote $note ) => [
                'id' => $note->id,
                'code' => $note->code,
                'date' => optional( $note->delivery_date )->toDateString(),
                'total' => (float) $note->total,
                'status' => $note->status,
            ] )->values(),
            'payments' => $payments->take( 50 )->map( fn( $payment ) => [
                'id' => $payment->id,
                'order_id' => $payment->order_id,
                'receipt_number' => $payment->receipt_number,
                'label' => $types[ $payment->identifier ] ?? $payment->identifier,
                'reference' => $payment->reference,
                'value' => (float) $payment->value,
                'date' => Carbon::parse( $payment->created_at )->toDateString(),
            ] )->values(),
        ];
    }

    public function saveCustomerProfile( Request $request, Customer $customer )
    {
        $data = $request->validate( [
            'company_name' => 'nullable|string|max:190',
            'nif' => 'nullable|string|max:60',
            'rc' => 'nullable|string|max:60',
            'nis' => 'nullable|string|max:60',
            'ai' => 'nullable|string|max:60',
            'address' => 'nullable|string|max:190',
            'city' => 'nullable|string|max:120',
            'payment_terms_days' => 'nullable|integer|min:0|max:365',
            'notes' => 'nullable|string',
        ] );

        $profile = CustomerProfile::firstOrNew( [ 'customer_id' => $customer->id ] );
        $profile->fill( $data );
        $profile->customer_id = $customer->id;
        $profile->save();

        $this->logger->log( 'updated', 'customers', sprintf( __( 'Fiche légale du client %s mise à jour' ), $this->catalog->customerName( $customer ) ), $customer, $this->catalog->customerName( $customer ) );

        return $this->success( __( 'Informations du client enregistrées.' ) );
    }

    public function salesReport( Request $request, SalesReportService $report )
    {
        return $report->build(
            (string) $request->query( 'from', ns()->date->copy()->startOfMonth()->toDateString() ),
            (string) $request->query( 'to', ns()->date->toDateString() )
        );
    }

    public function receivables( Request $request )
    {
        return $this->reports->receivables( $request->query( 'search' ) );
    }

    public function company()
    {
        return [
            'values' => $this->company->all(),
            'placeholders' => $this->company->placeholderLegalIds(),
            'store_logo' => ns()->option->get( 'ns_store_square_logo' ),
        ];
    }

    public function saveCompany( Request $request )
    {
        $request->validate( [
            'hd_company_name' => 'required|string|max:190',
            'hd_company_email' => 'nullable|email',
            'hd_tva_rate' => 'nullable|numeric|min:0|max:100',
            'hd_tva_invoices' => 'nullable|in:yes,no',
            'hd_tva_quotes' => 'nullable|in:yes,no',
            'hd_tva_delivery' => 'nullable|in:yes,no',
            'hd_tva_pos' => 'nullable|in:yes,no',
            'hd_quote_validity_days' => 'nullable|integer|min:1|max:365',
            'hd_invoice_due_days' => 'nullable|integer|min:0|max:365',
            'hd_low_stock_default' => 'nullable|numeric|min:0',
            'hd_expiry_alert_days' => 'nullable|integer|min:1|max:730',
        ], [
            'hd_company_name.required' => __( 'La raison sociale est obligatoire.' ),
        ] );

        $this->company->save( $request->all() );

        if ( $request->filled( 'hd_company_name' ) ) {
            ns()->option->set( 'ns_store_name', $request->input( 'hd_company_name' ) );
        }

        foreach ( [ 'hd_company_address' => 'ns_store_address', 'hd_company_city' => 'ns_store_city', 'hd_company_phone' => 'ns_store_phone', 'hd_company_email' => 'ns_store_email' ] as $from => $to ) {
            if ( $request->has( $from ) ) {
                ns()->option->set( $to, $request->input( $from ) ?? '' );
            }
        }

        $this->logger->log( 'updated', 'settings', __( 'Informations de la société et des documents mises à jour' ) );

        /**
         * The online shop shows the same contact details: sent right away when it is connected
         * (otherwise the minute synchronisation sends them).
         */
        $shop = app( \App\Services\HDental\WebShopService::class );

        if ( $shop->isEnabled() ) {
            try {
                $shop->pushShopSettings();
            } catch ( \Throwable ) {
                // retried by the minute synchronisation
            }
        }

        return $this->success( __( 'Paramètres de la société enregistrés.' ), [ 'placeholders' => $this->company->placeholderLegalIds() ] );
    }

    public function activity( Request $request )
    {
        $query = ActivityLog::with( 'user' );

        if ( $search = trim( (string) $request->query( 'search' ) ) ) {
            $query->where( fn( $q ) => $q->where( 'description', 'like', "%{$search}%" )->orWhere( 'subject_label', 'like', "%{$search}%" ) );
        }

        foreach ( [ 'module', 'user_id', 'action' ] as $filter ) {
            if ( $value = $request->query( $filter ) ) {
                $query->where( $filter, $value );
            }
        }

        if ( $from = $request->query( 'from' ) ) {
            $query->where( 'created_at', '>=', Carbon::parse( $from )->startOfDay() );
        }

        if ( $to = $request->query( 'to' ) ) {
            $query->where( 'created_at', '<=', Carbon::parse( $to )->endOfDay() );
        }

        return $this->paginated(
            $query->orderByDesc( 'created_at' )->orderByDesc( 'id' )->paginate( (int) $request->query( 'per_page', 25 ) ),
            fn( ActivityLog $log ) => [
                'id' => $log->id,
                'action' => $log->action,
                'module' => $log->module,
                'description' => $log->description,
                'subject_label' => $log->subject_label,
                'user' => $log->user->username ?? __( 'Système' ),
                'ip_address' => $log->ip_address,
                'created_at' => optional( $log->created_at )->toDateTimeString(),
            ],
            [ 'users' => User::whereIn( 'id', ActivityLog::query()->select( 'user_id' )->distinct() )->get( [ 'id', 'username' ] ) ]
        );
    }
}
